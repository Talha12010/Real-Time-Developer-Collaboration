<?php

namespace App\Events;

use App\Models\Meeting;
use Illuminate\Broadcasting\PrivateChannel;

class MeetingSignal extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $signal
     */
    public function __construct(public Meeting $meeting, array $signal)
    {
        $this->payload = $signal;
    }

    public function broadcastAs(): string
    {
        return 'meeting.signal';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('meeting.'.$this->meeting->id)];
    }
}
