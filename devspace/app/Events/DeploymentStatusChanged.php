<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class DeploymentStatusChanged extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $deployment
     */
    public function __construct(public Project $project, array $deployment)
    {
        $this->payload = $deployment;
    }

    public function broadcastAs(): string
    {
        return 'deployment.status';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
