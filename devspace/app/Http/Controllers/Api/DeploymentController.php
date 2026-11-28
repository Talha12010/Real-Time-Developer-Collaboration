<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDeploymentRequest;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\Deployment\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DeploymentController extends Controller
{
    public function __construct(private DeploymentService $deployments) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $deployments = $project->deployments()
            ->with('user:id,name,avatar_path')
            ->withCount('logs')
            ->latest()
            ->limit(40)
            ->get()
            ->map(fn (Deployment $deployment) => [
                ...$this->deployments->present($deployment),
                'logs_count' => $deployment->logs_count,
            ]);

        return response()->json(['deployments' => $deployments]);
    }

    public function store(StoreDeploymentRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('deploy', $project);

        $deployment = $this->deployments->queue(
            $project,
            $request->user(),
            $request->validated('environment'),
            $request->validated('build_command'),
            $request->validated('commit_sha'),
        );

        if ($request->validated('runtime')) {
            $deployment->forceFill([
                'meta' => array_merge($deployment->meta ?? [], ['runtime' => $request->validated('runtime')]),
            ])->save();
        }

        return response()->json(['deployment' => $this->deployments->present($deployment->fresh())], 201);
    }

    public function show(Deployment $deployment): JsonResponse
    {
        Gate::authorize('view', $deployment);

        $deployment->load(['logs' => fn ($q) => $q->orderBy('id')]);

        return response()->json([
            'deployment' => [
                ...$this->deployments->present($deployment),
                'logs' => $deployment->logs,
            ],
        ]);
    }

    public function logs(Request $request, Deployment $deployment): JsonResponse
    {
        Gate::authorize('view', $deployment);

        $logs = $deployment->logs()
            ->when($request->integer('after_id'), fn ($q, $after) => $q->where('id', '>', $after))
            ->orderBy('id')
            ->limit(500)
            ->get();

        return response()->json(['logs' => $logs]);
    }

    public function rollback(Request $request, Deployment $deployment): JsonResponse
    {
        Gate::authorize('rollback', $deployment);

        $rollback = $this->deployments->rollback($deployment, $request->user());

        return response()->json(['deployment' => $this->deployments->present($rollback)]);
    }
}
