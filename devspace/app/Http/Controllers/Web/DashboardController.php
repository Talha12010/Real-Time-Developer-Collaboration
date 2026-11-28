<?php

namespace App\Http\Controllers\Web;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\TerminalSession;
use App\Models\Workspace;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $projectIds = $user->accessibleProjectIds();
        $openStatuses = [
            TaskStatus::Backlog->value,
            TaskStatus::Todo->value,
            TaskStatus::InProgress->value,
            TaskStatus::InReview->value,
        ];

        $projects = Project::query()
            ->whereIn('id', $projectIds)
            ->with(['owner:id,name,avatar_path', 'organization:id,name'])
            ->withCount('memberships')
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get()
            ->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'language' => $project->language,
                'organization' => $project->organization?->only(['id', 'name']),
                'owner' => $project->owner?->only(['id', 'name']),
                'members_count' => $project->memberships_count,
                'progress' => $project->progress(),
                'updated_at' => $project->updated_at?->toIso8601String(),
            ]);

        $myTasks = Task::query()
            ->whereIn('project_id', $projectIds)
            ->where('assignee_id', $user->id)
            ->whereIn('status', $openStatuses)
            ->with(['project:id,name'])
            ->orderByRaw('case when due_date is null then 1 else 0 end')
            ->orderBy('due_date')
            ->limit(8)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
                'project' => $task->project?->only(['id', 'name']),
            ]);

        $deadlines = Task::query()
            ->whereIn('project_id', $projectIds)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(7))
            ->with(['project:id,name', 'assignee:id,name'])
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'due_date' => $task->due_date?->toDateString(),
                'overdue' => $task->isOverdue(),
                'project' => $task->project?->only(['id', 'name']),
                'assignee' => $task->assignee?->only(['id', 'name']),
            ]);

        $recentActivity = ActivityLog::query()
            ->whereIn('project_id', $projectIds)
            ->with(['user:id,name,avatar_path', 'project:id,name'])
            ->latest('created_at')
            ->limit(15)
            ->get()
            ->map(fn (ActivityLog $activity) => [
                ...$this->activity->present($activity),
                'project' => $activity->project?->only(['id', 'name']),
            ]);

        $productivity = DB::table('tasks')
            ->join('users', 'users.id', '=', 'tasks.assignee_id')
            ->whereIn('tasks.project_id', $projectIds)
            ->whereNotNull('tasks.completed_at')
            ->where('tasks.completed_at', '>=', now()->subDays(7))
            ->whereNull('tasks.deleted_at')
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id as user_id, users.name, count(*) as completed')
            ->orderByDesc('completed')
            ->limit(8)
            ->get();

        $completedThisWeek = Task::query()
            ->whereIn('project_id', $projectIds)
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', now()->subDays(7))
            ->count();

        $createdThisWeek = Task::query()
            ->whereIn('project_id', $projectIds)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $upcomingMeetings = Meeting::query()
            ->where('status', '!=', 'ended')
            ->where(function ($query) use ($user, $projectIds) {
                $query->where('host_id', $user->id)
                    ->orWhereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                    ->orWhereIn('project_id', $projectIds);
            })
            ->with('host:id,name')
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get()
            ->map(fn (Meeting $meeting) => [
                'id' => $meeting->id,
                'title' => $meeting->title,
                'status' => $meeting->status->value,
                'scheduled_at' => $meeting->scheduled_at?->toIso8601String(),
                'host' => $meeting->host?->only(['id', 'name']),
            ]);

        return Inertia::render('dashboard', [
            'stats' => [
                'active_projects' => $projectIds->count(),
                'team_members' => DB::table('project_members')->whereIn('project_id', $projectIds)->distinct()->count('user_id'),
                'my_open_tasks' => Task::whereIn('project_id', $projectIds)->where('assignee_id', $user->id)->whereIn('status', $openStatuses)->count(),
                'tasks_in_review' => Task::whereIn('project_id', $projectIds)->where('status', TaskStatus::InReview->value)->count(),
                'active_workspaces' => Workspace::whereIn('project_id', $projectIds)->where('status', 'running')->count(),
                'running_terminals' => TerminalSession::whereHas('workspace', fn ($q) => $q->whereIn('project_id', $projectIds))->where('status', 'active')->count(),
                'live_deployments' => Deployment::whereIn('project_id', $projectIds)->where('status', 'live')->count(),
                'upcoming_meetings' => $upcomingMeetings->count(),
                'completed_this_week' => $completedThisWeek,
                'created_this_week' => $createdThisWeek,
            ],
            'projects' => $projects,
            'my_tasks' => $myTasks,
            'deadlines' => $deadlines,
            'recent_activity' => $recentActivity,
            'productivity' => $productivity,
            'meetings' => $upcomingMeetings,
        ]);
    }
}
