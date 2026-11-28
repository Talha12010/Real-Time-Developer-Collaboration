<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SprintController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json([
            'sprints' => $project->sprints()
                ->withCount('tasks')
                ->orderByDesc('starts_at')
                ->get(),
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'goal' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'completed'])],
        ]);

        $sprint = $project->sprints()->create([
            ...$data,
            'status' => $data['status'] ?? 'planned',
        ]);

        return response()->json(['sprint' => $sprint], 201);
    }

    public function update(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        Gate::authorize('update', $project);

        abort_unless($sprint->project_id === $project->id, 404);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'goal' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'completed'])],
        ]);

        $sprint->update($data);

        return response()->json(['sprint' => $sprint->fresh()]);
    }

    public function destroy(Project $project, Sprint $sprint): JsonResponse
    {
        Gate::authorize('update', $project);

        abort_unless($sprint->project_id === $project->id, 404);

        $sprint->delete();

        return response()->json(['message' => 'Sprint deleted.']);
    }
}
