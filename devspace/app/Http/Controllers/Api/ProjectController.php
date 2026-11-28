<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectService;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function __construct(
        private ProjectService $projects,
        private WorkspaceService $workspaces,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $projects = Project::query()
            ->whereIn('id', $user->accessibleProjectIds())
            ->with(['owner:id,name,avatar_path', 'organization:id,name,slug'])
            ->withCount(['memberships', 'tasks', 'deployments'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Project $project) => $this->present($project, $user));

        return response()->json(['projects' => $projects]);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $this->projects->create($request->user(), $request->validated());

        return response()->json(['project' => $this->present($project, $request->user())], 201);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $project->load(['owner:id,name,username,avatar_path', 'organization:id,name,slug']);

        $members = $project->memberships()
            ->with('user:id,name,username,email,avatar_path,last_seen_at')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user_id,
                'name' => $membership->user?->name,
                'username' => $membership->user?->username,
                'email' => $membership->user?->email,
                'avatar_url' => $membership->user?->avatar_url,
                'online' => (bool) $membership->user?->isOnline(),
                'role' => $membership->role?->value,
            ]);

        return response()->json([
            'project' => [
                ...$this->present($project, $request->user()),
                'stats' => $this->projects->stats($project),
                'members' => $members,
                'milestones' => $project->milestones()->orderBy('due_date')->get(),
                'sprints' => $project->sprints()->orderByDesc('starts_at')->get(),
                'role' => $request->user()->projectRole($project)?->value,
                'chats' => $project->chats()->get(['id', 'name', 'type']),
                'repository' => $project->gitRepository?->only(['id', 'provider', 'remote_url', 'default_branch', 'status', 'last_synced_at']),
                'active_deployment' => $project->deployments()->where('status', 'live')->latest()->first()?->only(['id', 'environment', 'url', 'status']),
                'recent_activity' => $project->activityLogs()
                    ->with('user:id,name,avatar_path')
                    ->latest('created_at')
                    ->limit(15)
                    ->get()
                    ->map(fn ($activity) => app(\App\Services\ActivityLogger::class)->present($activity)),
            ],
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $project = $this->projects->update($request->user(), $project, $request->validated());

        return response()->json(['project' => $this->present($project->fresh(), $request->user())]);
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('delete', $project);

        $this->projects->delete($request->user(), $project);

        return response()->json(['message' => 'Project deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Project $project, User $user): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'slug' => $project->slug,
            'description' => $project->description,
            'organization_id' => $project->organization_id,
            'organization' => $project->organization?->only(['id', 'name', 'slug']),
            'owner' => $project->owner ? [
                'id' => $project->owner->id,
                'name' => $project->owner->name,
                'avatar_url' => $project->owner->avatar_url,
            ] : null,
            'language' => $project->language,
            'framework' => $project->framework,
            'status' => $project->status?->value,
            'repository_url' => $project->repository_url,
            'default_branch' => $project->default_branch,
            'role' => $user->projectRole($project)?->value,
            'progress' => $project->progress(),
            'members_count' => $project->memberships_count ?? $project->memberships()->count(),
            'tasks_count' => $project->tasks_count ?? null,
            'deployments_count' => $project->deployments_count ?? null,
            'workspace_status' => $project->workspace?->status?->value,
            'updated_at' => $project->updated_at?->toIso8601String(),
        ];
    }
}
