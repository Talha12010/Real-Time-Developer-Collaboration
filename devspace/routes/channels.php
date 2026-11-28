<?php

use App\Models\Chat;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, $id) => (string) $user->id === (string) $id);

$userPresence = fn (User $user) => [
    'id' => $user->id,
    'name' => $user->name,
    'username' => $user->username,
    'avatar_url' => $user->avatar_url,
    'color' => ['#2563eb', '#db2777', '#059669', '#d97706', '#7c3aed', '#0891b2', '#dc2626', '#65a30d'][$user->id % 8],
];

Broadcast::channel('user.{userId}', fn (User $user, $userId) => (string) $user->id === (string) $userId);

Broadcast::channel('project.{projectId}', function (User $user, $projectId) use ($userPresence) {
    $project = Project::find($projectId);

    if (! $project || ! $user->canAccessProject($project)) {
        return false;
    }

    return $userPresence($user);
});

Broadcast::channel('chat.{chatId}', function (User $user, $chatId) {
    $chat = Chat::with(['project', 'organization', 'meeting'])->find($chatId);

    if (! $chat) {
        return false;
    }

    if ($chat->participants()->where('user_id', $user->id)->exists()) {
        return true;
    }

    if ($chat->project && $user->canAccessProject($chat->project)) {
        return true;
    }

    if ($chat->organization && $user->belongsToOrganization($chat->organization)) {
        return true;
    }

    if ($chat->meeting && $chat->meeting->canJoin($user)) {
        return true;
    }

    return false;
});

Broadcast::channel('meeting.{meetingId}', function (User $user, $meetingId) {
    $meeting = Meeting::find($meetingId);

    if (! $meeting) {
        return false;
    }

    return $meeting->host_id === $user->id
        || $meeting->isParticipant($user)
        || $meeting->canJoin($user);
});

Broadcast::channel('organization.{organizationId}', function (User $user, $organizationId) {
    $organization = \App\Models\Organization::find($organizationId);

    return $organization !== null && $user->belongsToOrganization($organization);
});

Broadcast::channel('presence-online', fn (User $user) => $userPresence($user));
