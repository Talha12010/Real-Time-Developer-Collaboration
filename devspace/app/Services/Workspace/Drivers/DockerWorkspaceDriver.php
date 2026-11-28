<?php

namespace App\Services\Workspace\Drivers;

use App\Enums\WorkspaceStatus;
use App\Models\Workspace;
use App\Services\Workspace\Contracts\WorkspaceDriver;
use Symfony\Component\Process\Process;

/**
 * Production-capable driver: every project runs in an isolated, resource-limited
 * container. No host bind mounts, non-root user, dropped capabilities.
 */
class DockerWorkspaceDriver implements WorkspaceDriver
{
    public function name(): string
    {
        return 'docker';
    }

    public function provision(Workspace $workspace): void
    {
        $name = $this->containerName($workspace);
        $volume = $this->volumeName($workspace);
        $network = (string) config('devspace.workspace.network');

        $this->ensureNetwork($network);

        $this->run(['docker', 'volume', 'create', $volume], 60);
        $this->run(['docker', 'rm', '-f', $name], 30);

        $args = [
            'docker', 'run', '-d',
            '--name', $name,
            '--hostname', 'workspace',
            '--network', $network,
            '--cpus', (string) config('devspace.workspace.cpu'),
            '--memory', config('devspace.workspace.memory_mb').'m',
            '--memory-swap', config('devspace.workspace.memory_mb').'m',
            '--pids-limit', (string) config('devspace.workspace.pids'),
            '--cap-drop', 'ALL',
            '--security-opt', 'no-new-privileges',
            '--ulimit', 'nofile=4096:4096',
            '-v', $volume.':/workspace',
            '-w', '/workspace',
            '-p', '127.0.0.1:'.($workspace->port ?: 4100 + $workspace->id).':'.($workspace->port ?: 4100 + $workspace->id),
        ];

        if (config('devspace.workspace.user')) {
            $args[] = '--user';
            $args[] = (string) config('devspace.workspace.user');
        }

        $image = $workspace->image ?: 'alpine:3.20';
        $args[] = $image;
        $args[] = 'sh';
        $args[] = '-lc';
        $args[] = 'trap "exit 0" TERM INT; while :; do sleep 3600; done';

        $result = $this->run($args, 180);

        if ($result['exit_code'] !== 0) {
            $workspace->forceFill([
                'status' => WorkspaceStatus::Error,
                'resources' => ['error' => $result['output']],
            ])->save();

            throw new \RuntimeException('Failed to start workspace container: '.$result['output']);
        }

        $workspace->forceFill([
            'container_id' => trim($result['output']),
            'root_path' => '/workspace',
            'status' => WorkspaceStatus::Running,
        ])->save();

        $this->exec($workspace, 'mkdir -p /workspace/.devspace', 30);
    }

    public function start(Workspace $workspace): void
    {
        $this->run(['docker', 'start', $this->containerName($workspace)], 60);
        $workspace->forceFill(['status' => WorkspaceStatus::Running])->save();
    }

    public function stop(Workspace $workspace): void
    {
        if ($workspace->port) {
            $this->stopServer($workspace, $workspace->port);
        }

        $this->run(['docker', 'stop', '-t', '10', $this->containerName($workspace)], 60);
        $workspace->forceFill(['status' => WorkspaceStatus::Stopped])->save();
    }

    public function destroy(Workspace $workspace): void
    {
        $this->run(['docker', 'rm', '-f', $this->containerName($workspace)], 60);
        $this->run(['docker', 'volume', 'rm', '-f', $this->volumeName($workspace)], 60);

        $workspace->forceFill([
            'status' => WorkspaceStatus::Stopped,
            'container_id' => null,
        ])->save();
    }

    public function status(Workspace $workspace): WorkspaceStatus
    {
        $result = $this->run([
            'docker', 'inspect', '-f', '{{.State.Running}}', $this->containerName($workspace),
        ], 30);

        if ($result['exit_code'] !== 0) {
            return WorkspaceStatus::Stopped;
        }

        return trim($result['output']) === 'true'
            ? WorkspaceStatus::Running
            : WorkspaceStatus::Stopped;
    }

    public function exec(Workspace $workspace, string $command, int $timeoutSeconds = 60): array
    {
        return $this->run([
            'docker', 'exec', '-w', '/workspace', $this->containerName($workspace),
            'sh', '-lc', $command,
        ], $timeoutSeconds);
    }

    public function writeFile(Workspace $workspace, string $path, string $content): void
    {
        $dir = trim(dirname($path), '.\\/');
        $command = 'mkdir -p '.$this->quote($dir).' && cat > '.$this->quote($path);

        $this->run([
            'docker', 'exec', '-i', '-w', '/workspace', $this->containerName($workspace),
            'sh', '-lc', $command,
        ], 60, $content);
    }

