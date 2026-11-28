<?php

namespace App\Policies;

use App\Models\GitRepository;
use App\Models\User;

class GitRepositoryPolicy
{
    public function view(User $user, GitRepository $repository): bool
    {
        return $user->canAccessProject($repository->project);
    }

    public function manage(User $user, GitRepository $repository): bool
    {
        return $user->can('manageGit', $repository->project);
    }
}
