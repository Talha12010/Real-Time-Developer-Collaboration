<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $user->canAccessProject($project);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canManageProject());
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canManageProject());
    }

    public function manageMembers(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canManageMembers());
    }

    public function editFiles(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canEditFiles());
    }

    public function useTerminal(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canUseTerminal());
    }

    public function deploy(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canDeploy());
    }

    public function manageGit(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canManageGit());
    }

    public function review(User $user, Project $project): bool
    {
        return $this->allows($user, $project, fn (ProjectRole $role) => $role->canReview());
    }

    private function allows(User $user, Project $project, callable $callback): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $role = $user->projectRole($project);

        if ($role !== null && $callback($role)) {
            return true;
        }

        $organization = $project->organization;

        return $organization !== null
            && in_array($user->organizationRole($organization), [OrganizationRole::Owner, OrganizationRole::Admin], true);
    }
}
