<?php

namespace App\Enums;

enum MeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Ended = 'ended';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function isJoinable(): bool
    {
        return $this !== self::Ended;
    }
}
