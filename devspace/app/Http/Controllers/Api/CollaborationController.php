<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectFile;
use App\Services\Collaboration\CollaborationTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CollaborationController extends Controller
{
    public function __construct(private CollaborationTokenService $tokens) {}

    public function store(Request $request, ProjectFile $file): JsonResponse
    {
        Gate::authorize('update', $file);

        if ($file->is_directory) {
            abort(422, 'Directories cannot be edited.');
        }

        return response()->json($this->tokens->issue(
            $request->user(),
            $file->project,
            $file,
        ));
    }
}
