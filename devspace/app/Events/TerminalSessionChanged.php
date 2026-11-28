<?php

namespace App\Events;

use App\Models\Workspace;
use Illuminate\Broadcasting\PrivateChannel;

class TerminalSessionChanged extends RealtimeEvent
{
    /**
     * @param  array<string, mixed>  $session
     */
    public function __construct(public Workspace $workspace, public string $action, array $session)
    {
        $this->payload = ['action' => $action, 'session' => $session];
    }

    public function broadcastAs(): string
    {
        return 'terminal.session';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('project.'.$this->workspace->project_id)];
    }
}
