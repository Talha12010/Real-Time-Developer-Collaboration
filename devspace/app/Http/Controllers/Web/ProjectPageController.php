<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Services\ActivityLogger;
use App\Services\ProjectService;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectPageController extends Controller
{
    public function __construct(
        private ProjectService $projects,
        private WorkspaceService $workspaces,
        private ActivityLogger $activity,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $projects = Project::query()
            ->whereIn('id', $user->accessibleProjectIds())
            ->with(['owner:id,name,avatar_path', 'organization:id,name'])
            ->withCount(['memberships', 'tasks'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'description' => $project->description,
                'language' => $project->language,
                'status' => $project->status?->value,
                'organization' => $project->organization?->only(['id', 'name']),
                'owner' => $project->owner?->only(['id', 'name']),
                'members_count' => $project->memberships_count,
                'tasks_count' => $project->tasks_count,
                'progress' => $project->progress(),
                'role' => $user->projectRole($project)?->value,
                'updated_at' => $project->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('projects/index', [
            'projects' => $projects,
        ]);
    }

    public function show(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('projects/show', $this->payload($request, $project) + [
            'stats' => $this->projects->stats($project),
            'members' => $this->members($project),
            'tasks' => $this->tasks($project),
            'milestones' => $project->milestones()->withCount('tasks')->orderBy('due_date')->get(),
            'sprints' => $project->sprints()->withCount('tasks')->orderByDesc('starts_at')->get(),
            'deployments' => $project->deployments()->with('user:id,name')->latest()->limit(10)->get()->map(fn ($deployment) => [
                ...app(\App\Services\Deployment\DeploymentService::class)->present($deployment),
            ]),
            'repository' => $project->gitRepository?->only(['id', 'provider', 'remote_url', 'default_branch', 'status', 'last_synced_at']),
            'pull_requests' => $project->gitRepository
                ? app(\App\Services\Git\GitService::class)->pullRequests($project)
                : [],
            'environment_variables' => app(\App\Services\EnvironmentVariableService::class)->list($project),
            'domains' => $project->domains()->latest()->get(),
            'recent_activity' => $project->activityLogs()
                ->with('user:id,name,avatar_path')
                ->latest('created_at')
                ->limit(20)
                ->get()
                ->map(fn ($activity) => $this->activity->present($activity)),
        ]);
    }

    public function workspace(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        $workspace = $this->workspaces->ensure($project);

        $files = $project->files()
            ->orderBy('path')
            ->get()
            ->map(fn (ProjectFile $file) => $this->workspaces->presentFile($file));

        return Inertia::render('projects/workspace', $this->payload($request, $project) + [
            'files' => $files,
            'members' => $this->members($project),
            'workspace' => $this->workspaces->present($workspace),
            'terminals' => $workspace->terminalSessions()
                ->with('user:id,name')
                ->where('status', 'active')
                ->latest('id')
                ->get()
                ->map(fn ($session) => app(\App\Services\Terminal\TerminalService::class)->present($session)),
            'terminal_gateway_url' => (string) config('devspace.terminal.gateway_url'),
            'permissions' => [
                'terminal' => Gate::allows('useTerminal', $project),
                'edit_files' => Gate::allows('editFiles', $project),
                'manage' => Gate::allows('update', $project),
                'deploy' => Gate::allows('deploy', $project),
                'manage_git' => Gate::allows('manageGit', $project),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, Project $project): array
    {
        $project->load(['owner:id,name,username,avatar_path', 'organization:id,name,slug']);

        return [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'description' => $project->description,
                'language' => $project->language,
                'framework' => $project->framework,
                'status' => $project->status?->value,
                'repository_url' => $project->repository_url,
                'default_branch' => $project->default_branch,
                'organization' => $project->organization?->only(['id', 'name', 'slug']),
                'owner' => $project->owner?->only(['id', 'name', 'username']),
                'role' => $request->user()->projectRole($project)?->value,
                'progress' => $project->progress(),
                'settings' => $project->settings,
                'updated_at' => $project->updated_at?->toIso8601String(),
            ],
            'chats' => $project->chats()->get(['id', 'name', 'type']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function members(Project $project): array
    {
        return $project->memberships()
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
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tasks(Project $project): array
    {
        return $project->tasks()
            ->with(['assignee:id,name,username,avatar_path', 'reporter:id,name'])
            ->withCount(['comments', 'attachments'])
            ->orderBy('position')
            ->get()
            ->map(fn ($task) => [
                'id' => $task->id,
                'project_id' => $task->project_id,
                'title' => $task->title,
                'description' => $task->description,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'position' => $task->position,
                'assignee' => $task->assignee?->only(['id', 'name', 'username']),
                'assignee_avatar_url' => $task->assignee?->avatar_url,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
                'comments_count' => $task->comments_count,
                'attachments_count' => $task->attachments_count,
            ])
            ->all();
    }
}
