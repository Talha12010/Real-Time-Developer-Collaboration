<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrganizationRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationService;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrganizationController extends Controller
{
    public function __construct(
        private OrganizationService $organizations,
        private ProjectService $projects,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $organizations = $user->organizations()
            ->withCount(['members', 'projects'])
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $organization) => [
                ...$organization->only(['id', 'name', 'slug', 'description', 'owner_id', 'created_at']),
                'role' => $organization->pivot->role?->value,
                'members_count' => $organization->members_count,
                'projects_count' => $organization->projects_count,
            ]);

        return response()->json(['organizations' => $organizations]);
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->create($request->user(), $request->validated());

        return response()->json(['organization' => $organization->fresh()], 201);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        $organization->loadCount(['members', 'projects']);

        $members = $organization->memberships()
            ->with('user:id,name,username,email,avatar_path,last_seen_at')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user_id,
                'name' => $membership->user?->name,
                'username' => $membership->user?->username,
                'email' => $membership->user?->email,
                'avatar_url' => $membership->user?->avatar_url,
                'online' => (bool) $membership->user?->isOnline(),
                'role' => $membership->role?->value,
                'joined_at' => $membership->joined_at?->toIso8601String(),
            ]);

        $projects = $organization->projects()
            ->withCount('memberships')
            ->orderBy('name')
            ->get()
            ->map(fn ($project) => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'language' => $project->language,
                'status' => $project->status?->value,
                'members_count' => $project->memberships_count,
                'progress' => $project->progress(),
            ]);

        $invitations = Gate::allows('manageMembers', $organization)
            ? $organization->invitations()->whereNull('accepted_at')->latest()->get()->map(fn ($invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
                'created_at' => $invitation->created_at?->toIso8601String(),
            ])
            : [];

        return response()->json([
            'organization' => [
                ...$organization->only(['id', 'name', 'slug', 'description', 'owner_id', 'created_at']),
                'members_count' => $organization->members_count,
                'projects_count' => $organization->projects_count,
                'role' => $request->user()->organizationRole($organization)?->value,
                'members' => $members,
                'projects' => $projects,
                'invitations' => $invitations,
            ],
        ]);
    }

    public function update(Request $request, Organization $organization): JsonResponse
    {
        Gate::authorize('update', $organization);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $organization = $this->organizations->update($request->user(), $organization, $data);

        return response()->json(['organization' => $organization->fresh()]);
    }

    public function destroy(Request $request, Organization $organization): JsonResponse
    {
        Gate::authorize('delete', $organization);

        DB::transaction(function () use ($request, $organization) {
            $organization->projects()->get()->each(
                fn ($project) => $this->projects->delete($request->user(), $project),
            );

            $organization->delete();
        });

        return response()->json(['message' => 'Organization deleted.']);
    }
}
