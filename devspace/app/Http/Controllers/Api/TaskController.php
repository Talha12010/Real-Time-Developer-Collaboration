<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Events\TaskChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function __construct(
        private ActivityLogger $activity,
        private NotificationService $notifications,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'assignee_id' => ['nullable', 'integer'],
            'milestone_id' => ['nullable', 'integer'],
            'sprint_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $tasks = $project->tasks()
            ->with([
                'assignee:id,name,username,avatar_path',
                'reporter:id,name',
                'milestone:id,name',
                'sprint:id,name',
            ])
            ->withCount(['comments', 'attachments'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($q, $priority) => $q->where('priority', $priority))
            ->when($filters['assignee_id'] ?? null, fn ($q, $id) => $q->where('assignee_id', $id))
            ->when($filters['milestone_id'] ?? null, fn ($q, $id) => $q->where('milestone_id', $id))
            ->when($filters['sprint_id'] ?? null, fn ($q, $id) => $q->where('sprint_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('title', 'like', '%'.$search.'%'))
            ->orderBy('position')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Task $task) => $this->present($task));

        $members = $project->memberships()
            ->with('user:id,name,username,avatar_path')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user_id,
                'name' => $membership->user?->name,
                'username' => $membership->user?->username,
                'avatar_url' => $membership->user?->avatar_url,
            ]);

        return response()->json([
            'tasks' => $tasks,
            'members' => $members,
            'counts' => $project->tasks()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
        ]);
    }

    public function store(StoreTaskRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('create', new Task(['project_id' => $project->id]));

        $data = $request->validated();

        if (isset($data['assignee_id'])) {
            $assignee = User::find($data['assignee_id']);

            if (! $assignee || ! $project->hasMember($assignee)) {
                throw ValidationException::withMessages(['assignee_id' => 'Tasks can only be assigned to project members.']);
            }
        }

        $task = $project->tasks()->create([
            ...$data,
            'status' => $data['status'] ?? TaskStatus::Backlog->value,
            'priority' => $data['priority'] ?? 'medium',
            'reporter_id' => $request->user()->id,
            'position' => $data['position'] ?? ($project->tasks()->max('position') + 1),
        ]);

        $this->activity->log('task.created', $task, $request->user(), $project, null, ['title' => $task->title]);

        $payload = $this->present($task->fresh(['assignee', 'reporter']));
        broadcast(new TaskChanged($project, 'created', $payload))->toOthers();

        if ($task->assignee_id && $task->assignee_id !== $request->user()->id) {
            $this->notifications->notify(
                $task->assignee,
                'task.assigned',
                'New task assigned',
                "{$request->user()->name} assigned you \"{$task->title}\".",
                route('tasks.index', ['project' => $project->id]),
            );
        }

        return response()->json(['task' => $payload], 201);
    }

    public function show(Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        $task->load([
            'assignee:id,name,username,avatar_path',
            'reporter:id,name,avatar_path',
            'milestone:id,name',
            'sprint:id,name',
            'subtasks',
            'comments.user:id,name,avatar_path',
            'attachments',
        ]);

        return response()->json([
            'task' => [
                ...$this->present($task),
                'comments' => $task->comments->map(fn ($comment) => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'created_at' => $comment->created_at?->toIso8601String(),
                    'user' => $comment->user?->only(['id', 'name', 'avatar_path']),
                    'user_avatar_url' => $comment->user?->avatar_url,
                ]),
                'attachments' => $task->attachments,
                'subtasks' => $task->subtasks,
            ],
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        Gate::authorize('update', $task);

        $data = $request->validated();

        if (array_key_exists('assignee_id', $data) && $data['assignee_id'] !== null) {
            $assignee = User::find($data['assignee_id']);

            if (! $assignee || ! $task->project->hasMember($assignee)) {
                throw ValidationException::withMessages(['assignee_id' => 'Tasks can only be assigned to project members.']);
            }
        }

        $previousStatus = $task->status;
        $previousAssignee = $task->assignee_id;

        if (isset($data['status'])) {
            $status = TaskStatus::from($data['status']);
            $data['completed_at'] = $status->isDone() ? ($task->completed_at ?? now()) : null;
        }

        $task->update($data);

        $this->activity->log('task.updated', $task, $request->user(), $task->project, null, [
            'changes' => array_keys($data),
        ]);

        $payload = $this->present($task->fresh(['assignee', 'reporter']));
        broadcast(new TaskChanged($task->project, 'updated', $payload))->toOthers();

        if ($task->assignee_id && $task->assignee_id !== $previousAssignee && $task->assignee_id !== $request->user()->id) {
            $this->notifications->notify(
                $task->assignee,
                'task.assigned',
                'Task assigned',
                "{$request->user()->name} assigned you \"{$task->title}\".",
                route('tasks.index', ['project' => $task->project_id]),
            );
        }

        if ($previousStatus !== $task->status && $task->reporter_id && $task->reporter_id !== $request->user()->id) {
            $this->notifications->notify(
                $task->reporter,
                'task.status',
                'Task status changed',
                "\"{$task->title}\" is now {$task->status->label()}.",
                route('tasks.index', ['project' => $task->project_id]),
            );
        }

        return response()->json(['task' => $payload]);
    }

    public function move(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('reorder', $task);

        $data = $request->validate([
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'position' => ['required', 'integer', 'min:0'],
        ]);

        $status = TaskStatus::from($data['status']);

        $task->update([
            'status' => $status,
            'position' => $data['position'],
            'completed_at' => $status->isDone() ? ($task->completed_at ?? now()) : null,
        ]);

        $this->activity->log('task.moved', $task, $request->user(), $task->project, null, [
            'status' => $status->value,
        ]);

        $payload = $this->present($task->fresh(['assignee', 'reporter']));
        broadcast(new TaskChanged($task->project, 'moved', $payload))->toOthers();

        return response()->json(['task' => $payload]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        $this->activity->log('task.deleted', $task, $request->user(), $task->project);

        broadcast(new TaskChanged($task->project, 'deleted', ['id' => $task->id]))->toOthers();

        return response()->json(['message' => 'Task deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Task $task): array
    {
        return [
            'id' => $task->id,
            'project_id' => $task->project_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status?->value,
            'status_label' => $task->status?->label(),
            'priority' => $task->priority?->value,
            'position' => $task->position,
            'assignee_id' => $task->assignee_id,
            'assignee' => $task->assignee ? [
                'id' => $task->assignee->id,
                'name' => $task->assignee->name,
                'username' => $task->assignee->username,
                'avatar_url' => $task->assignee->avatar_url,
            ] : null,
            'reporter' => $task->reporter?->only(['id', 'name']),
            'milestone_id' => $task->milestone_id,
            'sprint_id' => $task->sprint_id,
            'parent_id' => $task->parent_id,
            'due_date' => $task->due_date?->toDateString(),
            'estimated_hours' => $task->estimated_hours,
            'completed_at' => $task->completed_at?->toIso8601String(),
            'overdue' => $task->isOverdue(),
            'comments_count' => $task->comments_count ?? null,
            'attachments_count' => $task->attachments_count ?? null,
            'created_at' => $task->created_at?->toIso8601String(),
        ];
    }
}
