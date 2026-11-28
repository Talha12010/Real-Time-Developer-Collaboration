<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Backlog = 'backlog';
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Backlog => 'Backlog',
            self::Todo => 'To Do',
            self::InProgress => 'In Progress',
            self::InReview => 'In Review',
            self::Completed => 'Completed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Backlog => 'zinc',
            self::Todo => 'blue',
            self::InProgress => 'amber',
            self::InReview => 'violet',
            self::Completed => 'emerald',
        };
    }

    public function isDone(): bool
    {
        return $this === self::Completed;
    }
}
