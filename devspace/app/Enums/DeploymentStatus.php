<?php

namespace App\Enums;

enum DeploymentStatus: string
{
    case Queued = 'queued';
    case Building = 'building';
    case Deploying = 'deploying';
    case Live = 'live';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Building => 'Building',
            self::Deploying => 'Deploying',
            self::Live => 'Live',
            self::Failed => 'Failed',
            self::RolledBack => 'Rolled back',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Live, self::Failed, self::RolledBack], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued, self::Building, self::Deploying => 'amber',
            self::Live => 'emerald',
            self::Failed => 'rose',
            self::RolledBack => 'zinc',
        };
    }
}
