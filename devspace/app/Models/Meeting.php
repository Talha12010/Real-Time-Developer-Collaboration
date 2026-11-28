<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Meeting extends Model
{
    protected $fillable = [
        'project_id',
        'organization_id',
        'host_id',
        'title',
        'description',
        'room_code',
        'type',
        'status',
        'scheduled_at',
        'started_at',
        'ended_at',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'status' => MeetingStatus::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Meeting $meeting) {
            $meeting->room_code ??= Str::lower(Str::random(12));
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function chat(): HasOne
    {
        return $this->hasOne(Chat::class);
    }

    public function isParticipant(User $user): bool
    {
        return $this->participants()->where('user_id', $user->id)->exists();
    }

    public function canJoin(User $user): bool
    {
        if ($this->isParticipant($user) || $this->host_id === $user->id) {
            return true;
        }

        if ($this->project && $user->canAccessProject($this->project)) {
            return true;
        }

        return $this->organization !== null && $user->belongsToOrganization($this->organization);
    }

    public function canManage(User $user): bool
    {
        return $this->host_id === $user->id || $user->isAdmin();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function iceServers(): array
    {
        $servers = [];

        $stun = config('devspace.webrtc.stun_url');

        if ($stun) {
            $servers[] = ['urls' => $stun];
        }

        if (config('devspace.webrtc.turn_url')) {
            $servers[] = [
                'urls' => config('devspace.webrtc.turn_url'),
                'username' => config('devspace.webrtc.turn_username'),
                'credential' => config('devspace.webrtc.turn_credential'),
            ];
        }

        return $servers;
    }
}