    public function readFile(Workspace $workspace, string $path): string
    {
        $result = $this->run([
            'docker', 'exec', '-w', '/workspace', $this->containerName($workspace),
            'sh', '-lc', 'cat '.$this->quote($path).' 2>/dev/null || true',
        ], 30);

        return $result['output'];
    }

    public function deletePath(Workspace $workspace, string $path): void
    {
        $this->exec($workspace, 'rm -rf -- '.$this->quote($path), 60);
    }

    public function makeDirectory(Workspace $workspace, string $path): void
    {
        $this->exec($workspace, 'mkdir -p '.$this->quote($path), 30);
    }

    public function movePath(Workspace $workspace, string $from, string $to): void
    {
        $this->exec($workspace, 'mkdir -p '.$this->quote(dirname($to)).' && mv '.$this->quote($from).' '.$this->quote($to), 60);
    }

    public function resources(Workspace $workspace): array
    {
        $result = $this->run([
            'docker', 'stats', '--no-stream', '--format',
            '{{.CPUPerc}}|{{.MemUsage}}|{{.PIDs}}', $this->containerName($workspace),
        ], 30);

        $disk = $this->exec($workspace, 'du -sm /workspace 2>/dev/null | cut -f1', 30);

        $cpu = 0.0;
        $memory = 0;
        $pids = 0;

        if ($result['exit_code'] === 0 && str_contains($result['output'], '|')) {
            [$cpuRaw, $memRaw, $pidsRaw] = explode('|', trim($result['output']));
            $cpu = (float) rtrim($cpuRaw, '%');
            $memory = $this->parseMemory($memRaw);
            $pids = (int) $pidsRaw;
        }

        return [
            'cpu_percent' => $cpu,
            'memory_mb' => $memory,
            'disk_mb' => (int) trim($disk['output']) ?: 0,
            'pids' => $pids,
        ];
    }

    public function processes(Workspace $workspace): array
    {
        $result = $this->run([
            'docker', 'top', $this->containerName($workspace), '-o', 'pid,comm,stat',
        ], 30);

        if ($result['exit_code'] !== 0) {
            return [];
        }

        $lines = array_values(array_filter(explode("\n", trim($result['output']))));

        return collect(array_slice($lines, 1))
            ->map(function (string $line) {
                $parts = preg_split('/\s+/', trim($line), 3);

                return [
                    'pid' => isset($parts[0]) ? (int) $parts[0] : null,
                    'command' => $parts[1] ?? '',
                    'state' => $parts[2] ?? '',
                ];
            })
            ->all();
    }

    public function startServer(Workspace $workspace, string $command, int $port): void
    {
        $this->exec(
            $workspace,
            'mkdir -p .devspace && nohup sh -lc '.$this->quote($command)
            .' > .devspace/server.log 2>&1 & echo $! > .devspace/server.pid',
            30,
        );
    }

    public function stopServer(Workspace $workspace, int $port): void
    {
        $this->exec($workspace, 'kill $(cat .devspace/server.pid) 2>/dev/null || true; rm -f .devspace/server.pid', 30);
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

    private function containerName(Workspace $workspace): string
    {
        return 'devspace-ws-'.$workspace->id;
    }

    private function volumeName(Workspace $workspace): string
    {
        return config('devspace.workspace.volume_prefix').'-'.$workspace->id;
    }

    private function ensureNetwork(string $network): void
    {
        $result = $this->run(['docker', 'network', 'inspect', $network], 30);

        if ($result['exit_code'] !== 0) {
            $this->run(['docker', 'network', 'create', $network], 60);
        }
    }

    /**
     * @param  array<int, string>  $args
     * @return array{output: string, exit_code: int}
     */
    private function run(array $args, int $timeoutSeconds, ?string $input = null): array
    {
        $process = new Process($args, null, null, $input, $timeoutSeconds);

        try {
            $process->run();

            return [
                'output' => $process->getOutput().$process->getErrorOutput(),
                'exit_code' => $process->getExitCode() ?? 1,
            ];
        } catch (\Throwable $e) {
            return ['output' => $e->getMessage(), 'exit_code' => 124];
        }
    }

    private function parseMemory(string $value): int
    {
        if (preg_match('/([\d.]+)\s*([KMG])i?B/i', $value, $matches)) {
            $number = (float) $matches[1];

            return (int) match (strtoupper($matches[2])) {
                'G' => $number * 1024,
                'M' => $number,
                'K' => $number / 1024,
                default => $number,
            };
        }

        return 0;
    }

    private function quote(string $value): string
    {
        return escapeshellarg($value);
    }
}
