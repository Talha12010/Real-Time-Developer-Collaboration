<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;

class ChatReadReceipt extends RealtimeEvent
{
    public function __construct(public Chat $chat, public int $userId)
    {
        $this->payload = [
            'chat_id' => $chat->id,
            'user_id' => $userId,
            'last_read_at' => now()->toIso8601String(),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.read';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->chat->id)];
    }
}
