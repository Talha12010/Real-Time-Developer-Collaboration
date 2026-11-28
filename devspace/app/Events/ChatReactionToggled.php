<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;

class ChatReactionToggled extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $reaction
     */
    public function __construct(public Chat $chat, array $reaction)
    {
        $this->payload = $reaction;
    }

    public function broadcastAs(): string
    {
        return 'message.reaction';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->chat->id)];
    }
}
