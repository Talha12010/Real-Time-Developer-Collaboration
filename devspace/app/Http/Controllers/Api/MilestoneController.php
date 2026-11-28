<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MilestoneController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json([
            'milestones' => $project->milestones()
                ->withCount('tasks')
                ->orderBy('due_date')
                ->get(),
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['open', 'completed'])],
        ]);

        $milestone = $project->milestones()->create([
            ...$data,
            'status' => $data['status'] ?? 'open',
        ]);

        return response()->json(['milestone' => $milestone], 201);
    }

    public function update(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        Gate::authorize('update', $project);

        abort_unless($milestone->project_id === $project->id, 404);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['open', 'completed'])],
        ]);

        $milestone->update($data);

        return response()->json(['milestone' => $milestone->fresh()]);
    }

    public function destroy(Project $project, Milestone $milestone): JsonResponse
    {
        Gate::authorize('update', $project);

        abort_unless($milestone->project_id === $project->id, 404);

        $milestone->delete();

        return response()->json(['message' => 'Milestone deleted.']);
    }
}
