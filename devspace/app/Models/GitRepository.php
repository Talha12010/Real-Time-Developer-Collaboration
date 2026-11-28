<?php

namespace App\Models;

use App\Enums\GitProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GitRepository extends Model
{
    protected $fillable = [
        'project_id',
        'provider',
        'remote_url',
        'default_branch',
        'access_token',
        'webhook_secret',
        'connected_by',
        'status',
        'last_synced_at',
    ];

    protected $hidden = [
        'access_token',
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'provider' => GitProvider::class,
            'access_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'last_synced_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function commits(): HasMany
    {
        return $this->hasMany(GitCommit::class);
    }

    public function pullRequests(): HasMany
    {
        return $this->hasMany(GitPullRequest::class);
    }

    /**
     * Parse "owner/repo" from a GitHub remote URL.
     *
     * @return array{0: string, 1: string}|null
     */
    public function githubCoordinates(): ?array
    {
        $url = $this->remote_url;

        if (preg_match('#github\.com[:/]([^/]+)/([^/.]+)(?:\.git)?$#', $url, $matches)) {
            return [$matches[1], $matches[2]];
        }

        if (preg_match('#^([^/]+)/([^/]+)$#', $url, $matches)) {
            return [$matches[1], $matches[2]];
        }

        return null;
    }
}
