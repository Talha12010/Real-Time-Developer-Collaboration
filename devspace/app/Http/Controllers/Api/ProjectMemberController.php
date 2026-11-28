<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddProjectMemberRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectMemberController extends Controller
{
    public function __construct(private ProjectService $projects) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $members = $project->memberships()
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
            ]);

        $candidates = collect();

        if (Gate::allows('manageMembers', $project) && $project->organization_id) {
            $candidates = $project->organization->members()
                ->whereNotIn('users.id', $project->memberships()->pluck('user_id'))
                ->get(['users.id', 'users.name', 'users.username', 'users.avatar_path'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'avatar_url' => $user->avatar_url,
                ]);
        }

        return response()->json(['members' => $members, 'candidates' => $candidates]);
    }

    public function store(AddProjectMemberRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('manageMembers', $project);

        $member = User::whereRaw('lower(email) = ?', [strtolower($request->validated('email'))])->first();

        if (! $member) {
            throw ValidationException::withMessages([
                'email' => 'No DevSpace account uses this email yet. Invite them to the organization first.',
            ]);
        }

        $this->projects->addMember(
            $request->user(),
            $project,
            $member,
            ProjectRole::from($request->validated('role') ?? ProjectRole::Developer->value),
        );

        return response()->json(['message' => 'Member added.'], 201);
    }

    public function update(Request $request, Project $project, User $user): JsonResponse
    {
        Gate::authorize('manageMembers', $project);

        $data = $request->validate([
            'role' => ['required', Rule::in([ProjectRole::Admin->value, ProjectRole::Developer->value, ProjectRole::Viewer->value])],
        ]);

        if ($project->owner_id === $user->id) {
            throw ValidationException::withMessages(['role' => 'The project owner role cannot be changed.']);
        }

        $this->projects->updateMemberRole($request->user(), $project, $user, ProjectRole::from($data['role']));

        return response()->json(['message' => 'Member role updated.']);
    }

    public function destroy(Request $request, Project $project, User $user): JsonResponse
    {
        if ($request->user()->id !== $user->id) {
            Gate::authorize('manageMembers', $project);
        }

        $this->projects->removeMember($request->user(), $project, $user);

        return response()->json(['message' => 'Member removed.']);
    }
}
