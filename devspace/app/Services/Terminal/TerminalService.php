<?php

namespace App\Services\Terminal;

use App\Events\TerminalSessionChanged;
use App\Models\TerminalSession;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSession;
use App\Support\SignedToken;
use Illuminate\Validation\ValidationException;

class TerminalService
{
    /**
     * @return array<string, mixed>
     */
    public function open(
        User $user,
        Workspace $workspace,
        string $label = 'Terminal',
        string $shell = 'bash',
        int $cols = 120,
        int $rows = 30,
    ): array {
        $active = $workspace->terminalSessions()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->count();

        if ($active >= (int) config('devspace.workspace.max_terminals', 4)) {
            throw ValidationException::withMessages([
                'terminal' => 'You have reached the maximum number of open terminals. Close a session first.',
            ]);
        }

        $session = TerminalSession::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'label' => $label.' '.($active + 1),
            'shell' => $shell,
            'cwd' => '/workspace',
            'status' => 'active',
            'cols' => $cols,
            'rows' => $rows,
            'started_at' => now(),
            'last_activity_at' => now(),
        ]);

        $ttl = (int) config('devspace.terminal.token_ttl', 120);

        $token = SignedToken::issue([
            'scope' => 'terminal',
            'user_id' => $user->id,
            'user_name' => $user->name,
            'workspace_id' => $workspace->id,
            'project_id' => $workspace->project_id,
            'terminal_session_id' => $session->id,
        ], (string) config('devspace.terminal.secret'), $ttl);

        WorkspaceSession::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'token' => hash('sha256', $token),
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255),
            'started_at' => now(),
            'last_seen_at' => now(),
            'meta' => ['terminal_session_id' => $session->id],
        ]);

        broadcast(new TerminalSessionChanged($workspace, 'opened', $this->present($session)));

        return [
            'session' => $this->present($session),
            'token' => $token,
            'gateway_url' => (string) config('devspace.terminal.gateway_url'),
            'expires_in' => $ttl,
        ];
    }

    /**
     * Re-issue a short-lived gateway token for an existing active session so
     * browsers can reconnect after a page reload or network interruption.
     *
     * @return array<string, mixed>
     */
    public function reissue(User $user, TerminalSession $session): array
    {
        if (! $session->isActive()) {
            throw ValidationException::withMessages([
                'terminal' => 'This terminal session has ended.',
            ]);
        }

        $workspace = $session->workspace;
        $ttl = (int) config('devspace.terminal.token_ttl', 120);

        $token = SignedToken::issue([
            'scope' => 'terminal',
            'user_id' => $user->id,
            'user_name' => $user->name,
            'workspace_id' => $workspace->id,
            'project_id' => $workspace->project_id,
            'terminal_session_id' => $session->id,
        ], (string) config('devspace.terminal.secret'), $ttl);

        $session->forceFill(['last_activity_at' => now()])->save();

        WorkspaceSession::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'token' => hash('sha256', $token),
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255),
            'started_at' => now(),
            'last_seen_at' => now(),
            'meta' => ['terminal_session_id' => $session->id, 'reconnected' => true],
        ]);

        return [
            'session' => $this->present($session),
            'token' => $token,
            'gateway_url' => (string) config('devspace.terminal.gateway_url'),
            'expires_in' => $ttl,
        ];
    }

    public function close(TerminalSession $session, ?User $user = null): void
    {
        if ($session->status === 'closed') {
            return;
        }

        $session->forceFill([
            'status' => 'closed',
            'ended_at' => now(),
        ])->save();

        broadcast(new TerminalSessionChanged($session->workspace, 'closed', $this->present($session)));

        if ($user) {
            app(\App\Services\AuditLogger::class)->log(
                'terminal.closed',
                $session,
                $user,
                $session->workspace->project?->organization_id,
                $session->workspace->project_id,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function present(TerminalSession $session): array
    {
        return [
            'id' => $session->id,
            'workspace_id' => $session->workspace_id,
            'user_id' => $session->user_id,
            'label' => $session->label,
            'shell' => $session->shell,
            'cwd' => $session->cwd,
            'status' => $session->status,
            'cols' => $session->cols,
            'rows' => $session->rows,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
        ];
    }
}
