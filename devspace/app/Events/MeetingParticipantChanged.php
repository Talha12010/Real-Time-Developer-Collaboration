<?php

namespace App\Events;

use App\Models\Meeting;
use Illuminate\Broadcasting\PrivateChannel;

class MeetingParticipantChanged extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $participant
     */
    public function __construct(public Meeting $meeting, public string $action, array $participant)
    {
        $this->payload = ['action' => $action, 'participant' => $participant];
    }

    public function broadcastAs(): string
    {
        return 'meeting.participant';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('meeting.'.$this->meeting->id)];
    }
}
