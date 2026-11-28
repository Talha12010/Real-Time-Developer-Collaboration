<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageOrganization();
    }

    public function delete(User $user, Organization $organization): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->organizationRole($organization) === OrganizationRole::Owner;
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageMembers();
    }

    public function manageProjects(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageOrganization();
    }
}
