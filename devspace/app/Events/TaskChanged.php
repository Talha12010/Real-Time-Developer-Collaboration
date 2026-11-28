<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class TaskChanged extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $task
     */
    public function __construct(public Project $project, public string $action, array $task)
    {
        $this->payload = ['action' => $action, 'task' => $task];
    }

    public function broadcastAs(): string
    {
        return 'task.changed';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
