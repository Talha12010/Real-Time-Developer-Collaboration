<?php

namespace App\Services\Workspace\Contracts;

use App\Enums\WorkspaceStatus;
use App\Models\Workspace;

interface WorkspaceDriver
{
    public function name(): string;

    public function provision(Workspace $workspace): void;

    public function start(Workspace $workspace): void;

    public function stop(Workspace $workspace): void;

    public function destroy(Workspace $workspace): void;

    public function status(Workspace $workspace): WorkspaceStatus;

    /**
     * @return array{output: string, exit_code: int}
     */
    public function exec(Workspace $workspace, string $command, int $timeoutSeconds = 60): array;

    public function writeFile(Workspace $workspace, string $path, string $content): void;

    public function readFile(Workspace $workspace, string $path): string;

    public function deletePath(Workspace $workspace, string $path): void;

    public function makeDirectory(Workspace $workspace, string $path): void;

    public function movePath(Workspace $workspace, string $from, string $to): void;

    /**
     * @return array{cpu_percent: float, memory_mb: int, disk_mb: int, pids: int}
     */
    public function resources(Workspace $workspace): array;

    /**
     * @return array<int, array{pid: int|null, command: string, state: string}>
     */
    public function processes(Workspace $workspace): array;

    public function startServer(Workspace $workspace, string $command, int $port): void;

    public function stopServer(Workspace $workspace, int $port): void;

    public function isServerRunning(Workspace $workspace, int $port): bool;
}
