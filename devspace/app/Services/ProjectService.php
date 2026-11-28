<?php

namespace App\Services;

use App\Enums\ChatType;
use App\Enums\OrganizationRole;
use App\Enums\ProjectRole;
use App\Jobs\ProvisionWorkspace;
use App\Models\Chat;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    public function __construct(
        private ActivityLogger $activity,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private WorkspaceService $workspaces,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Project
    {
        if (! empty($data['organization_id'])) {
            $organization = $user->organizations()->find($data['organization_id']);

            if (! $organization) {
                throw ValidationException::withMessages(['organization_id' => 'You are not a member of this organization.']);
            }
        }

        $project = DB::transaction(function () use ($user, $data) {
            $project = Project::create([
                'organization_id' => $data['organization_id'] ?? null,
                'owner_id' => $user->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'repository_url' => $data['repository_url'] ?? null,
                'language' => $data['language'] ?? 'php',
                'framework' => $data['framework'] ?? null,
                'default_branch' => $data['default_branch'] ?? 'main',
                'settings' => [
                    'preview_port' => (int) ($data['preview_port'] ?? config('devspace.workspace.default_port')),
                    'auto_save' => true,
                ],
            ]);

            $project->members()->attach($user->id, ['role' => ProjectRole::Owner->value]);

            $chat = Chat::create([
                'type' => ChatType::Project,
                'project_id' => $project->id,
                'name' => $project->name.' · team',
                'created_by' => $user->id,
            ]);

            $chat->participants()->create([
                'user_id' => $user->id,
                'joined_at' => now(),
                'last_read_at' => now(),
            ]);

            $this->workspaces->ensure($project);

            $this->activity->log('project.created', $project, $user, $project, $project->organization, [
                'language' => $project->language,
            ]);

            $this->audit->log('project.created', $project, $user, $project->organization_id, $project->id);

            return $project;
        });

        ProvisionWorkspace::dispatchAfterResponse($project->id);

        return $project;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Project $project, array $data): Project
    {
        $project->fill(array_filter([
            'name' => $data['name'] ?? null,
            'description' => array_key_exists('description', $data) ? $data['description'] : null,
            'language' => $data['language'] ?? null,
            'framework' => array_key_exists('framework', $data) ? $data['framework'] : null,
            'status' => $data['status'] ?? null,
        ], fn ($value) => $value !== null));

        if (array_key_exists('description', $data) && $data['description'] === null) {
            $project->description = null;
        }

        $project->save();

        $this->activity->log('project.updated', $project, $user, $project);

        return $project;
    }

    public function addMember(User $actor, Project $project, User $member, ProjectRole $role): void
    {
        if ($project->hasMember($member)) {
            throw ValidationException::withMessages(['user' => 'This user is already a project member.']);
        }

        if ($role === ProjectRole::Owner) {
            throw ValidationException::withMessages(['role' => 'Projects can only have one owner.']);
        }

        DB::transaction(function () use ($actor, $project, $member, $role) {
            $project->members()->attach($member->id, ['role' => $role->value]);

            $project->chats()
                ->where('type', ChatType::Project->value)
                ->get()
                ->each(fn (Chat $chat) => $chat->participants()->firstOrCreate(
                    ['user_id' => $member->id],
                    ['joined_at' => now()],
                ));

            $this->activity->log('project.member_added', $project, $actor, $project, null, [
                'member_id' => $member->id,
                'role' => $role->value,
            ]);

            $this->audit->log('project.member_added', $project, $actor, $project->organization_id, $project->id, [
                'member_id' => $member->id,
                'role' => $role->value,
            ]);

            $this->notifications->notify(
                $member,
                'project.member_added',
                'Added to project',
                "{$actor->name} added you to {$project->name} as {$role->label()}.",
                route('projects.show', $project),
            );
        });
    }

    public function updateMemberRole(User $actor, Project $project, User $member, ProjectRole $role): void
    {
        if ($role === ProjectRole::Owner) {
            throw ValidationException::withMessages(['role' => 'Projects can only have one owner.']);
        }

        if (! $project->hasMember($member)) {
            throw ValidationException::withMessages(['member' => 'User is not a member of this project.']);
        }

        $project->members()->updateExistingPivot($member->id, ['role' => $role->value]);

        $this->activity->log('project.member_role_changed', $project, $actor, $project, null, [
            'member_id' => $member->id,
            'role' => $role->value,
        ]);

        $this->notifications->notify(
            $member,
            'project.role_changed',
            'Project role updated',
            "Your role in {$project->name} is now {$role->label()}.",
            route('projects.show', $project),
        );
    }

    public function removeMember(User $actor, Project $project, User $member): void
    {
        if ($project->owner_id === $member->id) {
            throw ValidationException::withMessages(['member' => 'The project owner cannot be removed.']);
        }

        $project->members()->detach($member->id);

        $project->chats()->each(fn (Chat $chat) => $chat->participants()->where('user_id', $member->id)->delete());

        $this->activity->log('project.member_removed', $project, $actor, $project, null, [
            'member_id' => $member->id,
        ]);
    }

    public function delete(User $user, Project $project): void
    {
        DB::transaction(function () use ($user, $project) {
            $this->workspaces->destroy($project);

            $this->audit->log('project.deleted', $project, $user, $project->organization_id, $project->id);

            $project->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function stats(Project $project): array
    {
        $taskCounts = $project->tasks()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $workspace = $project->workspace;

        return [
            'members' => $project->memberships()->count() + 1,
            'tasks' => [
                'total' => (int) $taskCounts->sum(),
                'by_status' => $taskCounts,
                'completed' => (int) ($taskCounts['completed'] ?? 0),
                'overdue' => $project->tasks()
                    ->whereNot('status', 'completed')
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', now())
                    ->count(),
            ],
            'progress' => $project->progress(),
            'deployments' => [
                'total' => $project->deployments()->count(),
                'live' => $project->deployments()->where('status', 'live')->count(),
            ],
            'workspace' => $workspace ? $this->workspaces->present($workspace) : null,
            'open_pull_requests' => $project->gitRepository
                ? $project->gitRepository->pullRequests()->where('status', 'open')->count()
                : 0,
        ];
    }
}
