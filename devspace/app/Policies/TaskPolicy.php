<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TaskPolicy
{
    use HandlesAuthorization;

    public function view(User $user, Task $task): bool
    {
        return $user->canAccessProject($task->project);
    }

    public function create(User $user, Task $task): bool
    {
        return $this->canWrite($user, $task);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->canWrite($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->canWrite($user, $task);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->canWrite($user, $task);
    }

    public function reorder(User $user, Task $task): bool
    {
        return $this->canWrite($user, $task);
    }

    private function canWrite(User $user, Task $task): bool
    {
        return $user->canAccessProject($task->project)
            && $user->can('editFiles', $task->project);
    }
}
