<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

abstract class RealtimeEvent implements ShouldBroadcastNow
{
    /**
     * @var array<string, mixed>
     */
    public array $payload = [];

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'payload' => $this->payload,
            'at' => now()->toIso8601String(),
        ];
    }
}
