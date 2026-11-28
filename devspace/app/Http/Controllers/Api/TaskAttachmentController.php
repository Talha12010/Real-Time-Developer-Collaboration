<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class TaskAttachmentController extends Controller
{
    public function store(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('comment', $task);

        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');

        $attachment = $task->attachments()->create([
            'user_id' => $request->user()->id,
            'path' => $file->store('task-attachments/'.$task->id, 'public'),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize() ?: 0,
        ]);

        return response()->json(['attachment' => $attachment], 201);
    }

    public function destroy(Request $request, TaskAttachment $attachment): JsonResponse
    {
        Gate::authorize('comment', $attachment->task);

        Storage::disk('public')->delete($attachment->path);
        $attachment->delete();

        return response()->json(['message' => 'Attachment deleted.']);
    }
}
