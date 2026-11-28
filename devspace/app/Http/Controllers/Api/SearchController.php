<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $query = $data['q'];
        $projectIds = $user->accessibleProjectIds();

        $projects = Project::query()
            ->whereIn('id', $projectIds)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', '%'.$query.'%')
                    ->orWhere('description', 'like', '%'.$query.'%');
            })
            ->limit(8)
            ->get(['id', 'name', 'slug', 'language'])
            ->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'language' => $project->language,
            ]);

        $tasks = Task::query()
            ->whereIn('project_id', $projectIds)
            ->where('title', 'like', '%'.$query.'%')
            ->with('project:id,name')
            ->limit(10)
            ->get(['id', 'project_id', 'title', 'status'])
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'project' => $task->project?->only(['id', 'name']),
            ]);

        $files = ProjectFile::query()
            ->whereIn('project_id', $projectIds)
            ->where('path', 'like', '%'.$query.'%')
            ->limit(10)
            ->get(['id', 'project_id', 'path'])
            ->map(fn (ProjectFile $file) => [
                'id' => $file->id,
                'path' => $file->path,
                'project_id' => $file->project_id,
            ]);

        $people = User::query()
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', '%'.$query.'%')
                    ->orWhere('username', 'like', '%'.$query.'%');
            })
            ->limit(8)
            ->get(['id', 'name', 'username', 'avatar_path'])
            ->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->name,
                'username' => $person->username,
                'avatar_url' => $person->avatar_url,
            ]);

        return response()->json([
            'projects' => $projects,
            'tasks' => $tasks,
            'files' => $files,
            'people' => $people,
        ]);
    }
}
