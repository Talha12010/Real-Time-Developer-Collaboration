<?php

namespace App\Http\Controllers\Api;

use App\Events\TaskChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCommentRequest;
use App\Models\Task;
use App\Models\TaskComment;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskCommentController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function store(StoreCommentRequest $request, Task $task): JsonResponse
    {
        Gate::authorize('comment', $task);

        $comment = $task->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        $this->activity->log('task.commented', $task, $request->user(), $task->project);

        broadcast(new TaskChanged($task->project, 'commented', ['id' => $task->id]))->toOthers();

        $comment->load('user:id,name,avatar_path');

        return response()->json(['comment' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'created_at' => $comment->created_at?->toIso8601String(),
            'user' => $comment->user?->only(['id', 'name']),
            'user_avatar_url' => $comment->user?->avatar_url,
        ]], 201);
    }

    public function update(Request $request, TaskComment $comment): JsonResponse
    {
        abort_unless($comment->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment->update(['body' => $data['body']]);

        return response()->json(['comment' => $comment->fresh('user:id,name,avatar_path')]);
    }

    public function destroy(Request $request, TaskComment $comment): JsonResponse
    {
        $task = $comment->task;

        abort_unless(
            $comment->user_id === $request->user()->id || Gate::allows('update', $task),
            403,
        );

        $comment->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }
}
