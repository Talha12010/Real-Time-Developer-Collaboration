<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;

class ChatMessageUpdated extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(public Chat $chat, array $message)
    {
        $this->payload = $message;
    }

    public function broadcastAs(): string
    {
        return 'message.updated';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->chat->id)];
    }
}
