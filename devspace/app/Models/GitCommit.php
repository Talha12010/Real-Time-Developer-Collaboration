<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GitCommit extends Model
{
    protected $fillable = [
        'git_repository_id',
        'sha',
        'branch',
        'author_name',
        'author_email',
        'message',
        'committed_at',
        'files_changed',
        'additions',
        'deletions',
    ];

    protected function casts(): array
    {
        return [
            'committed_at' => 'datetime',
        ];
    }

    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitRepository::class, 'git_repository_id');
    }
}
