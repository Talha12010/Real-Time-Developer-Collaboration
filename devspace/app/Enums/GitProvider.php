<?php

namespace App\Enums;

enum GitProvider: string
{
    case GitHub = 'github';
    case GitLab = 'gitlab';
    case Bitbucket = 'bitbucket';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::GitHub => 'GitHub',
            self::GitLab => 'GitLab',
            self::Bitbucket => 'Bitbucket',
            self::Custom => 'Git',
        };
    }

    public function apiBase(): ?string
    {
        return match ($this) {
            self::GitHub => 'https://api.github.com',
            self::GitLab => 'https://gitlab.com/api/v4',
            self::Bitbucket => 'https://api.bitbucket.org/2.0',
            self::Custom => null,
        };
    }
}
