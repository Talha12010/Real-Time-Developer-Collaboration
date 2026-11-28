<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\PrivateChannel;

class ChatTyping extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $user
     */
    public function __construct(public Chat $chat, array $user, public bool $typing = true)
    {
        $this->payload = ['user' => $user, 'typing' => $typing];
    }

    public function broadcastAs(): string
    {
        return 'message.typing';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->chat->id)];
    }
}
