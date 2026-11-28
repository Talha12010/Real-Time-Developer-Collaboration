<?php

namespace App\Services\Workspace;

use App\Enums\WorkspaceStatus;
use App\Events\FileUpdated;
use App\Events\WorkspaceStatusChanged;
use App\Models\FileVersion;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceResource;
use App\Services\ActivityLogger;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkspaceService
{
    public function __construct(
        private WorkspaceManager $manager,
        private ActivityLogger $activity,
        private AuditLogger $audit,
    ) {}

    public function ensure(Project $project): Workspace
    {
        $runtimeKey = (string) config('devspace.languages.'.$project->language.'.runtime', 'php-8.4');
        $runtime = (array) config('devspace.runtimes.'.$runtimeKey, config('devspace.runtimes.php-8.4'));

        return $project->workspace()->firstOrCreate([], [
            'name' => $project->name.' workspace',
            'driver' => config('devspace.workspace.driver', 'local'),
            'image' => $runtime['image'] ?? null,
            'runtime' => $runtimeKey,
            'status' => WorkspaceStatus::Provisioning,
            'port' => $this->allocatePort($project->id),
            'resources' => [
                'cpu' => config('devspace.workspace.cpu'),
                'memory_mb' => config('devspace.workspace.memory_mb'),
                'disk_quota_mb' => config('devspace.workspace.quota_mb'),
            ],
        ]);
    }

    public function provision(Project $project, bool $seed = true): Workspace
    {
        $workspace = $this->ensure($project);
        $workspace->forceFill(['status' => WorkspaceStatus::Provisioning])->save();

        broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));

        try {
            $this->manager->provision($workspace);
            $workspace->refresh();

            if ($seed) {
                $this->seedFromDatabase($project, $workspace);
            }

            $workspace->forceFill([
                'status' => WorkspaceStatus::Running,
                'last_activity_at' => now(),
            ])->save();

            $this->recordResources($workspace);
            broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));
        } catch (Throwable $e) {
            $workspace->forceFill([
                'status' => WorkspaceStatus::Error,
                'resources' => ['error' => $e->getMessage()],
            ])->save();

            broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));

            throw $e;
        }

        return $workspace;
    }

    public function seedFromDatabase(Project $project, Workspace $workspace): void
    {
        $files = $project->files()->get();

        if ($files->isEmpty()) {
            $starter = StarterProjectFiles::for($project->language, $project->name);

            foreach ($starter as $path => $content) {
                $file = ProjectFile::updateOrCreate(
                    ['project_id' => $project->id, 'path' => $path],
                    [
                        'name' => basename($path),
                        'extension' => pathinfo($path, PATHINFO_EXTENSION) ?: null,
                        'language' => ProjectFile::languageForPath($path),
                        'content' => $content,
                        'is_directory' => false,
                        'size' => strlen($content),
                        'checksum' => hash('sha256', $content),
                        'created_by' => $project->owner_id,
                        'updated_by' => $project->owner_id,
                    ],
                );

                $this->manager->writeFile($workspace, $path, $content);
                FileVersion::create([
                    'file_id' => $file->id,
                    'content' => $content,
                    'checksum' => hash('sha256', $content),
                    'created_by' => $project->owner_id,
                    'created_at' => now(),
                ]);
            }

            return;
        }

        $this->syncDatabaseToWorkspace($project, $workspace);
    }

    public function syncDatabaseToWorkspace(Project $project, Workspace $workspace): void
    {
        foreach ($project->files()->get() as $file) {
            if ($file->is_directory) {
                $this->manager->makeDirectory($workspace, $file->path);

                continue;
            }

            $this->manager->writeFile($workspace, $file->path, (string) $file->content);
        }
    }

    public function syncWorkspaceToDatabase(Project $project, Workspace $workspace, int $limit = 500): int
    {
        $listing = $this->manager->exec(
            $workspace,
            'git ls-files --cached --others --exclude-standard 2>/dev/null || true',
            30,
        );

        $paths = array_values(array_filter(array_map('trim', explode("\n", $listing['output']))));
        $imported = 0;

        foreach (array_slice($paths, 0, $limit) as $path) {
            if (! $this->isSafePath($path)) {
                continue;
            }

            $content = $this->manager->readFile($workspace, $path);

            if (strlen($content) > 1024 * 1024) {
                continue;
            }

            $file = ProjectFile::withTrashed()->firstOrNew([
                'project_id' => $project->id,
                'path' => $path,
            ]);

            $file->fill([
                'name' => basename($path),
                'extension' => pathinfo($path, PATHINFO_EXTENSION) ?: null,
                'language' => ProjectFile::languageForPath($path),
                'content' => $content,
                'is_directory' => false,
                'size' => strlen($content),
                'checksum' => hash('sha256', $content),
                'created_by' => $file->created_by ?? $project->owner_id,
                'updated_by' => $project->owner_id,
            ]);

            if ($file->trashed()) {
                $file->restore();
            }

            $file->save();
            $imported++;
        }

        return $imported;
    }

    public function saveFile(ProjectFile $file, string $content, ?User $user = null): ProjectFile
    {
        $checksum = hash('sha256', $content);

        DB::transaction(function () use ($file, $content, $checksum, $user) {
            $file->fill([
                'content' => $content,
                'size' => strlen($content),
                'checksum' => $checksum,
                'updated_by' => $user?->id,
            ])->save();

            FileVersion::create([
                'file_id' => $file->id,
                'content' => $content,
                'checksum' => $checksum,
                'created_by' => $user?->id,
                'created_at' => now(),
            ]);

            $stale = $file->versions()->orderByDesc('id')->skip(100)->take(50)->pluck('id');

            if ($stale->isNotEmpty()) {
                FileVersion::whereIn('id', $stale)->delete();
            }
        });

        $project = $file->project;
        $workspace = $this->ensure($project);

        if ($workspace->isRunning()) {
            $this->manager->writeFile($workspace, $file->path, $content);
            $workspace->forceFill(['last_activity_at' => now()])->save();
        }

        broadcast(new FileUpdated($project, 'saved', $this->presentFile($file)))->toOthers();

        return $file;
    }

    public function deletePath(Project $project, string $path): void
    {
        if (! self::isSafePath($path)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'path' => 'The path is not allowed.',
            ]);
        }

        $workspace = $this->ensure($project);

        if ($workspace->isRunning()) {
            $this->manager->deletePath($workspace, $path);
            $workspace->forceFill(['last_activity_at' => now()])->save();
        }
    }

    public function writePath(Project $project, string $path, string $content): void
    {
        $workspace = $this->ensure($project);

        if (! $workspace->isRunning()) {
            $this->manager->provision($workspace);
        }

        $this->manager->writeFile($workspace, $path, $content);
    }

    public function movePath(Project $project, string $from, string $to): void
    {
        $workspace = $this->ensure($project);

        if ($workspace->isRunning()) {
            $this->manager->movePath($workspace, $from, $to);
            $workspace->forceFill(['last_activity_at' => now()])->save();
        }
    }

    /**
     * @return array{output: string, exit_code: int}
     */
    public function exec(Project $project, string $command, int $timeoutSeconds = 120, ?User $user = null): array
    {
        $workspace = $this->ensure($project);

        if (! $workspace->isRunning()) {
            $this->provision($project);
            $workspace->refresh();
        }

        $result = $this->manager->exec($workspace, $command, $timeoutSeconds);

        $workspace->forceFill(['last_activity_at' => now()])->save();

        $this->audit->log(
            'terminal.command',
            $workspace,
            $user,
            $project->organization_id,
            $project->id,
            ['command' => mb_substr($command, 0, 500), 'exit_code' => $result['exit_code']],
        );

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function startPreview(Project $project, ?User $user = null, ?string $command = null): array
    {
        $workspace = $this->ensure($project);

        if (! $workspace->isRunning()) {
            $this->provision($project);
            $workspace->refresh();
        }

        $runtime = (array) config('devspace.runtimes.'.$workspace->runtime, []);
        $port = (int) ($workspace->port ?: ($runtime['default_port'] ?? config('devspace.workspace.default_port')));

        $command ??= str_replace('{port}', (string) $port, (string) ($runtime['dev_command'] ?? 'npx serve -l {port} .'));

        $this->manager->stopServer($workspace, $port);
        $this->manager->startServer($workspace, $command, $port);

        $running = false;

        for ($i = 0; $i < 30; $i++) {
            usleep(500_000);

            if ($this->manager->isServerRunning($workspace, $port)) {
                $running = true;
                break;
            }
        }

        $workspace->forceFill([
            'port' => $port,
            'preview_url' => $running ? route('preview.proxy', ['project' => $project->id]) : null,
            'last_activity_at' => now(),
        ])->save();

        $log = '';

        if (! $running) {
            try {
                $log = mb_substr($this->manager->readFile($workspace, '.devspace/server.log'), -4000);
            } catch (Throwable) {
                $log = 'No server log available.';
            }
        }

        $this->activity->log('preview.started', $project, $user, $project, null, [
            'port' => $port,
            'command' => $command,
            'running' => $running,
        ]);

        broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));

        return [
            'running' => $running,
            'port' => $port,
            'command' => $command,
            'url' => $workspace->preview_url,
            'log' => $log,
        ];
    }

    public function stopPreview(Project $project, ?User $user = null): Workspace
    {
        $workspace = $this->ensure($project);

        if ($workspace->port) {
            $this->manager->stopServer($workspace, $workspace->port);
        }

        $workspace->forceFill([
            'preview_url' => null,
            'last_activity_at' => now(),
        ])->save();

        $this->activity->log('preview.stopped', $project, $user, $project);

        broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));

        return $workspace;
    }

    /**
     * @return array<int, array{pid: int|null, command: string, state: string}>
     */
    public function processes(Project $project): array
    {
        $workspace = $this->ensure($project);

        return $workspace->isRunning() ? $this->manager->processes($workspace) : [];
    }

    public function recordResources(Workspace $workspace): WorkspaceResource
    {
        $resources = $this->manager->resources($workspace);

        $sample = WorkspaceResource::create([
            'workspace_id' => $workspace->id,
            'cpu_percent' => $resources['cpu_percent'],
            'memory_mb' => $resources['memory_mb'],
            'disk_mb' => $resources['disk_mb'],
            'pids' => $resources['pids'],
            'recorded_at' => now(),
        ]);

        $workspace->forceFill([
            'resources' => array_merge((array) $workspace->resources, $resources),
        ])->save();

        return $sample;
    }

    public function stop(Project $project): Workspace
    {
        $workspace = $this->ensure($project);

        $this->manager->stop($workspace);

        $this->activity->log('workspace.stopped', $project, auth()->user(), $project);
        broadcast(new WorkspaceStatusChanged($project, $this->present($workspace->refresh())));

        return $workspace;
    }

    public function start(Project $project): Workspace
    {
        $workspace = $this->ensure($project);

        $this->manager->start($workspace);

        $workspace->refresh()->forceFill(['last_activity_at' => now()])->save();

        $this->activity->log('workspace.started', $project, auth()->user(), $project);
        broadcast(new WorkspaceStatusChanged($project, $this->present($workspace)));

        return $workspace;
    }

    public function destroy(Project $project): void
    {
        $workspace = $project->workspace;

        if (! $workspace) {
            return;
        }

        try {
            $this->manager->destroy($workspace);
        } catch (Throwable $e) {
            Log::warning('Workspace destroy failed', ['workspace_id' => $workspace->id, 'error' => $e->getMessage()]);
        }
    }

    public static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $path = ltrim($path, '/');
        $path = rtrim($path, '/');

        return $path;
    }

    public static function isSafePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 512 || str_contains($path, "\0")) {
            return false;
        }

        if (str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[a-zA-Z]:/', $path)) {
            return false;
        }

        $normalized = static::normalizePath($path);

        if ($normalized === '') {
            return false;
        }

        $segments = explode('/', $normalized);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        $first = $segments[0] ?? '';

        if (in_array($first, ['.git', '.devspace'], true)) {
            return false;
        }

        return ! preg_match('/^[a-zA-Z]:/', $normalized);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Workspace $workspace): array
    {
        return [
            'id' => $workspace->id,
            'project_id' => $workspace->project_id,
            'status' => $workspace->status->value,
            'driver' => $workspace->driver,
            'runtime' => $workspace->runtime,
            'image' => $workspace->image,
            'port' => $workspace->port,
            'preview_url' => $workspace->preview_url,
            'resources' => $workspace->resources,
            'last_activity_at' => $workspace->last_activity_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentFile(ProjectFile $file): array
    {
        return [
            'id' => $file->id,
            'path' => $file->path,
            'name' => $file->name,
            'language' => $file->language,
            'checksum' => $file->checksum,
            'updated_by' => $file->updated_by,
            'updated_at' => $file->updated_at?->toIso8601String(),
        ];
    }

    private function allocatePort(int $projectId): int
    {
        return min(4200 + $projectId, 65000);
    }
}
