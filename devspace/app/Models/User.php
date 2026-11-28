<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\ProjectRole;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'avatar_path',
        'headline',
        'timezone',
        'is_admin',
        'settings',
        'current_organization_id',
        'last_seen_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = [
        'avatar_url',
        'initials',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'bool',
            'settings' => 'array',
            'last_seen_at' => 'datetime',
        ];
    }

    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->using(OrganizationMember::class)
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function organizationMemberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function sentInvitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class, 'invited_by');
    }

    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->using(ProjectMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    public function reportedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'reporter_id');
    }

    public function chats(): BelongsToMany
    {
        return $this->belongsToMany(Chat::class, 'chat_participants')
            ->withPivot(['last_read_at', 'joined_at'])
            ->withTimestamps();
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function hostedMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'host_id');
    }

    public function meetingParticipants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function organizationRole(Organization $organization): ?OrganizationRole
    {
        if ($this->isAdmin()) {
            return OrganizationRole::Admin;
        }

        $membership = $this->organizationMemberships()
            ->where('organization_id', $organization->id)
            ->first();

        return $membership?->role;
    }

    public function belongsToOrganization(Organization $organization): bool
    {
        return $this->organizationRole($organization) !== null;
    }

    public function projectRole(Project $project): ?ProjectRole
    {
        if ($this->isAdmin() || $project->owner_id === $this->id) {
            return ProjectRole::Owner;
        }

        $membership = $this->projectMemberships()
            ->where('project_id', $project->id)
            ->first();

        return $membership?->role;
    }

    public function canAccessProject(Project $project): bool
    {
        if ($this->projectRole($project) !== null) {
            return true;
        }

        $organization = $project->organization;

        return $organization !== null
            && in_array($this->organizationRole($organization), [OrganizationRole::Owner, OrganizationRole::Admin], true);
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function accessibleProjectIds()
    {
        $organizationIds = $this->organizationMemberships()
            ->whereIn('role', [OrganizationRole::Owner->value, OrganizationRole::Admin->value])
            ->pluck('organization_id');

        return Project::query()
            ->where(function ($query) use ($organizationIds) {
                $query->where('owner_id', $this->id)
                    ->orWhereHas('memberships', fn ($membership) => $membership->where('user_id', $this->id))
                    ->orWhereIn('organization_id', $organizationIds);
            })
            ->pluck('id');
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(5));
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return Storage::disk('public')->url($this->avatar_path);
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = collect($parts)->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

        return $initials !== '' ? $initials : mb_strtoupper(mb_substr($this->email, 0, 1));
    }
}
