<?php

namespace App\Policies;

use App\Models\ProjectFile;
use App\Models\User;

class ProjectFilePolicy
{
    public function view(User $user, ProjectFile $file): bool
    {
        return $user->canAccessProject($file->project);
    }

    public function create(User $user, ProjectFile $file): bool
    {
        return $user->can('editFiles', $file->project);
    }

    public function update(User $user, ProjectFile $file): bool
    {
        return $user->can('editFiles', $file->project);
    }

    public function delete(User $user, ProjectFile $file): bool
    {
        return $user->can('editFiles', $file->project);
    }
}
