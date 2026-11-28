<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function __construct(private ChatService $chats) {}

    public function update(Request $request, ChatMessage $message): JsonResponse
    {
        Gate::authorize('manageMessage', $message);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $message = $this->chats->edit($message, $request->user(), $data['body']);

        return response()->json(['message' => $this->chats->presentMessage($message, $request->user())]);
    }

    public function destroy(Request $request, ChatMessage $message): JsonResponse
    {
        Gate::authorize('manageMessage', $message);

        $this->chats->delete($message, $request->user());

        return response()->json(['message' => 'Message deleted.']);
    }

    public function react(Request $request, ChatMessage $message): JsonResponse
    {
        Gate::authorize('view', $message->chat);

        $data = $request->validate([
            'emoji' => ['required', 'string', 'max:16'],
        ]);

        return response()->json([
            'reaction' => $this->chats->toggleReaction($message, $request->user(), $data['emoji']),
        ]);
    }
}
