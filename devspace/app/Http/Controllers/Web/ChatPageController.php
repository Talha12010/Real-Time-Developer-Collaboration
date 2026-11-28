<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatPageController extends Controller
{
    public function __construct(private ChatService $chats) {}

    public function index(Request $request): Response
    {
        return Inertia::render('messages/index', [
            'chats' => $this->chats->listFor($request->user()),
            'selectedChatId' => $request->integer('chat') ?: null,
        ]);
    }
}
