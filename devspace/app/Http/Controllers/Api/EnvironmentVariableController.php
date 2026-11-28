<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpsertEnvironmentVariableRequest;
use App\Models\EnvironmentVariable;
use App\Models\Project;
use App\Services\EnvironmentVariableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EnvironmentVariableController extends Controller
{
    public function __construct(private EnvironmentVariableService $variables) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['variables' => $this->variables->list($project)]);
    }

    public function upsert(UpsertEnvironmentVariableRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $variable = $this->variables->upsert($project, $request->user(), $request->validated());

        return response()->json(['variable' => [
            'id' => $variable->id,
            'key' => $variable->key,
            'value' => $variable->maskedValue(),
            'is_secret' => $variable->is_secret,
        ]]);
    }

    public function destroy(Request $request, EnvironmentVariable $variable): JsonResponse
    {
        Gate::authorize('update', $variable->project);

        $this->variables->delete($variable->project, $variable, $request->user());

        return response()->json(['message' => 'Variable deleted.']);
    }
}
