<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationPageController extends Controller
{
    public function index(Request $request): Response
    {
        $organizations = $request->user()->organizations()
            ->withCount(['members', 'projects'])
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $organization) => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'description' => $organization->description,
                'role' => $organization->pivot->role?->value,
                'members_count' => $organization->members_count,
                'projects_count' => $organization->projects_count,
            ]);

        return Inertia::render('organizations/index', [
            'organizations' => $organizations,
        ]);
    }

    public function show(Request $request, Organization $organization): Response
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
            ])
            : [];

        return Inertia::render('organizations/show', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'description' => $organization->description,
                'owner_id' => $organization->owner_id,
                'role' => $request->user()->organizationRole($organization)?->value,
                'members' => $members,
                'projects' => $projects,
                'invitations' => $invitations,
            ],
        ]);
    }
}
