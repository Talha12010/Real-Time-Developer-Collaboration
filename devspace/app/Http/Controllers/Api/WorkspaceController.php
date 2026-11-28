<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkspaceController extends Controller
{
    public function __construct(private WorkspaceService $workspaces) {}

    public function show(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $workspace = $this->workspaces->ensure($project);

        return response()->json([
            'workspace' => [
                ...$this->workspaces->present($workspace),
                'processes' => $workspace->isRunning() ? $this->workspaces->processes($project) : [],
                'files_count' => $project->files()->count(),
                'terminals' => $workspace->terminalSessions()
                    ->with('user:id,name')
                    ->where('status', 'active')
                    ->get()
                    ->map(fn ($session) => [
                        'id' => $session->id,
                        'label' => $session->label,
                        'user' => $session->user?->only(['id', 'name']),
                        'started_at' => $session->started_at?->toIso8601String(),
                    ]),
            ],
            'permissions' => [
                'terminal' => Gate::allows('useTerminal', $project),
                'edit_files' => Gate::allows('editFiles', $project),
                'manage' => Gate::allows('update', $project),
            ],
        ]);
    }

    public function provision(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $workspace = $this->workspaces->provision($project, (bool) $request->boolean('seed', true));

        return response()->json(['workspace' => $this->workspaces->present($workspace->fresh())]);
    }

    public function start(Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $workspace = $this->workspaces->start($project);

        return response()->json(['workspace' => $this->workspaces->present($workspace->fresh())]);
    }

    public function stop(Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $workspace = $this->workspaces->stop($project);

        return response()->json(['workspace' => $this->workspaces->present($workspace->fresh())]);
    }

    public function resources(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $workspace = $this->workspaces->ensure($project);

        if ($workspace->isRunning()) {
            $this->workspaces->recordResources($workspace);
        }

        return response()->json([
            'current' => $workspace->fresh()->resources,
            'samples' => $workspace->resourceSamples()
                ->latest('recorded_at')
                ->limit(30)
                ->get(['cpu_percent', 'memory_mb', 'disk_mb', 'pids', 'recorded_at'])
                ->reverse()
                ->values(),
        ]);
    }

    public function processes(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['processes' => $this->workspaces->processes($project)]);
    }

    public function killProcess(Request $request, Project $project, int $pid): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        if ($pid <= 0) {
            throw ValidationException::withMessages(['pid' => 'Invalid process id.']);
        }

        $this->workspaces->exec($project, 'kill -9 '.$pid, 15, $request->user());

        return response()->json(['message' => 'Process terminated.']);
    }
}
