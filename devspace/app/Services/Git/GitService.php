<?php

namespace App\Services\Git;

use App\Enums\GitProvider;
use App\Enums\PullRequestStatus;
use App\Models\GitPullRequest;
use App\Models\GitRepository;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GitService
{
    public function __construct(private WorkspaceService $workspaces) {}

    public function repository(Project $project): ?GitRepository
    {
        return $project->gitRepository()->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function connect(Project $project, User $user, array $data): GitRepository
    {
        $provider = GitProvider::tryFrom($data['provider'] ?? 'github') ?? GitProvider::Custom;
        $remoteUrl = (string) $data['remote_url'];

        if (! preg_match('#^(https://|git@)#', $remoteUrl)) {
            throw new RuntimeException('Only HTTPS or SSH git remotes are supported.');
        }

        $repository = GitRepository::updateOrCreate(
            ['project_id' => $project->id],
            [
                'provider' => $provider,
                'remote_url' => $remoteUrl,
                'default_branch' => $data['default_branch'] ?? 'main',
                'access_token' => $data['access_token'] ?? null,
                'webhook_secret' => $data['webhook_secret'] ?? null,
                'connected_by' => $user->id,
                'status' => 'connected',
            ],
        );

        $project->forceFill([
            'repository_url' => $remoteUrl,
            'default_branch' => $repository->default_branch,
        ])->save();

        return $repository;
    }

    public function clone(Project $project): array
    {
        $repository = $this->repository($project);

        if (! $repository && ! $project->repository_url) {
            throw new RuntimeException('No git repository is connected to this project.');
        }

        $repository ??= $this->connect($project, $project->owner, [
            'provider' => 'github',
            'remote_url' => $project->repository_url,
            'default_branch' => $project->default_branch,
        ]);

        $url = $this->authenticatedUrl($repository);
        $branch = $repository->default_branch ?: $project->default_branch ?: 'main';

        $commands = [
            'git remote remove origin 2>/dev/null || true',
            'git remote add origin '.escapeshellarg($url),
            'git fetch origin --prune',
            'git checkout -B '.escapeshellarg($branch).' '.escapeshellarg('origin/'.$branch),
        ];

        foreach ($commands as $command) {
            $result = $this->run($project, $command, 180);

            if ($result['exit_code'] !== 0) {
                $repository->forceFill(['status' => 'error'])->save();

                throw new RuntimeException($this->redact($result['output'], $repository));
            }
        }

        $repository->forceFill([
            'status' => 'connected',
            'last_synced_at' => now(),
        ])->save();

        $this->syncCommits($project, 50);

        return ['branch' => $branch, 'output' => 'Repository cloned.'];
    }

    /**
     * @return array{branch: string, changes: array<int, array{status: string, path: string}>, ahead: int, behind: int, clean: bool}
     */
    public function status(Project $project): array
    {
        $result = $this->run($project, 'git status --porcelain=v1 -b', 60);
        $lines = array_values(array_filter(explode("\n", $result['output'])));
        $branch = 'main';
        $ahead = 0;
        $behind = 0;
        $changes = [];

        foreach ($lines as $line) {
            if (str_starts_with($line, '##')) {
                if (preg_match('/^## ([^.\s]+)/', $line, $matches)) {
                    $branch = $matches[1];
                }
                if (preg_match('/ahead (\d+)/', $line, $matches)) {
                    $ahead = (int) $matches[1];
                }
                if (preg_match('/behind (\d+)/', $line, $matches)) {
                    $behind = (int) $matches[1];
                }

                continue;
            }

            if (strlen($line) > 3) {
                $changes[] = [
                    'status' => trim(substr($line, 0, 2)),
                    'path' => trim(substr($line, 3)),
                ];
            }
        }

        return [
            'branch' => $branch,
            'changes' => $changes,
            'ahead' => $ahead,
            'behind' => $behind,
            'clean' => $changes === [],
        ];
    }

    /**
     * @return array{current: string, branches: array<int, string>}
     */
    public function branches(Project $project): array
    {
        $current = trim($this->run($project, 'git rev-parse --abbrev-ref HEAD', 30)['output']);
        $listing = $this->run($project, 'git branch --format=%(refname:short)', 30);

        $branches = array_values(array_filter(array_map('trim', explode("\n", $listing['output']))));

        return ['current' => $current, 'branches' => $branches];
    }

    public function createBranch(Project $project, string $name, ?string $from = null): array
    {
        $this->validateBranch($name);

        $base = $from ? ' '.escapeshellarg($this->validateBranch($from)) : '';

        return $this->run($project, 'git checkout -b '.escapeshellarg($name).$base, 60);
    }

    public function checkout(Project $project, string $branch): array
    {
        $this->validateBranch($branch);

        return $this->run($project, 'git checkout '.escapeshellarg($branch), 60);
    }

    public function commit(Project $project, string $message, User $user): array
    {
        $command = implode(' && ', [
            'git add -A',
            'git -c user.name='.escapeshellarg($user->name)
                .' -c user.email='.escapeshellarg($user->email)
                .' commit -m '.escapeshellarg($message),
        ]);

        $result = $this->run($project, $command, 120);

        if ($result['exit_code'] === 0) {
            $this->syncCommits($project, 10);
        }

        return $result;
    }

    public function push(Project $project, ?string $branch = null): array
    {
        $repository = $this->repository($project);
        $branch ??= $this->branches($project)['current'];
        $this->validateBranch($branch);

        $url = $repository ? $this->authenticatedUrl($repository) : null;
        $target = $url ? escapeshellarg($url) : 'origin';

        $result = $this->run($project, 'git push -u '.$target.' '.escapeshellarg($branch), 180);

        if ($repository) {
            $repository->forceFill(['last_synced_at' => now()])->save();
            $result['output'] = $this->redact($result['output'], $repository);
        }

        return $result;
    }

    public function pull(Project $project, ?string $branch = null): array
    {
        $repository = $this->repository($project);
        $branch ??= $this->branches($project)['current'];
        $this->validateBranch($branch);

        $url = $repository ? $this->authenticatedUrl($repository) : 'origin';
        $result = $this->run(
            $project,
            'git pull --no-rebase '.escapeshellarg($url).' '.escapeshellarg($branch),
            180,
        );

        if ($repository) {
            $result['output'] = $this->redact($result['output'], $repository);
            $this->syncCommits($project, 50);
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function log(Project $project, int $limit = 30): array
    {
        $format = '%H%x1f%an%x1f%ae%x1f%s%x1f%aI';
        $result = $this->run($project, 'git log --pretty=format:'.escapeshellarg($format).' -n '.(int) $limit, 60);

        return collect(explode("\n", trim($result['output'])))
            ->filter()
            ->map(function (string $line) {
                $parts = explode("\x1f", $line);

                if (count($parts) < 5) {
                    return null;
                }

                return [
                    'sha' => $parts[0],
                    'short_sha' => substr($parts[0], 0, 7),
                    'author_name' => $parts[1],
                    'author_email' => $parts[2],
                    'message' => $parts[3],
                    'committed_at' => $parts[4],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function diff(Project $project, ?string $path = null): array
    {
        $suffix = $path ? ' -- '.escapeshellarg($path) : '';

        $unstaged = $this->run($project, 'git diff'.$suffix, 60);
        $staged = $this->run($project, 'git diff --cached'.$suffix, 60);

        return [
            'unstaged' => $unstaged['output'],
            'staged' => $staged['output'],
        ];
    }

    public function syncCommits(Project $project, int $limit = 50): int
    {
        $repository = $this->repository($project);

        if (! $repository) {
            return 0;
        }

        $branch = $this->branches($project)['current'];
        $commits = $this->log($project, $limit);
        $count = 0;

        foreach ($commits as $commit) {
            $record = $repository->commits()->firstOrNew(['sha' => $commit['sha']]);
            $record->fill([
                'branch' => $branch,
                'author_name' => $commit['author_name'],
                'author_email' => $commit['author_email'],
                'message' => $commit['message'],
                'committed_at' => $commit['committed_at'],
            ])->save();

            $count++;
        }

        return $count;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pullRequests(Project $project): array
    {
        $repository = $this->repository($project);

        if (! $repository) {
            return [];
        }

        $coordinates = $repository->githubCoordinates();
        $client = new GitHubApiClient($repository->access_token);

        if ($repository->provider === GitProvider::GitHub && $coordinates && $client->isConfigured()) {
            try {
                $prs = $client->listPullRequests($coordinates[0], $coordinates[1]);

                foreach ($prs as $pr) {
                    GitPullRequest::updateOrCreate(
                        [
                            'git_repository_id' => $repository->id,
                            'number' => $pr['number'],
                        ],
                        [
                            'project_id' => $project->id,
                            'title' => $pr['title'],
                            'description' => $pr['body'] ?? null,
                            'source_branch' => $pr['head']['ref'] ?? '',
                            'target_branch' => $pr['base']['ref'] ?? '',
                            'author_id' => null,
                            'status' => ($pr['merged_at'] ?? null) ? PullRequestStatus::Merged : (($pr['state'] ?? '') === 'closed' ? PullRequestStatus::Closed : PullRequestStatus::Open),
                            'merged_at' => $pr['merged_at'] ?? null,
                            'meta' => ['url' => $pr['html_url'] ?? null],
                        ],
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('GitHub PR sync failed', ['project_id' => $project->id, 'error' => $e->getMessage()]);
            }
        }

        return $repository->pullRequests()
            ->with('author:id,name,avatar_path')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (GitPullRequest $pr) => [
                'id' => $pr->id,
                'number' => $pr->number,
                'title' => $pr->title,
                'description' => $pr->description,
                'source_branch' => $pr->source_branch,
                'target_branch' => $pr->target_branch,
                'status' => $pr->status->value,
                'author' => $pr->author?->only(['id', 'name', 'avatar_path']),
                'url' => data_get($pr->meta, 'url'),
                'merged_at' => $pr->merged_at?->toIso8601String(),
                'created_at' => $pr->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPullRequest(Project $project, User $user, array $data): GitPullRequest
    {
        $repository = $this->repository($project);

        if (! $repository) {
            throw new RuntimeException('Connect a git repository first.');
        }

        $coordinates = $repository->githubCoordinates();
        $client = new GitHubApiClient($repository->access_token);

        if ($repository->provider === GitProvider::GitHub && $coordinates && $client->isConfigured()) {
            $pr = $client->createPullRequest($coordinates[0], $coordinates[1], $data);

            return GitPullRequest::create([
                'git_repository_id' => $repository->id,
                'project_id' => $project->id,
                'number' => $pr['number'],
                'title' => $pr['title'],
                'description' => $pr['body'] ?? null,
                'source_branch' => $pr['head']['ref'] ?? $data['source_branch'],
                'target_branch' => $pr['base']['ref'] ?? $data['target_branch'],
                'author_id' => $user->id,
                'status' => PullRequestStatus::Open,
                'meta' => ['url' => $pr['html_url'] ?? null],
            ]);
        }

        $number = (int) ($repository->pullRequests()->max('number') ?? 0) + 1;

        return GitPullRequest::create([
            'git_repository_id' => $repository->id,
            'project_id' => $project->id,
            'number' => $number,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'source_branch' => $data['source_branch'],
            'target_branch' => $data['target_branch'],
            'author_id' => $user->id,
            'status' => PullRequestStatus::Open,
        ]);
    }

    public function mergePullRequest(Project $project, GitPullRequest $pullRequest, User $user): GitPullRequest
    {
        $repository = $this->repository($project);

        if (! $repository) {
            throw new RuntimeException('Connect a git repository first.');
        }

        $coordinates = $repository->githubCoordinates();
        $client = new GitHubApiClient($repository->access_token);

        if ($repository->provider === GitProvider::GitHub && $coordinates && $client->isConfigured()) {
            $client->mergePullRequest($coordinates[0], $coordinates[1], $pullRequest->number);
        } else {
            $this->checkout($project, $pullRequest->target_branch);
            $result = $this->run(
                $project,
                'git merge --no-ff '.escapeshellarg($pullRequest->source_branch).' -m '.escapeshellarg('Merge PR #'.$pullRequest->number.': '.$pullRequest->title),
                120,
            );

            if ($result['exit_code'] !== 0) {
                throw new RuntimeException($result['output']);
            }
        }

        $pullRequest->forceFill([
            'status' => PullRequestStatus::Merged,
            'merged_by' => $user->id,
            'merged_at' => now(),
        ])->save();

        $this->syncCommits($project, 20);

        return $pullRequest;
    }

    public function authenticatedUrl(GitRepository $repository): string
    {
        if (! $repository->access_token) {
            return $repository->remote_url;
        }

        $url = $repository->remote_url;

        if (! str_starts_with($url, 'https://')) {
            return $url;
        }

        $token = $repository->access_token;
        $user = match ($repository->provider) {
            GitProvider::GitHub => 'x-access-token',
            GitProvider::GitLab => 'oauth2',
            default => 'git',
        };

        return preg_replace('#^https://#', 'https://'.$user.':'.rawurlencode($token).'@', $url) ?? $url;
    }

    private function redact(string $output, GitRepository $repository): string
    {
        if ($repository->access_token) {
            $output = str_replace(rawurlencode($repository->access_token), '***', $output);
            $output = str_replace($repository->access_token, '***', $output);
        }

        return $output;
    }

    /**
     * @return array{output: string, exit_code: int}
     */
    private function run(Project $project, string $command, int $timeoutSeconds = 120): array
    {
        return $this->workspaces->exec($project, $command, $timeoutSeconds, auth()->user());
    }

    private function validateBranch(string $branch): string
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-\/]{0,99}$/', $branch) || str_contains($branch, '..')) {
            throw new RuntimeException('Invalid branch name.');
        }

        return $branch;
    }
}
