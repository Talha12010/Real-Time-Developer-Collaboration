<?php

namespace App\Policies;

use App\Models\Deployment;
use App\Models\User;

class DeploymentPolicy
{
    public function view(User $user, Deployment $deployment): bool
    {
        return $user->canAccessProject($deployment->project);
    }

    public function create(User $user, Deployment $deployment): bool
    {
        return $user->can('deploy', $deployment->project);
    }

    public function rollback(User $user, Deployment $deployment): bool
    {
        return $user->can('deploy', $deployment->project);
    }
}
