<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class WorkspaceStatusChanged extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $workspace
     */
    public function __construct(public Project $project, array $workspace)
    {
        $this->payload = $workspace;
    }

    public function broadcastAs(): string
    {
        return 'workspace.status';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
