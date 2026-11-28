<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\User;
use App\Notifications\DevSpaceNotification;
use Illuminate\Support\Collection;

class NotificationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(
        User $user,
        string $kind,
        string $title,
        string $body,
        ?string $url = null,
        array $data = [],
    ): void {
        if ($user->id === auth()->id() && $kind !== 'chat.message') {
            return;
        }

        $sendEmail = (bool) data_get($user->settings, 'notifications.email', false);

        $user->notify(new DevSpaceNotification($kind, $title, $body, $url, $data, $sendEmail));

        $notification = $user->notifications()->latest()->first();

        if ($notification) {
            broadcast(new NotificationCreated($user, [
                'id' => $notification->id,
                'kind' => $kind,
                'title' => $title,
                'body' => $body,
                'url' => $url,
                'data' => $data,
                'created_at' => $notification->created_at->toIso8601String(),
            ]));
        }
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string, mixed>  $data
     */
    public function notifyMany(
        Collection $users,
        string $kind,
        string $title,
        string $body,
        ?string $url = null,
        array $data = [],
    ): void {
        $users->each(fn (User $user) => $this->notify($user, $kind, $title, $body, $url, $data));
    }
}
