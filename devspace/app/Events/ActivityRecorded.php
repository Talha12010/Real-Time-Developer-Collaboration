<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\PrivateChannel;

class ActivityRecorded extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $activity
     */
    public function __construct(public Project $project, array $activity)
    {
        $this->payload = $activity;
    }

    public function broadcastAs(): string
    {
        return 'activity.recorded';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->project->id)];
    }
}
