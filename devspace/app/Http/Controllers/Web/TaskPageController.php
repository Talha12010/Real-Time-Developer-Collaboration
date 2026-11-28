<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TaskPageController extends Controller
{
    public function overview(Request $request): Response
    {
        $user = $request->user();
        $projectIds = $user->accessibleProjectIds();

        $tasks = \App\Models\Task::query()
            ->whereIn('project_id', $projectIds)
            ->with(['assignee:id,name,username,avatar_path', 'project:id,name'])
            ->withCount(['comments', 'attachments'])
            ->orderByRaw("case when status = 'completed' then 1 else 0 end")
            ->orderByRaw('case when due_date is null then 1 else 0 end')
            ->orderBy('due_date')
            ->limit(300)
            ->get()
            ->map(fn ($task) => [
                'id' => $task->id,
                'project_id' => $task->project_id,
                'project' => $task->project?->only(['id', 'name']),
                'title' => $task->title,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'assignee' => $task->assignee?->only(['id', 'name', 'username']),
                'assignee_avatar_url' => $task->assignee?->avatar_url,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
                'comments_count' => $task->comments_count,
                'attachments_count' => $task->attachments_count,
            ]);

        return Inertia::render('tasks/index', [
            'tasks' => $tasks,
            'projects' => Project::whereIn('id', $projectIds)->orderBy('name')->get(['id', 'name', 'language']),
            'currentUserId' => $user->id,
        ]);
    }

    public function index(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        $tasks = $project->tasks()
            ->with(['assignee:id,name,username,avatar_path', 'milestone:id,name', 'sprint:id,name'])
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
                'milestone_id' => $task->milestone_id,
                'sprint_id' => $task->sprint_id,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
                'comments_count' => $task->comments_count,
                'attachments_count' => $task->attachments_count,
            ]);

        $members = $project->memberships()
            ->with('user:id,name,username,avatar_path')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user_id,
                'name' => $membership->user?->name,
                'username' => $membership->user?->username,
                'avatar_url' => $membership->user?->avatar_url,
            ]);

        return Inertia::render('projects/tasks', [
            'project' => $project->only(['id', 'name', 'slug', 'language']),
            'tasks' => $tasks,
            'members' => $members,
            'milestones' => $project->milestones()->orderBy('due_date')->get(['id', 'name', 'due_date']),
            'sprints' => $project->sprints()->orderByDesc('starts_at')->get(['id', 'name', 'status']),
            'permissions' => [
                'write' => Gate::allows('editFiles', $project),
            ],
        ]);
    }
}
