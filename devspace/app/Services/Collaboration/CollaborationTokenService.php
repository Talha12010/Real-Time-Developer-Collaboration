<?php

namespace App\Services\Collaboration;

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use App\Support\SignedToken;

class CollaborationTokenService
{
    private const COLORS = [
        '#2563eb', '#db2777', '#059669', '#d97706',
        '#7c3aed', '#0891b2', '#dc2626', '#65a30d',
    ];

    /**
     * @return array<string, mixed>
     */
    public function issue(User $user, Project $project, ProjectFile $file): array
    {
        $ttl = (int) config('devspace.collab.token_ttl', 300);

        $token = SignedToken::issue([
            'scope' => 'collab',
            'file_id' => $file->id,
            'project_id' => $project->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'color' => $this->colorFor($user),
        ], (string) config('devspace.collab.secret'), $ttl);

        return [
            'token' => $token,
            'url' => (string) config('devspace.collab.url'),
            'document' => 'project:'.$project->id.':file:'.$file->id,
            'file_id' => $file->id,
            'path' => $file->path,
            'expires_in' => $ttl,
        ];
    }

    public function colorFor(User $user): string
    {
        return self::COLORS[$user->id % count(self::COLORS)];
    }
}
