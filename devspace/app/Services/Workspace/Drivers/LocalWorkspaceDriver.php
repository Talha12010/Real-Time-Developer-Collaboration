<?php

namespace App\Services\Workspace\Drivers;

use App\Enums\WorkspaceStatus;
use App\Models\Workspace;
use App\Services\Workspace\Contracts\WorkspaceDriver;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Development-only driver. Commands execute as the host user on the application
 * server filesystem — never enable this driver in production. Use the Docker
 * driver (or a cloud adapter) for isolated execution.
 */
class LocalWorkspaceDriver implements WorkspaceDriver
{
    public function name(): string
    {
        return 'local';
    }

    public function root(Workspace $workspace): string
    {
        $root = rtrim((string) config('devspace.workspace.root'), '/\\');
        $isAbsolute = str_starts_with($root, '/')
            || str_starts_with($root, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $root) === 1;

        if (! $isAbsolute) {
            $root = base_path($root);
        }

        return $root.DIRECTORY_SEPARATOR.$workspace->id;
    }

    public function provision(Workspace $workspace): void
    {
        $root = $this->root($workspace);

        File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'.devspace', 0755, true);

        if (! File::exists($root.DIRECTORY_SEPARATOR.'.git')) {
            $this->exec($workspace, 'git init -q', 30);
        }

