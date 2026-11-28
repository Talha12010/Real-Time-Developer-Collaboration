<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChatType;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Models\Chat;
use App\Models\Organization;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    public function __construct(private ChatService $chats) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $chats = $this->chats->listFor($user);

        return response()->json([
            'chats' => $chats,
            'unread' => $chats->sum('unread_count'),
        ]);
    }

    public function direct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
        ]);

        $chat = $this->chats->directChat($request->user(), User::findOrFail($data['user_id']));
        $chat->load(['users', 'latestMessage.user']);

        return response()->json([
            'chat' => $this->chats->presentChat($chat, $request->user()),
        ], $chat->wasRecentlyCreated ? 201 : 200);
    }

    public function createChannel(Request $request, Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $chat = DB::transaction(function () use ($request, $organization, $data) {
            $chat = Chat::create([
                'type' => ChatType::Organization,
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'created_by' => $request->user()->id,
            ]);

            $organization->members()->get()->each(
                fn (User $member) => $chat->participants()->firstOrCreate(
                    ['user_id' => $member->id],
                    ['joined_at' => now()],
                ),
            );

            return $chat;
        });

        $chat->load(['users', 'latestMessage.user']);

        return response()->json([
            'chat' => $this->chats->presentChat($chat, $request->user()),
        ], 201);
    }

    public function messages(Request $request, Chat $chat): JsonResponse
    {
        Gate::authorize('view', $chat);

        $data = $request->validate([
            'before_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'messages' => $this->chats->messages(
                $chat,
                $request->user(),
                isset($data['before_id']) ? (int) $data['before_id'] : null,
                (int) ($data['limit'] ?? 50),
            ),
        ]);
    }

    public function send(SendMessageRequest $request, Chat $chat): JsonResponse
    {
        Gate::authorize('send', $chat);

        $message = $this->chats->send(
            $chat,
            $request->user(),
            $request->validated('body'),
            $request->validated('parent_id'),
            $request->file('attachments', []),
        );

        return response()->json([
            'message' => $this->chats->presentMessage($message, $request->user()),
        ], 201);
    }

    public function read(Request $request, Chat $chat): JsonResponse
    {
        Gate::authorize('view', $chat);

        $this->chats->markRead($chat, $request->user());

        return response()->json(['message' => 'Marked as read.']);
    }

    public function typing(Request $request, Chat $chat): JsonResponse
    {
        Gate::authorize('send', $chat);

        $this->chats->typing($chat, $request->user(), (bool) $request->boolean('typing', true));

        return response()->json(['ok' => true]);
    }

    public function search(Request $request, Chat $chat): JsonResponse
    {
        Gate::authorize('view', $chat);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        return response()->json([
            'messages' => $this->chats->search($chat, $request->user(), $data['q']),
        ]);
    }
}
