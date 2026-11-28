<?php

namespace App\Enums;

enum WorkspaceStatus: string
{
    case Provisioning = 'provisioning';
    case Running = 'running';
    case Stopped = 'stopped';
    case Error = 'error';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function isUsable(): bool
    {
        return $this === self::Running;
    }
}
