<?php

namespace App\Models;

use App\Enums\DeploymentEnvironment;
use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deployment extends Model
{
    protected $fillable = [
        'project_id',
        'user_id',
        'environment',
        'status',
        'commit_sha',
        'url',
        'build_command',
        'started_at',
        'finished_at',
        'duration_ms',
        'rollback_of',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'environment' => DeploymentEnvironment::class,
            'status' => DeploymentStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeploymentLog::class);
    }

    public function rollbackOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rollback_of');
    }
}
