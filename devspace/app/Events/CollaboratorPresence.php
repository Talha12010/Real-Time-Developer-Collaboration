<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class CollaboratorPresence extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $presence
     */
    public function __construct(public Project $project, array $presence)
    {
        $this->payload = $presence;
    }

    public function broadcastAs(): string
    {
        return 'collaborator.presence';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
