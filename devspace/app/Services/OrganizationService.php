<?php

namespace App\Services;

use App\Enums\ChatType;
use App\Enums\OrganizationRole;
use App\Models\Chat;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class OrganizationService
{
    public function __construct(
        private ActivityLogger $activity,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Organization
    {
        return DB::transaction(function () use ($user, $data) {
            $organization = Organization::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'owner_id' => $user->id,
            ]);

            $organization->members()->attach($user->id, [
                'role' => OrganizationRole::Owner->value,
                'joined_at' => now(),
            ]);

            $channel = Chat::create([
                'type' => ChatType::Organization,
                'organization_id' => $organization->id,
                'name' => 'general',
                'created_by' => $user->id,
            ]);

            $channel->participants()->create([
                'user_id' => $user->id,
                'joined_at' => now(),
                'last_read_at' => now(),
            ]);

            $user->forceFill(['current_organization_id' => $organization->id])->save();

            $this->activity->log('organization.created', $organization, $user, null, $organization);
            $this->audit->log('organization.created', $organization, $user, $organization->id);

            return $organization;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Organization $organization, array $data): Organization
    {
        $organization->update([
            'name' => $data['name'] ?? $organization->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $organization->description,
        ]);

        $this->activity->log('organization.updated', $organization, $user, null, $organization);

        return $organization;
    }

    public function invite(User $user, Organization $organization, string $email, OrganizationRole $role): OrganizationInvitation
    {
        $email = strtolower(trim($email));

        $existing = User::whereRaw('lower(email) = ?', [$email])->first();

        if ($existing && $organization->hasMember($existing)) {
            throw ValidationException::withMessages(['email' => 'This user is already a member of the organization.']);
        }

        $invitation = DB::transaction(function () use ($user, $organization, $email, $role) {
            OrganizationInvitation::where('organization_id', $organization->id)
                ->whereRaw('lower(email) = ?', [$email])
                ->whereNull('accepted_at')
                ->delete();

            $invitation = OrganizationInvitation::create([
                'organization_id' => $organization->id,
                'email' => $email,
                'role' => $role,
                'invited_by' => $user->id,
            ]);

            $this->audit->log('organization.invitation_sent', $invitation, $user, $organization->id, null, [
                'email' => $email,
                'role' => $role->value,
            ]);

            return $invitation;
        });

        $url = route('invitations.accept', ['token' => $invitation->token]);

        if ($existing) {
            $this->notifications->notify(
                $existing,
                'organization.invitation',
                'Organization invitation',
                "{$user->name} invited you to join {$organization->name}.",
                $url,
                ['organization_id' => $organization->id],
            );
        }

        Mail::raw(
            "{$user->name} invited you to join {$organization->name} on DevSpace.\n\nAccept the invitation: {$url}\n\nThis link expires in 7 days.",
            fn ($message) => $message->to($email)->subject("Join {$organization->name} on DevSpace"),
        );

        return $invitation;
    }

    public function acceptInvitation(string $token, User $user): Organization
    {
        $invitation = OrganizationInvitation::with('organization')
            ->where('token', $token)
            ->first();

        if (! $invitation || ! $invitation->isPending()) {
            throw ValidationException::withMessages(['token' => 'This invitation is invalid or has expired.']);
        }

        if (strtolower($invitation->email) !== strtolower($user->email)) {
            throw ValidationException::withMessages(['token' => 'This invitation was issued for a different email address.']);
        }

        return DB::transaction(function () use ($invitation, $user) {
            $invitation->accept($user);

            $organization = $invitation->organization;

            $organization->chats()
                ->where('type', ChatType::Organization->value)
                ->get()
                ->each(fn (Chat $chat) => $chat->participants()->firstOrCreate(
                    ['user_id' => $user->id],
                    ['joined_at' => now()],
                ));

            $user->forceFill([
                'current_organization_id' => $user->current_organization_id ?? $organization->id,
            ])->save();

            $this->activity->log('organization.member_joined', $organization, $user, null, $organization);

            if ($invitation->inviter) {
                $this->notifications->notify(
                    $invitation->inviter,
                    'organization.invitation_accepted',
                    'Invitation accepted',
                    "{$user->name} joined {$organization->name}.",
                    route('organizations.show', $organization),
                );
            }

            return $organization;
        });
    }

    public function updateMemberRole(User $actor, Organization $organization, User $member, OrganizationRole $role): void
    {
        $current = $organization->roleOf($member);

        if ($current === null) {
            throw ValidationException::withMessages(['member' => 'User is not a member of this organization.']);
        }

        if ($actor->organizationRole($organization) !== OrganizationRole::Owner && $role === OrganizationRole::Owner) {
            throw ValidationException::withMessages(['role' => 'Only the organization owner can assign the owner role.']);
        }

        if ($current === OrganizationRole::Owner && $role !== OrganizationRole::Owner
            && $organization->memberships()->where('role', OrganizationRole::Owner->value)->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'The organization must have at least one owner.']);
        }

        $organization->members()->updateExistingPivot($member->id, ['role' => $role->value]);

        $this->audit->log('organization.member_role_changed', $organization, $actor, $organization->id, null, [
            'member_id' => $member->id,
            'role' => $role->value,
        ]);

        $this->notifications->notify(
            $member,
            'organization.role_changed',
            'Role updated',
            "Your role in {$organization->name} is now {$role->label()}.",
            route('organizations.show', $organization),
        );
    }

    public function removeMember(User $actor, Organization $organization, User $member): void
    {
        $role = $organization->roleOf($member);

        if ($role === null) {
            throw ValidationException::withMessages(['member' => 'User is not a member of this organization.']);
        }

        if ($role === OrganizationRole::Owner
            && $organization->memberships()->where('role', OrganizationRole::Owner->value)->count() <= 1) {
            throw ValidationException::withMessages(['member' => 'The organization must have at least one owner.']);
        }

        DB::transaction(function () use ($organization, $member, $actor) {
            $organization->members()->detach($member->id);

            $projectIds = $organization->projects()->pluck('id');

            if ($projectIds->isNotEmpty()) {
                DB::table('project_members')
                    ->whereIn('project_id', $projectIds)
                    ->where('user_id', $member->id)
                    ->delete();
            }

            if ($member->current_organization_id === $organization->id) {
                $member->forceFill([
                    'current_organization_id' => $member->organizations()->first()?->id,
                ])->save();
            }

            $this->audit->log('organization.member_removed', $organization, $actor, $organization->id, null, [
                'member_id' => $member->id,
            ]);
        });
    }
}
