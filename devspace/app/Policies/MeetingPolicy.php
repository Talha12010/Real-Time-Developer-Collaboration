<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function view(User $user, Meeting $meeting): bool
    {
        return $meeting->canJoin($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return $meeting->canManage($user);
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $meeting->canManage($user);
    }

    public function signal(User $user, Meeting $meeting): bool
    {
        return $meeting->participants()
            ->where('user_id', $user->id)
            ->where('status', 'joined')
            ->exists()
            || $meeting->host_id === $user->id;
    }
}
