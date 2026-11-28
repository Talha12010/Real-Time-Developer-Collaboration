<?php

namespace App\Events;

use App\Models\Meeting;
use Illuminate\Broadcasting\PrivateChannel;

class MeetingEnded extends RealtimeEvent
{
    public function __construct(public Meeting $meeting)
    {
        $this->payload = ['meeting_id' => $meeting->id];
    }

    public function broadcastAs(): string
    {
        return 'meeting.ended';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('meeting.'.$this->meeting->id)];
    }
}
