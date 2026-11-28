<?php

namespace App\Policies;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;

class ChatPolicy
{
    public function view(User $user, Chat $chat): bool
    {
        if ($chat->hasParticipant($user)) {
            return true;
        }

        if ($chat->project_id && $user->canAccessProject($chat->project)) {
            return true;
        }

        if ($chat->organization_id && $user->belongsToOrganization($chat->organization)) {
            return true;
        }

        return $chat->meeting_id !== null && $chat->meeting?->canJoin($user);
    }

    public function send(User $user, Chat $chat): bool
    {
        return $this->view($user, $chat);
    }

    public function manageMessage(User $user, ChatMessage $message): bool
    {
        if ($message->user_id === $user->id || $user->isAdmin()) {
            return true;
        }

        if ($message->chat?->project_id && $user->can('update', $message->chat->project)) {
            return true;
        }

        return false;
    }
}
