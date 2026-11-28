<?php

namespace App\Services;

use App\Enums\ChatType;
use App\Enums\MeetingStatus;
use App\Events\MeetingEnded;
use App\Events\MeetingParticipantChanged;
use App\Events\MeetingSignal;
use App\Models\Chat;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetingService
{
    public function __construct(
        private NotificationService $notifications,
        private ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Meeting
    {
        $project = ! empty($data['project_id'])
            ? Project::findOrFail($data['project_id'])
            : null;

        if ($project && ! $user->canAccessProject($project)) {
            throw ValidationException::withMessages(['project_id' => 'You do not have access to this project.']);
        }

        $meeting = DB::transaction(function () use ($user, $data, $project) {
            $meeting = Meeting::create([
                'project_id' => $project?->id,
                'organization_id' => $project?->organization_id ?? ($data['organization_id'] ?? null),
                'host_id' => $user->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'] ?? 'video',
                'status' => MeetingStatus::Scheduled,
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'settings' => [
                    'mute_on_join' => (bool) ($data['mute_on_join'] ?? false),
                    'waiting_room' => false,
                ],
            ]);

            $meeting->participants()->create([
                'user_id' => $user->id,
                'role' => 'host',
                'status' => 'invited',
            ]);

            $chat = Chat::create([
                'type' => ChatType::Meeting,
                'meeting_id' => $meeting->id,
                'project_id' => $meeting->project_id,
                'organization_id' => $meeting->organization_id,
                'name' => $meeting->title.' · chat',
                'created_by' => $user->id,
            ]);

            $chat->participants()->create([
                'user_id' => $user->id,
                'joined_at' => now(),
                'last_read_at' => now(),
            ]);

            $this->activity->log('meeting.created', $meeting, $user, $meeting->project, $meeting->organization, [
                'title' => $meeting->title,
            ]);

            return $meeting;
        });

        $invitees = $project
            ? $project->members()->get()
            : $meeting->organization?->members()->get() ?? collect();

        $invitees->where('id', '!=', $user->id)->each(function (User $invitee) use ($meeting, $user) {
            $meeting->participants()->firstOrCreate(
                ['user_id' => $invitee->id],
                ['role' => 'participant', 'status' => 'invited'],
            );

            $this->notifications->notify(
                $invitee,
                'meeting.invitation',
                'Meeting invitation',
                "{$user->name} invited you to {$meeting->title}.",
                route('meetings.show', $meeting),
            );
        });

        return $meeting;
    }

    public function join(Meeting $meeting, User $user): MeetingParticipant
    {
        if (! $meeting->canJoin($user)) {
            throw ValidationException::withMessages(['meeting' => 'You do not have access to this meeting.']);
        }

        if ($meeting->status === MeetingStatus::Ended) {
            throw ValidationException::withMessages(['meeting' => 'This meeting has ended.']);
        }

        $participant = MeetingParticipant::updateOrCreate(
            ['meeting_id' => $meeting->id, 'user_id' => $user->id],
            [
                'role' => $meeting->host_id === $user->id ? 'host' : 'participant',
                'status' => 'joined',
                'joined_at' => now(),
                'left_at' => null,
            ],
        );

        if ($meeting->status === MeetingStatus::Scheduled) {
            $meeting->forceFill([
                'status' => MeetingStatus::Live,
                'started_at' => now(),
            ])->save();
        }

        $meeting->chat?->participants()->firstOrCreate(
            ['user_id' => $user->id],
            ['joined_at' => now()],
        );

        broadcast(new MeetingParticipantChanged($meeting, 'joined', $this->presentParticipant($participant)));

        return $participant;
    }

    public function leave(Meeting $meeting, User $user): void
    {
        $participant = $meeting->participants()->where('user_id', $user->id)->first();

        if (! $participant) {
            return;
        }

        $participant->forceFill([
            'status' => 'left',
            'left_at' => now(),
        ])->save();

        broadcast(new MeetingParticipantChanged($meeting, 'left', $this->presentParticipant($participant)));
    }

    public function end(Meeting $meeting, User $user): Meeting
    {
        if (! $meeting->canManage($user)) {
            throw ValidationException::withMessages(['meeting' => 'Only the host can end this meeting.']);
        }

        $meeting->forceFill([
            'status' => MeetingStatus::Ended,
            'ended_at' => now(),
        ])->save();

        $meeting->participants()
            ->whereIn('status', ['joined', 'invited'])
            ->update(['status' => 'left', 'left_at' => now()]);

        $this->activity->log('meeting.ended', $meeting, $user, $meeting->project, $meeting->organization);

        broadcast(new MeetingEnded($meeting));

        return $meeting;
    }

    /**
     * @param  array<string, mixed>  $signal
     */
    public function signal(Meeting $meeting, User $user, array $signal): void
    {
        if (! in_array($signal['type'] ?? '', ['offer', 'answer', 'ice-candidate'], true)) {
            throw ValidationException::withMessages(['signal' => 'Unsupported signal type.']);
        }

        $target = User::find($signal['to_user_id'] ?? null);

        if (! $target || ! $meeting->isParticipant($target)) {
            throw ValidationException::withMessages(['to_user_id' => 'Target participant not found.']);
        }

        broadcast(new MeetingSignal($meeting, [
            'from_user_id' => $user->id,
            'to_user_id' => $target->id,
            'type' => $signal['type'],
            'sdp' => $signal['sdp'] ?? null,
            'candidate' => $signal['candidate'] ?? null,
        ]))->toOthers();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Meeting $meeting): array
    {
        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'description' => $meeting->description,
            'room_code' => $meeting->room_code,
            'type' => $meeting->type,
            'status' => $meeting->status->value,
            'project_id' => $meeting->project_id,
            'organization_id' => $meeting->organization_id,
            'host' => $meeting->host ? [
                'id' => $meeting->host->id,
                'name' => $meeting->host->name,
                'avatar_url' => $meeting->host->avatar_url,
            ] : null,
            'scheduled_at' => $meeting->scheduled_at?->toIso8601String(),
            'started_at' => $meeting->started_at?->toIso8601String(),
            'ended_at' => $meeting->ended_at?->toIso8601String(),
            'participants' => $meeting->participants->map(fn (MeetingParticipant $participant) => $this->presentParticipant($participant))->values()->all(),
            'ice_servers' => $meeting->iceServers(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentParticipant(MeetingParticipant $participant): array
    {
        return [
            'id' => $participant->id,
            'user_id' => $participant->user_id,
            'name' => $participant->user?->name,
            'avatar_url' => $participant->user?->avatar_url,
            'role' => $participant->role,
            'status' => $participant->status,
            'audio_enabled' => $participant->audio_enabled,
            'video_enabled' => $participant->video_enabled,
            'joined_at' => $participant->joined_at?->toIso8601String(),
        ];
    }
}
