<?php

namespace App\Models;

use App\Enums\PullRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GitPullRequest extends Model
{
    protected $fillable = [
        'git_repository_id',
        'project_id',
        'number',
        'title',
        'description',
        'source_branch',
        'target_branch',
        'author_id',
        'status',
        'merged_by',
        'merged_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'status' => PullRequestStatus::class,
            'merged_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitRepository::class, 'git_repository_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
