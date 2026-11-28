<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class FileUpdated extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $file
     */
    public function __construct(public Project $project, public string $action, array $file)
    {
        $this->payload = ['action' => $action, 'file' => $file];
    }

    public function broadcastAs(): string
    {
        return 'file.updated';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
