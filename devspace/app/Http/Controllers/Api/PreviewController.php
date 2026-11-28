<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PreviewController extends Controller
{
    public function __construct(private WorkspaceService $workspaces) {}

    public function start(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $data = $request->validate([
            'command' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->workspaces->startPreview($project, $request->user(), $data['command'] ?? null);

        return response()->json($result, $result['running'] ? 200 : 422);
    }

    public function stop(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $workspace = $this->workspaces->stopPreview($project, $request->user());

        return response()->json([
            'workspace' => $this->workspaces->present($workspace->fresh()),
        ]);
    }
}
