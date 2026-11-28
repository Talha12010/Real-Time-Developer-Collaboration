<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;

class NotificationCreated extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $notification
     */
    public function __construct(public User $user, array $notification)
    {
        $this->payload = $notification;
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->user->id)];
    }
}
