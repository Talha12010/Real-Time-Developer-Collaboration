<?php

namespace App\Jobs;

use App\Enums\DeploymentStatus;
use App\Events\DeploymentStatusChanged;
use App\Models\Deployment;
use App\Models\DeploymentLog;
use App\Services\ActivityLogger;
use App\Services\Deployment\DeploymentService;
use App\Services\NotificationService;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunDeployment implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $deploymentId) {}

    public function handle(
        WorkspaceService $workspaces,
        DeploymentService $deployments,
        NotificationService $notifications,
        ActivityLogger $activity,
    ): void {
        $deployment = Deployment::with(['project.workspace', 'user'])->find($this->deploymentId);

        if (! $deployment) {
            return;
        }

        $project = $deployment->project;
        $startedAt = microtime(true);

        $deployment->forceFill([
            'status' => DeploymentStatus::Building,
            'started_at' => now(),
        ])->save();

        $this->log($deployment, 'info', 'Deployment started for '.$project->name.'.');
        $this->broadcast($deployment, $deployments);

        try {
            $runtimeKey = (string) data_get($deployment->meta, 'runtime', 'php-8.4');
            $runtime = (array) config('devspace.runtimes.'.$runtimeKey, []);
            $buildCommand = $deployment->build_command ?: ($runtime['build_command'] ?? null);

            if ($buildCommand) {
                $this->log($deployment, 'info', '$ '.$buildCommand);

                $result = $workspaces->exec($project, $buildCommand, 1500, $deployment->user);

                foreach (preg_split('/\r?\n/', trim($result['output'])) as $line) {
                    if (trim($line) !== '') {
                        $this->log($deployment, $result['exit_code'] === 0 ? 'info' : 'error', mb_substr($line, 0, 4000));
                    }
                }

                if ($result['exit_code'] !== 0) {
                    throw new \RuntimeException('Build command failed with exit code '.$result['exit_code'].'.');
                }
            }

            $deployment->forceFill(['status' => DeploymentStatus::Deploying])->save();
            $this->log($deployment, 'info', 'Starting application server.');
            $this->broadcast($deployment, $deployments);

            $port = (int) ($project->workspace?->port ?: ($runtime['default_port'] ?? config('devspace.workspace.default_port')));
            $devCommand = str_replace('{port}', (string) $port, (string) ($runtime['dev_command'] ?? 'npx serve -l {port} .'));

            $preview = $workspaces->startPreview($project, $deployment->user, $devCommand);

            if (! $preview['running']) {
                if ($preview['log'] !== '') {
                    $this->log($deployment, 'error', mb_substr($preview['log'], 0, 4000));
                }

                throw new \RuntimeException('Application server did not become reachable on port '.$port.'.');
            }

            $duration = (int) ((microtime(true) - $startedAt) * 1000);

            $deployment->forceFill([
                'status' => DeploymentStatus::Live,
                'url' => $preview['url'],
                'finished_at' => now(),
                'duration_ms' => $duration,
            ])->save();

            $project->forceFill(['active_deployment_id' => $deployment->id])->save();

            $this->log($deployment, 'info', 'Deployment live at '.$preview['url']);
            $this->broadcast($deployment, $deployments);

            $activity->log('deployment.live', $deployment, $deployment->user, $project, null, [
                'url' => $preview['url'],
            ]);

            if ($deployment->user) {
                $notifications->notify(
                    $deployment->user,
                    'deployment.live',
                    'Deployment live',
                    "{$project->name} is live.",
                    $preview['url'] ?? route('projects.show', $project),
                );
            }
        } catch (Throwable $e) {
            $deployment->forceFill([
                'status' => DeploymentStatus::Failed,
                'finished_at' => now(),
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            ])->save();

            $this->log($deployment, 'error', $e->getMessage());
            $this->broadcast($deployment, $deployments);

            if ($deployment->user) {
                $notifications->notify(
                    $deployment->user,
                    'deployment.failed',
                    'Deployment failed',
                    "{$project->name}: ".$e->getMessage(),
                    route('projects.show', $project),
                );
            }

            Log::error('Deployment failed', [
                'deployment_id' => $deployment->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function log(Deployment $deployment, string $level, string $message): void
    {
        DeploymentLog::create([
            'deployment_id' => $deployment->id,
            'level' => $level,
            'message' => $message,
            'created_at' => now(),
        ]);
    }

    private function broadcast(Deployment $deployment, DeploymentService $deployments): void
    {
        broadcast(new DeploymentStatusChanged($deployment->project, $deployments->present($deployment->refresh())));
    }
}
