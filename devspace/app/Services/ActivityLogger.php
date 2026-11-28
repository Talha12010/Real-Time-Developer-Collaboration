<?php

namespace App\Services;

use App\Events\ActivityRecorded;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?User $user = null,
        ?Project $project = null,
        ?Organization $organization = null,
        array $meta = [],
    ): ActivityLog {
        $activity = ActivityLog::create([
            'organization_id' => $organization?->id ?? $project?->organization_id,
            'project_id' => $project?->id,
            'user_id' => $user?->id,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'action' => $action,
            'meta' => $meta,
            'created_at' => now(),
        ]);

        $activity->setRelation('user', $user);
        $activity->setRelation('project', $project);

        if ($project) {
            broadcast(new ActivityRecorded($project, $this->present($activity)))->toOthers();
        }

        return $activity;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ActivityLog $activity): array
    {
        return [
            'id' => $activity->id,
            'action' => $activity->action,
            'meta' => $activity->meta,
            'created_at' => $activity->created_at?->toIso8601String(),
            'user' => $activity->user ? [
                'id' => $activity->user->id,
                'name' => $activity->user->name,
                'avatar_url' => $activity->user->avatar_url,
            ] : null,
        ];
    }
}
