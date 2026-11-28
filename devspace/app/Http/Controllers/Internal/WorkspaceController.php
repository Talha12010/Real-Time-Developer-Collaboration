<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Workspace\WorkspaceManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function __construct(private WorkspaceManager $manager) {}

    public function runtime(Workspace $workspace): JsonResponse
    {
        $workspace->load('project:id,name,language,framework');

        $driver = $this->manager->driverFor($workspace);
        $rootPath = method_exists($driver, 'root') ? $driver->root($workspace) : null;

        return response()->json([
            'workspace' => [
                'id' => $workspace->id,
                'project_id' => $workspace->project_id,
                'name' => $workspace->name,
                'driver' => $workspace->driver,
                'runtime' => $workspace->runtime,
                'status' => $workspace->status->value,
                'container_id' => $workspace->container_id,
                'root_path' => $rootPath,
                'port' => $workspace->port,
                'preview_url' => $workspace->preview_url,
            ],
            'project' => $workspace->project?->only(['id', 'name', 'language', 'framework']),
        ]);
    }

    public function heartbeat(Workspace $workspace, Request $request): JsonResponse
    {
        $workspace->forceFill(['last_activity_at' => now()])->save();

        return response()->json(['ok' => true, 'status' => $workspace->status->value]);
    }
}
