<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\ActivityLogger;
use App\Services\Git\GitService;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProvisionWorkspace implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $projectId) {}

    public function handle(WorkspaceService $workspaces, GitService $git, ActivityLogger $activity): void
    {
        $project = Project::with(['workspace', 'owner'])->find($this->projectId);

        if (! $project) {
            return;
        }

        $hasRepository = filled($project->repository_url);
        $workspace = $workspaces->provision($project, seed: ! $hasRepository);

        if ($hasRepository) {
            try {
                $git->clone($project);
                $workspaces->syncWorkspaceToDatabase($project, $workspace);
            } catch (Throwable $e) {
                Log::warning('Repository clone failed during provisioning', [
                    'project_id' => $project->id,
                    'error' => $e->getMessage(),
                ]);

                $workspaces->seedFromDatabase($project, $workspace);
            }
        }

        $activity->log('workspace.provisioned', $workspace, $project->owner, $project, null, [
            'driver' => $workspace->driver,
            'runtime' => $workspace->runtime,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Workspace provisioning job failed', [
            'project_id' => $this->projectId,
            'error' => $exception->getMessage(),
        ]);
    }
}
