<?php

namespace App\Services\Workspace;

use App\Enums\WorkspaceStatus;
use App\Models\Workspace;
use App\Services\Workspace\Contracts\WorkspaceDriver;
use App\Services\Workspace\Drivers\DockerWorkspaceDriver;
use App\Services\Workspace\Drivers\LocalWorkspaceDriver;

class WorkspaceManager
{
    public function driverFor(?Workspace $workspace = null): WorkspaceDriver
    {
        $name = $workspace?->driver ?: config('devspace.workspace.driver', 'local');

        return match ($name) {
            'docker' => app(DockerWorkspaceDriver::class),
            default => app(LocalWorkspaceDriver::class),
        };
    }

    public function provision(Workspace $workspace): void
    {
        $this->driverFor($workspace)->provision($workspace);
    }

    public function start(Workspace $workspace): void
    {
        $this->driverFor($workspace)->start($workspace);
    }

    public function stop(Workspace $workspace): void
    {
        $this->driverFor($workspace)->stop($workspace);
    }

    public function destroy(Workspace $workspace): void
    {
        $this->driverFor($workspace)->destroy($workspace);
    }

    public function status(Workspace $workspace): WorkspaceStatus
    {
        return $this->driverFor($workspace)->status($workspace);
    }

    /**
     * @return array{output: string, exit_code: int}
     */
    public function exec(Workspace $workspace, string $command, int $timeoutSeconds = 60): array
    {
        return $this->driverFor($workspace)->exec($workspace, $command, $timeoutSeconds);
    }

    public function writeFile(Workspace $workspace, string $path, string $content): void
    {
        $this->driverFor($workspace)->writeFile($workspace, $path, $content);
    }

    public function readFile(Workspace $workspace, string $path): string
    {
        return $this->driverFor($workspace)->readFile($workspace, $path);
    }

    public function deletePath(Workspace $workspace, string $path): void
    {
        $this->driverFor($workspace)->deletePath($workspace, $path);
    }

    public function makeDirectory(Workspace $workspace, string $path): void
    {
        $this->driverFor($workspace)->makeDirectory($workspace, $path);
    }

    public function movePath(Workspace $workspace, string $from, string $to): void
    {
        $this->driverFor($workspace)->movePath($workspace, $from, $to);
    }

    /**
     * @return array{cpu_percent: float, memory_mb: int, disk_mb: int, pids: int}
     */
    public function resources(Workspace $workspace): array
    {
        return $this->driverFor($workspace)->resources($workspace);
    }

    /**
     * @return array<int, array{pid: int|null, command: string, state: string}>
     */
    public function processes(Workspace $workspace): array
    {
        return $this->driverFor($workspace)->processes($workspace);
    }

    public function startServer(Workspace $workspace, string $command, int $port): void
    {
        $this->driverFor($workspace)->startServer($workspace, $command, $port);
    }

    public function stopServer(Workspace $workspace, int $port): void
    {
        $this->driverFor($workspace)->stopServer($workspace, $port);
    }

    public function isServerRunning(Workspace $workspace, int $port): bool
    {
        return $this->driverFor($workspace)->isServerRunning($workspace, $port);
    }
}
