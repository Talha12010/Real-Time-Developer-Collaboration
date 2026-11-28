<?php

namespace App\Models;

use App\Enums\ChatType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Chat extends Model
{
    protected $fillable = [
        'type',
        'project_id',
        'organization_id',
        'meeting_id',
        'name',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => ChatType::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_participants')
            ->withPivot(['last_read_at', 'joined_at'])
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->where('user_id', $user->id)->exists();
    }

    public function displayNameFor(User $user): string
    {
        if ($this->name) {
            return $this->name;
        }

        if ($this->type === ChatType::Direct) {
            $other = $this->users->firstWhere('id', '!=', $user->id);

            return $other?->name ?? 'Direct message';
        }

        return match ($this->type) {
            ChatType::Project => $this->project?->name ?? 'Project chat',
            ChatType::Organization => $this->organization?->name ?? 'Organization chat',
            ChatType::Meeting => $this->meeting?->title ?? 'Meeting chat',
            default => 'Conversation',
        };
    }
}
