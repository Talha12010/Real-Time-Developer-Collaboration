<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;

class ChatMessageDeleted extends RealtimeEvent
{
    public function __construct(public Chat $chat, public int $messageId)
    {
        $this->payload = ['message_id' => $messageId, 'chat_id' => $chat->id];
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->chat->id)];
    }
}
