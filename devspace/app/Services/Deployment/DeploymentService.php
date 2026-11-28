<?php

namespace App\Services\Deployment;

use App\Enums\DeploymentEnvironment;
use App\Enums\DeploymentStatus;
use App\Events\DeploymentStatusChanged;
use App\Jobs\RunDeployment;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeploymentService
{
    public function __construct(
        private NotificationService $notifications,
        private ActivityLogger $activity,
    ) {}

    public function queue(
        Project $project,
        User $user,
        string $environment = 'preview',
        ?string $buildCommand = null,
        ?string $commitSha = null,
    ): Deployment {
        $env = DeploymentEnvironment::tryFrom($environment) ?? DeploymentEnvironment::Preview;

        $deployment = Deployment::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'environment' => $env,
            'status' => DeploymentStatus::Queued,
            'commit_sha' => $commitSha,
            'build_command' => $buildCommand,
            'meta' => ['runtime' => $project->workspace?->runtime ?? 'php-8.4'],
        ]);

        RunDeployment::dispatch($deployment->id);

        $this->activity->log('deployment.queued', $deployment, $user, $project, null, [
            'environment' => $env->value,
        ]);

        broadcast(new DeploymentStatusChanged($project, $this->present($deployment)));

        return $deployment;
    }

    public function rollback(Deployment $target, User $user): Deployment
    {
        $project = $target->project;

        if (! in_array($target->status, [DeploymentStatus::Live, DeploymentStatus::Failed, DeploymentStatus::RolledBack], true)
            && $target->finished_at === null) {
            throw new RuntimeException('Only finished deployments can be rolled back to.');
        }

        return DB::transaction(function () use ($target, $project, $user) {
            $project->deployments()
                ->where('status', DeploymentStatus::Live->value)
                ->update(['status' => DeploymentStatus::RolledBack->value]);

            $target->forceFill(['status' => DeploymentStatus::Live])->save();

            $rollback = Deployment::create([
                'project_id' => $project->id,
                'user_id' => $user->id,
                'environment' => $target->environment,
                'status' => DeploymentStatus::Live,
                'commit_sha' => $target->commit_sha,
                'url' => $target->url,
                'started_at' => now(),
                'finished_at' => now(),
                'duration_ms' => 0,
                'rollback_of' => $target->id,
                'meta' => ['rollback' => true],
            ]);

            $project->forceFill(['active_deployment_id' => $rollback->id])->save();

            $this->activity->log('deployment.rolled_back', $rollback, $user, $project, null, [
                'target_deployment_id' => $target->id,
            ]);

            broadcast(new DeploymentStatusChanged($project, $this->present($rollback)));

            $this->notifications->notify(
                $user,
                'deployment.rolled_back',
                'Deployment rolled back',
                "{$project->name} was rolled back to deployment #{$target->id}.",
                route('projects.show', $project),
            );

            return $rollback;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Deployment $deployment): array
    {
        return [
            'id' => $deployment->id,
            'project_id' => $deployment->project_id,
            'environment' => $deployment->environment->value,
            'status' => $deployment->status->value,
            'commit_sha' => $deployment->commit_sha,
            'url' => $deployment->url,
            'started_at' => $deployment->started_at?->toIso8601String(),
            'finished_at' => $deployment->finished_at?->toIso8601String(),
            'duration_ms' => $deployment->duration_ms,
            'rollback_of' => $deployment->rollback_of,
            'created_at' => $deployment->created_at?->toIso8601String(),
        ];
    }
}
