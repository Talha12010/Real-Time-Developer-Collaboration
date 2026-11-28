<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->canAccessProject($workspace->project);
    }

    public function useTerminal(User $user, Workspace $workspace): bool
    {
        return $user->can('useTerminal', $workspace->project);
    }

    public function manage(User $user, Workspace $workspace): bool
    {
        return $user->can('update', $workspace->project);
    }
}
