<?php

namespace App\Models;

use App\Enums\WorkspaceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    protected $fillable = [
        'project_id',
        'name',
        'driver',
        'image',
        'runtime',
        'status',
        'container_id',
        'root_path',
        'resources',
        'port',
        'preview_url',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkspaceStatus::class,
            'resources' => 'array',
            'last_activity_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(WorkspaceSession::class);
    }

    public function resourceSamples(): HasMany
    {
        return $this->hasMany(WorkspaceResource::class);
    }

    public function terminalSessions(): HasMany
    {
        return $this->hasMany(TerminalSession::class);
    }

    public function isRunning(): bool
    {
        return $this->status === WorkspaceStatus::Running;
    }

    public function previewPath(): ?string
    {
        if (! $this->port) {
            return null;
        }

        return route('preview.proxy', ['project' => $this->project_id]);
    }
}
