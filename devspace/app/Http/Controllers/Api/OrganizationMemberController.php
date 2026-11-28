<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\InviteOrganizationMemberRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrganizationMemberController extends Controller
{
    public function __construct(private OrganizationService $organizations) {}

    public function index(Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        $members = $organization->memberships()
            ->with('user:id,name,username,email,avatar_path,last_seen_at')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user_id,
                'name' => $membership->user?->name,
                'username' => $membership->user?->username,
                'email' => $membership->user?->email,
                'avatar_url' => $membership->user?->avatar_url,
                'role' => $membership->role?->value,
                'joined_at' => $membership->joined_at?->toIso8601String(),
            ]);

        return response()->json(['members' => $members]);
    }

    public function store(InviteOrganizationMemberRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('manageMembers', $organization);

        $invitation = $this->organizations->invite(
            $request->user(),
            $organization,
            $request->validated('email'),
            OrganizationRole::from($request->validated('role') ?? OrganizationRole::Member->value),
        );

        return response()->json(['invitation' => [
            'id' => $invitation->id,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'expires_at' => $invitation->expires_at?->toIso8601String(),
        ]], 201);
    }

    public function update(Request $request, Organization $organization, User $user): JsonResponse
    {
        Gate::authorize('manageMembers', $organization);

        $data = $request->validate([
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ]);

        $this->organizations->updateMemberRole(
            $request->user(),
            $organization,
            $user,
            OrganizationRole::from($data['role']),
        );

        return response()->json(['message' => 'Member role updated.']);
    }

    public function destroy(Request $request, Organization $organization, User $user): JsonResponse
    {
        Gate::authorize('manageMembers', $organization);

        $this->organizations->removeMember($request->user(), $organization, $user);

        return response()->json(['message' => 'Member removed.']);
    }
}
