<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConnectGitRequest;
use App\Http\Requests\CreatePullRequestRequest;
use App\Models\GitPullRequest;
use App\Models\Project;
use App\Services\Git\GitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GitController extends Controller
{
    public function __construct(private GitService $git) {}

    public function connect(ConnectGitRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $repository = $this->git->connect($project, $request->user(), $request->validated());

        return response()->json(['repository' => [
            'id' => $repository->id,
            'provider' => $repository->provider->value,
            'remote_url' => $repository->remote_url,
            'default_branch' => $repository->default_branch,
            'status' => $repository->status,
        ]]);
    }

    public function clone(Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        return response()->json(['result' => $this->git->clone($project)]);
    }

    public function status(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['status' => $this->git->status($project)]);
    }

    public function branches(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['branches' => $this->git->branches($project)]);
    }

    public function checkout(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $data = $request->validate([
            'branch' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
        ]);

        return response()->json(['result' => $this->git->checkout($project, $data['branch'])]);
    }

    public function createBranch(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
            'from' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
        ]);

        return response()->json(['result' => $this->git->createBranch($project, $data['name'], $data['from'] ?? null)]);
    }

    public function commit(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:500'],
        ]);

        return response()->json(['result' => $this->git->commit($project, $data['message'], $request->user())]);
    }

    public function push(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $data = $request->validate([
            'branch' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
        ]);

        return response()->json(['result' => $this->git->push($project, $data['branch'] ?? null)]);
    }

    public function pull(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('manageGit', $project);

        $data = $request->validate([
            'branch' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
        ]);

        return response()->json(['result' => $this->git->pull($project, $data['branch'] ?? null)]);
    }

    public function log(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['commits' => $this->git->log($project)]);
    }

    public function diff(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $data = $request->validate([
            'path' => ['nullable', 'string', 'max:512'],
        ]);

        return response()->json(['diff' => $this->git->diff($project, $data['path'] ?? null)]);
    }

    public function pullRequests(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['pull_requests' => $this->git->pullRequests($project)]);
    }

    public function createPullRequest(CreatePullRequestRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('review', $project);

        $pullRequest = $this->git->createPullRequest($project, $request->user(), $request->validated());

        return response()->json(['pull_request' => $this->presentPullRequest($pullRequest)], 201);
    }

    public function mergePullRequest(Request $request, Project $project, GitPullRequest $pullRequest): JsonResponse
    {
        Gate::authorize('review', $project);

        abort_unless($pullRequest->project_id === $project->id, 404);

        $pullRequest = $this->git->mergePullRequest($project, $pullRequest, $request->user());

        return response()->json(['pull_request' => $this->presentPullRequest($pullRequest)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPullRequest(GitPullRequest $pullRequest): array
    {
        return [
            'id' => $pullRequest->id,
            'number' => $pullRequest->number,
            'title' => $pullRequest->title,
            'description' => $pullRequest->description,
            'source_branch' => $pullRequest->source_branch,
            'target_branch' => $pullRequest->target_branch,
            'status' => $pullRequest->status->value,
            'author_id' => $pullRequest->author_id,
            'merged_at' => $pullRequest->merged_at?->toIso8601String(),
            'url' => data_get($pullRequest->meta, 'url'),
            'created_at' => $pullRequest->created_at?->toIso8601String(),
        ];
    }
}
