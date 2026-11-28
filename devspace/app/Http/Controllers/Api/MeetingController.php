<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMeetingRequest;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingController extends Controller
{
    public function __construct(private MeetingService $meetings) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $meetings = Meeting::query()
            ->where(function ($query) use ($user) {
                $query->where('host_id', $user->id)
                    ->orWhereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                    ->orWhereHas('project', function ($projectQuery) use ($user) {
                        $projectQuery->whereIn('id', $user->accessibleProjectIds());
                    })
                    ->orWhereHas('organization.members', fn ($q) => $q->where('user_id', $user->id));
            })
            ->with(['host:id,name,avatar_path', 'participants.user:id,name,avatar_path'])
            ->orderByRaw("case when status = 'live' then 0 when status = 'scheduled' then 1 else 2 end")
            ->orderByDesc('scheduled_at')
            ->limit(50)
            ->get()
            ->map(fn (Meeting $meeting) => $this->meetings->present($meeting));

        return response()->json(['meetings' => $meetings]);
    }

    public function store(StoreMeetingRequest $request): JsonResponse
    {
        Gate::authorize('create', Meeting::class);

        $meeting = $this->meetings->create($request->user(), $request->validated());
        $meeting->load(['host', 'participants.user']);

        return response()->json([
            'meeting' => [
                ...$this->meetings->present($meeting),
                'chat_id' => $meeting->chat?->id,
            ],
        ], 201);
    }

    public function show(Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);

        $meeting->load(['host', 'participants.user', 'chat']);

        return response()->json([
            'meeting' => [
                ...$this->meetings->present($meeting),
                'chat_id' => $meeting->chat?->id,
            ],
        ]);
    }

    public function join(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);

        $participant = $this->meetings->join($meeting, $request->user());
        $participant->load('user');

        $meeting->load(['host', 'participants.user', 'chat']);

        return response()->json([
            'participant' => $this->meetings->presentParticipant($participant),
            'meeting' => [
                ...$this->meetings->present($meeting),
                'chat_id' => $meeting->chat?->id,
            ],
        ]);
    }

    public function leave(Request $request, Meeting $meeting): JsonResponse
    {
        $this->meetings->leave($meeting, $request->user());

        return response()->json(['message' => 'Left meeting.']);
    }

    public function end(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('update', $meeting);

        $meeting = $this->meetings->end($meeting, $request->user());
        $meeting->load(['host', 'participants.user', 'chat']);

        return response()->json(['meeting' => $this->meetings->present($meeting)]);
    }

    public function signal(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('signal', $meeting);

        $data = $request->validate([
            'to_user_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:offer,answer,ice-candidate'],
            'sdp' => ['nullable', 'string'],
            'candidate' => ['nullable', 'array'],
        ]);

        $this->meetings->signal($meeting, $request->user(), $data);

        return response()->json(['ok' => true]);
    }
}