        $workspace->forceFill([
            'root_path' => $root,
            'status' => WorkspaceStatus::Running,
        ])->save();
    }

    public function start(Workspace $workspace): void
    {
        File::ensureDirectoryExists($this->root($workspace));

        $workspace->forceFill(['status' => WorkspaceStatus::Running])->save();
    }

    public function stop(Workspace $workspace): void
    {
        if ($workspace->port) {
            $this->stopServer($workspace, $workspace->port);
        }

        $workspace->forceFill(['status' => WorkspaceStatus::Stopped])->save();
    }

    public function destroy(Workspace $workspace): void
    {
        $root = $this->root($workspace);

        if (File::isDirectory($root)) {
            File::deleteDirectory($root);
        }

        $workspace->forceFill([
            'status' => WorkspaceStatus::Stopped,
            'container_id' => null,
            'root_path' => null,
        ])->save();
    }

    public function status(Workspace $workspace): WorkspaceStatus
    {
        return File::isDirectory($this->root($workspace))
            ? WorkspaceStatus::Running
            : WorkspaceStatus::Stopped;
    }

    public function exec(Workspace $workspace, string $command, int $timeoutSeconds = 60): array
    {
        $process = Process::fromShellCommandline(
            $command,
            $this->root($workspace),
            $this->env(),
            null,
            $timeoutSeconds,
        );

        try {
            $process->run();

            return [
                'output' => $this->cleanOutput($process->getOutput().$process->getErrorOutput()),
                'exit_code' => $process->getExitCode() ?? 1,
            ];
        } catch (ProcessTimedOutException) {
            $process->stop(1);

            return [
                'output' => 'Command timed out after '.$timeoutSeconds.'s.',
                'exit_code' => 124,
            ];
        }
    }

    public function writeFile(Workspace $workspace, string $path, string $content): void
    {
        $target = $this->confinedPath($workspace, $path);
        File::ensureDirectoryExists(dirname($target));
        File::put($target, $content);
    }

    public function readFile(Workspace $workspace, string $path): string
    {
        $target = $this->confinedPath($workspace, $path);

        return File::exists($target) ? File::get($target) : '';
    }

    public function deletePath(Workspace $workspace, string $path): void
    {
        $target = $this->confinedPath($workspace, $path);

        if (File::isDirectory($target)) {
            File::deleteDirectory($target);
        } elseif (File::exists($target)) {
            File::delete($target);
        }
    }

    public function makeDirectory(Workspace $workspace, string $path): void
    {
        File::ensureDirectoryExists($this->confinedPath($workspace, $path));
    }

    public function movePath(Workspace $workspace, string $from, string $to): void
    {
        $source = $this->confinedPath($workspace, $from);
        $target = $this->confinedPath($workspace, $to);
        File::ensureDirectoryExists(dirname($target));
        File::move($source, $target);
    }

    public function resources(Workspace $workspace): array
    {
        $root = $this->root($workspace);
        $bytes = 0;

        if (File::isDirectory($root)) {
            foreach (File::allFiles($root) as $file) {
                $bytes += $file->getSize();
            }
        }

        return [
            'cpu_percent' => 0.0,
            'memory_mb' => 0,
            'disk_mb' => (int) ceil($bytes / 1024 / 1024),
            'pids' => count($this->processes($workspace)),
        ];
    }

    public function processes(Workspace $workspace): array
    {
        $pidFile = $this->root($workspace).DIRECTORY_SEPARATOR.'.devspace'.DIRECTORY_SEPARATOR.'server.pid';

        if (! File::exists($pidFile)) {
            return [];
        }

        $pid = (int) trim(File::get($pidFile));

        if ($pid <= 0 || ! $this->pidAlive($pid)) {
            return [];
        }

        return [[
            'pid' => $pid,
            'command' => 'dev server',
            'state' => 'running',
        ]];
    }

    public function startServer(Workspace $workspace, string $command, int $port): void
    {
        $root = $this->root($workspace);
        File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'.devspace');

        $log = $root.DIRECTORY_SEPARATOR.'.devspace'.DIRECTORY_SEPARATOR.'server.log';
        $pidFile = $root.DIRECTORY_SEPARATOR.'.devspace'.DIRECTORY_SEPARATOR.'server.pid';

        if (PHP_OS_FAMILY === 'Windows') {
            $wrapped = 'cmd /c start "" /B cmd /c '.$this->quote($command.' > '.$this->quote($log).' 2>&1');
            $process = Process::fromShellCommandline($wrapped, $root, $this->env(), null, 15);
            $process->run();
            File::put($pidFile, '0');
        } else {
            $script = sprintf(
                'nohup sh -lc %s > %s 2>&1 & echo $! > %s',
                $this->quote($command),
                $this->quote($log),
                $this->quote($pidFile),
            );
            $process = Process::fromShellCommandline($script, $root, $this->env(), null, 15);
            $process->run();
        }
    }

    public function stopServer(Workspace $workspace, int $port): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $script = sprintf(
                'powershell -NoProfile -Command "Get-NetTCPConnection -LocalPort %d -State Listen -ErrorAction SilentlyContinue | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force }"',
                $port,
            );
            Process::fromShellCommandline($script, $this->root($workspace), $this->env(), null, 20)->run();

            return;
        }

        $pidFile = $this->root($workspace).DIRECTORY_SEPARATOR.'.devspace'.DIRECTORY_SEPARATOR.'server.pid';

        if (File::exists($pidFile)) {
            $pid = (int) trim(File::get($pidFile));
            if ($pid > 0) {
                Process::fromShellCommandline('kill '.$pid.' 2>/dev/null || true', $this->root($workspace))->run();
            }
            File::delete($pidFile);
        }
    }

    public function isServerRunning(Workspace $workspace, int $port): bool
    {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.5);

        if (is_resource($connection)) {
            fclose($connection);

            return true;
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function env(): array
    {
        return [
            'GIT_TERMINAL_PROMPT' => '0',
            'COMPOSER_NO_INTERACTION' => '1',
        ];
    }

    private function confinedPath(Workspace $workspace, string $path): string
    {
        $root = realpath($this->root($workspace)) ?: $this->root($workspace);
        $target = $root.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));

        $parent = realpath(dirname($target));

        if ($parent !== false && ! str_starts_with($parent, $root)) {
            throw new \RuntimeException('Path escapes workspace root.');
        }

        return $target;
    }

    private function pidAlive(int $pid): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $process = Process::fromShellCommandline('tasklist /FI '.$this->quote('PID eq '.$pid).' /NH');

            return str_contains($process->run() === 0 ? $process->getOutput() : '', (string) $pid);
        }

        return file_exists('/proc/'.$pid);
    }

    private function quote(string $value): string
    {
        return PHP_OS_FAMILY === 'Windows'
            ? '"'.str_replace('"', '""', $value).'"'
            : escapeshellarg($value);
    }

    private function cleanOutput(string $output): string
    {
        return mb_convert_encoding($output, 'UTF-8', 'UTF-8');
    }
}
