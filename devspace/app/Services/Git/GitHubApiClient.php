<?php

namespace App\Services\Git;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GitHubApiClient
{
    public function __construct(private ?string $token = null) {}

    public function isConfigured(): bool
    {
        return filled($this->token);
    }

    public function createPullRequest(string $owner, string $repo, array $data): array
    {
        return $this->request('post', "/repos/{$owner}/{$repo}/pulls", [
            'title' => $data['title'],
            'head' => $data['source_branch'],
            'base' => $data['target_branch'],
            'body' => $data['description'] ?? '',
        ]);
    }

    public function mergePullRequest(string $owner, string $repo, int $number, ?string $sha = null): array
    {
        return $this->request('put', "/repos/{$owner}/{$repo}/pulls/{$number}/merge", array_filter([
            'sha' => $sha,
            'merge_method' => 'merge',
        ]));
    }

    public function listPullRequests(string $owner, string $repo, string $state = 'open'): array
    {
        return $this->request('get', "/repos/{$owner}/{$repo}/pulls", ['state' => $state, 'per_page' => 50]);
    }

    private function request(string $method, string $path, array $payload = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('A GitHub access token is required for pull request operations.');
        }

        $client = Http::withToken($this->token)
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'DevSpace',
            ])
            ->timeout(20);

        $response = match ($method) {
            'get' => $client->get('https://api.github.com'.$path, $payload),
            'post' => $client->post('https://api.github.com'.$path, $payload),
            'put' => $client->put('https://api.github.com'.$path, $payload),
            default => throw new RuntimeException('Unsupported method.'),
        };

        if ($response->failed()) {
            throw new RuntimeException('GitHub API error: '.($response->json('message') ?? $response->body()));
        }

        return $response->json() ?? [];
    }
}
