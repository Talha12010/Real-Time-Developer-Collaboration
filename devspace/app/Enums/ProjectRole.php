<?php

namespace App\Enums;

enum ProjectRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Developer = 'developer';
    case Viewer = 'viewer';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function canManageProject(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canEditFiles(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Developer], true);
    }

    public function canUseTerminal(): bool
    {
        return $this->canEditFiles();
    }

    public function canDeploy(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageGit(): bool
    {
        return $this->canEditFiles();
    }

    public function canReview(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Developer], true);
    }

    public function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Admin => 3,
            self::Developer => 2,
            self::Viewer => 1,
        };
    }
}
