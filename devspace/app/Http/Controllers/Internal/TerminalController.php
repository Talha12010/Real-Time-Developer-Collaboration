<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\TerminalSession;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TerminalController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function audit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'terminal_session_id' => ['required', 'integer', 'exists:terminal_sessions,id'],
            'event' => ['required', 'string', 'in:open,command,close,resize'],
            'command' => ['nullable', 'string', 'max:2000'],
            'exit_code' => ['nullable', 'integer'],
            'output' => ['nullable', 'string', 'max:4000'],
        ]);

        $session = TerminalSession::with('workspace.project')->findOrFail($data['terminal_session_id']);

        if ($data['event'] === 'close') {
            $session->forceFill(['status' => 'closed', 'ended_at' => now()])->save();
        } else {
            $session->forceFill(['last_activity_at' => now()])->save();
        }

        $this->audit->log(
            'terminal.'.$data['event'],
            $session,
            $session->user,
            $session->workspace?->project?->organization_id,
            $session->workspace?->project_id,
            array_filter([
                'command' => $data['command'] ?? null,
                'exit_code' => $data['exit_code'] ?? null,
                'output' => isset($data['output']) ? mb_substr($data['output'], 0, 2000) : null,
            ], fn ($value) => $value !== null),
        );

        return response()->json(['ok' => true]);
    }
}
