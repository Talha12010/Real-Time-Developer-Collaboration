<?php

namespace App\Services;

use App\Enums\ChatType;
use App\Events\ChatMessageDeleted;
use App\Events\ChatMessageSent;
use App\Events\ChatMessageUpdated;
use App\Events\ChatReactionToggled;
use App\Events\ChatReadReceipt;
use App\Events\ChatTyping;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\MessageAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChatService
{
    public function __construct(
        private NotificationService $notifications,
        private AuditLogger $audit,
    ) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function listFor(User $user): Collection
    {
        return Chat::query()
            ->where(function ($query) use ($user) {
                $query->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                    ->orWhere(function ($q) use ($user) {
                        $q->where('type', ChatType::Project->value)
                            ->whereHas('project', function ($projectQuery) use ($user) {
                                $projectQuery->where('owner_id', $user->id)
                                    ->orWhereHas('memberships', fn ($m) => $m->where('user_id', $user->id));
                            });
                    })
                    ->orWhere(function ($q) use ($user) {
                        $q->where('type', ChatType::Organization->value)
                            ->whereHas('organization.members', fn ($m) => $m->where('user_id', $user->id));
                    });
            })
            ->with([
                'users:id,name,username,avatar_path',
                'latestMessage.user:id,name,avatar_path',
                'project:id,name',
                'organization:id,name',
                'meeting:id,title',
            ])
            ->latest('updated_at')
            ->limit(60)
            ->get()
            ->map(fn (Chat $chat) => $this->presentChat($chat, $user));
    }

    public function directChat(User $user, User $other): Chat
    {
        if ($user->id === $other->id) {
            throw ValidationException::withMessages(['user' => 'You cannot start a conversation with yourself.']);
        }

        $existing = Chat::where('type', ChatType::Direct->value)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $other->id))
            ->withCount('participants')
            ->having('participants_count', '=', 2)
            ->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $other) {
            $chat = Chat::create([
                'type' => ChatType::Direct,
                'created_by' => $user->id,
            ]);

            $chat->participants()->createMany([
                ['user_id' => $user->id, 'joined_at' => now(), 'last_read_at' => now()],
                ['user_id' => $other->id, 'joined_at' => now()],
            ]);

            return $chat;
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function messages(Chat $chat, User $user, ?int $beforeId = null, int $limit = 50): Collection
    {
        $messages = $chat->messages()
            ->with([
                'user:id,name,username,avatar_path',
                'attachments',
                'reactions',
                'parent:id,body,user_id',
                'parent.user:id,name',
            ])
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->latest('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return $messages->map(fn (ChatMessage $message) => $this->presentMessage($message, $user));
    }

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    public function send(Chat $chat, User $user, ?string $body, ?int $parentId = null, array $attachments = []): ChatMessage
    {
        $body = $body !== null ? trim($body) : null;

        if (($body === null || $body === '') && $attachments === []) {
            throw ValidationException::withMessages(['body' => 'A message needs text or an attachment.']);
        }

        $message = DB::transaction(function () use ($chat, $user, $body, $parentId, $attachments) {
            $chat->participants()->firstOrCreate(
                ['user_id' => $user->id],
                ['joined_at' => now()],
            );

            $message = $chat->messages()->create([
                'user_id' => $user->id,
                'parent_id' => $parentId,
                'body' => $body,
            ]);

            foreach ($attachments as $file) {
                $path = $file->store('chat/'.$chat->id, 'public');

                MessageAttachment::create([
                    'chat_message_id' => $message->id,
                    'user_id' => $user->id,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize() ?: 0,
                ]);
            }

            $chat->touch();
            $chat->participants()->where('user_id', $user->id)->update(['last_read_at' => now()]);

            return $message->load(['user:id,name,username,avatar_path', 'attachments', 'reactions', 'parent.user:id,name']);
        });

        $payload = $this->presentMessage($message, $user);
        broadcast(new ChatMessageSent($chat, $payload));

        $this->notifyRecipients($chat, $user, $message);

        return $message;
    }

    public function edit(ChatMessage $message, User $user, string $body): ChatMessage
    {
        $message->forceFill([
            'body' => trim($body),
            'edited_at' => now(),
        ])->save();

        $payload = $this->presentMessage($message->load(['user', 'attachments', 'reactions']), $user);
        broadcast(new ChatMessageUpdated($message->chat, $payload));

        return $message;
    }

    public function delete(ChatMessage $message, User $user): void
    {
        $message->delete();

        $this->audit->log('chat.message_deleted', $message, $user, null, $message->chat?->project_id);

        broadcast(new ChatMessageDeleted($message->chat, $message->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function toggleReaction(ChatMessage $message, User $user, string $emoji): array
    {
        $emoji = mb_substr($emoji, 0, 16);

        $existing = $message->reactions()
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
            $action = 'removed';
        } else {
            $message->reactions()->create(['user_id' => $user->id, 'emoji' => $emoji]);
            $action = 'added';
        }

        $payload = [
            'message_id' => $message->id,
            'emoji' => $emoji,
            'user_id' => $user->id,
            'action' => $action,
            'counts' => $message->reactions()
                ->selectRaw('emoji, count(*) as total')
                ->groupBy('emoji')
                ->pluck('total', 'emoji'),
        ];

        broadcast(new ChatReactionToggled($message->chat, $payload));

        return $payload;
    }

    public function markRead(Chat $chat, User $user): void
    {
        $chat->participants()->where('user_id', $user->id)->update(['last_read_at' => now()]);

        broadcast(new ChatReadReceipt($chat, $user->id));
    }

    public function typing(Chat $chat, User $user, bool $typing = true): void
    {
        broadcast(new ChatTyping($chat, [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
        ], $typing))->toOthers();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function search(Chat $chat, User $user, string $query): Collection
    {
        return $chat->messages()
            ->with(['user:id,name,username,avatar_path', 'attachments', 'reactions'])
            ->where('body', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $query).'%')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (ChatMessage $message) => $this->presentMessage($message, $user));
    }

    /**
     * @return array<string, mixed>
     */
    public function presentChat(Chat $chat, User $user): array
    {
        $participant = $chat->participants()->where('user_id', $user->id)->first();
        $lastRead = $participant?->last_read_at;

        $unread = $chat->messages()
            ->when($lastRead, fn ($q) => $q->where('created_at', '>', $lastRead))
            ->where('user_id', '!=', $user->id)
            ->count();

        return [
            'id' => $chat->id,
            'type' => $chat->type->value,
            'name' => $chat->displayNameFor($user),
            'project_id' => $chat->project_id,
            'organization_id' => $chat->organization_id,
            'meeting_id' => $chat->meeting_id,
            'participants' => $chat->users->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'username' => $member->username,
                'avatar_url' => $member->avatar_url,
                'online' => $member->isOnline(),
            ])->values()->all(),
            'unread_count' => $unread,
            'latest_message' => $chat->latestMessage ? [
                'id' => $chat->latestMessage->id,
                'body' => $chat->latestMessage->body,
                'user_name' => $chat->latestMessage->user?->name,
                'created_at' => $chat->latestMessage->created_at?->toIso8601String(),
            ] : null,
            'updated_at' => $chat->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentMessage(ChatMessage $message, User $viewer): array
    {
        $reactions = $message->reactions
            ->groupBy('emoji')
            ->map(fn (Collection $group, string $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'reacted' => $group->contains(fn ($reaction) => $reaction->user_id === $viewer->id),
                'users' => $group->pluck('user_id')->values()->all(),
            ])
            ->values();

        return [
            'id' => $message->id,
            'chat_id' => $message->chat_id,
            'body' => $message->trashed() ? null : $message->body,
            'parent_id' => $message->parent_id,
            'parent' => $message->parent ? [
                'id' => $message->parent->id,
                'body' => $message->parent->body,
                'user_name' => $message->parent->user?->name,
            ] : null,
            'edited_at' => $message->edited_at?->toIso8601String(),
            'deleted' => $message->trashed(),
            'created_at' => $message->created_at?->toIso8601String(),
            'user' => $message->user ? [
                'id' => $message->user->id,
                'name' => $message->user->name,
                'username' => $message->user->username,
                'avatar_url' => $message->user->avatar_url,
            ] : null,
            'attachments' => $message->attachments->map(fn (MessageAttachment $attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'url' => $attachment->url,
            ])->values()->all(),
            'reactions' => $reactions,
        ];
    }

    private function notifyRecipients(Chat $chat, User $sender, ChatMessage $message): void
    {
        $recipients = $chat->users->where('id', '!=', $sender->id);

        if ($chat->type === ChatType::Direct) {
            $recipients->each(fn (User $recipient) => $this->notifications->notify(
                $recipient,
                'chat.message',
                $sender->name,
                mb_substr($message->body ?: 'Sent an attachment', 0, 140),
                route('messages.index', ['chat' => $chat->id]),
                ['chat_id' => $chat->id, 'message_id' => $message->id],
            ));

            return;
        }

        preg_match_all('/@([A-Za-z0-9_.-]+)/', (string) $message->body, $matches);
        $usernames = array_unique($matches[1] ?? []);

        if ($usernames === []) {
            return;
        }

        $mentioned = User::whereIn('username', $usernames)->get();

        $mentioned->each(function (User $user) use ($chat, $sender, $message) {
            if ($user->id === $sender->id) {
                return;
            }

            $this->notifications->notify(
                $user,
                'chat.mention',
                'You were mentioned',
                "{$sender->name}: ".mb_substr((string) $message->body, 0, 140),
                route('messages.index', ['chat' => $chat->id]),
                ['chat_id' => $chat->id, 'message_id' => $message->id],
            );
        });
    }
}
