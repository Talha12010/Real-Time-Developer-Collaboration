<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\ProjectFile;
use App\Models\User;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollaborationController extends Controller
{
    public function __construct(private WorkspaceService $workspaces) {}

    public function show(ProjectFile $file): JsonResponse
    {
        return response()->json([
            'file' => [
                'id' => $file->id,
                'project_id' => $file->project_id,
                'path' => $file->path,
                'language' => $file->language,
                'content' => $file->is_directory ? '' : (string) $file->content,
                'checksum' => $file->checksum,
                'updated_at' => $file->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request, ProjectFile $file): JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:2000000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($file->is_directory) {
            return response()->json(['message' => 'Cannot save directory content.'], 422);
        }

        $user = isset($data['user_id']) ? User::find($data['user_id']) : null;

        $this->workspaces->saveFile($file, $data['content'], $user);

        return response()->json([
            'saved' => true,
            'checksum' => $file->fresh()->checksum,
            'updated_at' => $file->fresh()->updated_at?->toIso8601String(),
        ]);
    }
}
