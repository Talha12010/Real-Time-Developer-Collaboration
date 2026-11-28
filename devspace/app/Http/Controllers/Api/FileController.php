<?php

namespace App\Http\Controllers\Api;

use App\Events\FileUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveFileRequest;
use App\Http\Requests\StoreFileRequest;
use App\Models\FileVersion;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FileController extends Controller
{
    public function __construct(private WorkspaceService $workspaces) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $files = $project->files()
            ->with('updater:id,name')
            ->orderBy('path')
            ->get()
            ->map(fn (ProjectFile $file) => $this->present($file));

        return response()->json(['files' => $files]);
    }

    public function show(ProjectFile $file): JsonResponse
    {
        Gate::authorize('view', $file);

        return response()->json([
            'file' => [
                ...$this->present($file),
                'content' => $file->is_directory ? null : $file->content,
                'versions_count' => $file->versions()->count(),
            ],
        ]);
    }

    public function store(StoreFileRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('create', new ProjectFile(['project_id' => $project->id]));

        $path = $this->normalize($request->validated('path'));
        $isDirectory = (bool) $request->validated('is_directory', false);

        if ($project->files()->where('path', $path)->exists()) {
            throw ValidationException::withMessages(['path' => 'A file or directory already exists at this path.']);
        }

        $file = $project->files()->create([
            'path' => $path,
            'name' => basename($path),
            'extension' => $isDirectory ? null : (pathinfo($path, PATHINFO_EXTENSION) ?: null),
            'language' => $isDirectory ? 'plaintext' : ProjectFile::languageForPath($path),
            'content' => $isDirectory ? null : (string) ($request->validated('content') ?? ''),
            'is_directory' => $isDirectory,
            'size' => $isDirectory ? 0 : strlen((string) ($request->validated('content') ?? '')),
            'checksum' => hash('sha256', (string) ($request->validated('content') ?? '')),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        if (! $isDirectory) {
            $this->workspaces->saveFile($file, (string) ($request->validated('content') ?? ''), $request->user());
        }

        return response()->json(['file' => $this->present($file->fresh())], 201);
    }

    public function update(SaveFileRequest $request, ProjectFile $file): JsonResponse
    {
        Gate::authorize('update', $file);

        if ($file->is_directory) {
            throw ValidationException::withMessages(['content' => 'Directories cannot be saved as files.']);
        }

        $file = $this->workspaces->saveFile($file, $request->validated('content'), $request->user());

        return response()->json(['file' => $this->present($file->fresh())]);
    }

    public function rename(Request $request, ProjectFile $file): JsonResponse
    {
        Gate::authorize('update', $file);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:512'],
        ]);

        $newPath = $this->normalize($data['path']);
        $project = $file->project;

        if ($project->files()->where('path', $newPath)->whereKeyNot($file->id)->exists()) {
            throw ValidationException::withMessages(['path' => 'A file or directory already exists at this path.']);
        }

        $oldPath = $file->path;

        \Illuminate\Support\Facades\DB::transaction(function () use ($file, $project, $oldPath, $newPath) {
            $file->forceFill([
                'path' => $newPath,
                'name' => basename($newPath),
                'extension' => $file->is_directory ? null : (pathinfo($newPath, PATHINFO_EXTENSION) ?: null),
                'language' => $file->is_directory ? 'plaintext' : ProjectFile::languageForPath($newPath),
            ])->save();

            if ($file->is_directory) {
                $project->files()
                    ->where('path', 'like', $oldPath.'/%')
                    ->get()
                    ->each(function (ProjectFile $child) use ($oldPath, $newPath) {
                        $child->forceFill([
                            'path' => $newPath.substr($child->path, strlen($oldPath)),
                            'language' => ProjectFile::languageForPath($child->path),
                        ])->save();
                    });
            }
        });

        $this->workspaces->movePath($project, $oldPath, $newPath);

        broadcast(new FileUpdated($project, 'renamed', [
            'id' => $file->id,
            'path' => $newPath,
            'previous_path' => $oldPath,
        ]))->toOthers();

        return response()->json(['file' => $this->present($file->fresh())]);
    }

    public function destroy(ProjectFile $file): JsonResponse
    {
        Gate::authorize('delete', $file);

        $project = $file->project;

        $this->workspaces->deletePath($project, $file->path);

        $file->delete();

        broadcast(new FileUpdated($project, 'deleted', ['id' => $file->id, 'path' => $file->path]))->toOthers();

        return response()->json(['message' => 'File deleted.']);
    }

    public function versions(ProjectFile $file): JsonResponse
    {
        Gate::authorize('view', $file);

        return response()->json([
            'versions' => $file->versions()
                ->with('creator:id,name')
                ->latest('id')
                ->limit(50)
                ->get()
                ->map(fn (FileVersion $version) => [
                    'id' => $version->id,
                    'size' => strlen((string) $version->content),
                    'checksum' => $version->checksum,
                    'author' => $version->creator?->name,
                    'created_at' => $version->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function version(ProjectFile $file, FileVersion $version): JsonResponse
    {
        Gate::authorize('view', $file);

        abort_unless($version->file_id === $file->id, 404);

        return response()->json([
            'version' => [
                'id' => $version->id,
                'content' => $version->content,
                'created_at' => $version->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ProjectFile $file): array
    {
        return [
            'id' => $file->id,
            'project_id' => $file->project_id,
            'path' => $file->path,
            'name' => $file->name,
            'extension' => $file->extension,
            'language' => $file->language,
            'is_directory' => $file->is_directory,
            'size' => $file->size,
            'checksum' => $file->checksum,
            'updated_by' => $file->updater?->name,
            'updated_at' => $file->updated_at?->toIso8601String(),
        ];
    }

    private function normalize(string $path): string
    {
        $path = WorkspaceService::normalizePath($path);

        if ($path === '' || ! WorkspaceService::isSafePath($path)) {
            throw ValidationException::withMessages(['path' => 'The path is not allowed.']);
        }

        return $path;
    }
}
