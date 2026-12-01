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

    public function runtime(int $workspace): JsonResponse
    {
        $workspace = Workspace::query()->with('project:id,name,language,framework')->findOrFail($workspace);

        $driver = $this->manager->driverFor($workspace);
        $rootPath = method_exists($driver, 'root') ? $driver->root($workspace) : null;

        return response()->json([
            'workspace' => [
                'id' => $workspace->id,
                'project_id' => $workspace->project_id,
                'name' => $workspace->name,
                'driver' => $workspace->driver,
                'runtime' => $workspace->runtime,
                'status' => is_object($workspace->status) && property_exists($workspace->status, 'value')
                    ? $workspace->status->value
                    : (string) ($workspace->status ?? 'provisioning'),
                'container_id' => $workspace->container_id,
                'root_path' => $rootPath,
                'port' => $workspace->port,
                'preview_url' => $workspace->preview_url,
            ],
            'project' => $workspace->project?->only(['id', 'name', 'language', 'framework']),
        ]);
    }

    public function heartbeat(int $workspace, Request $request): JsonResponse
    {
        $workspace = Workspace::query()->findOrFail($workspace);

        $workspace->forceFill(['last_activity_at' => now()])->save();

        $status = is_object($workspace->status) && property_exists($workspace->status, 'value')
            ? $workspace->status->value
            : (string) ($workspace->status ?? 'provisioning');

        return response()->json(['ok' => true, 'status' => $status]);
    }
}
