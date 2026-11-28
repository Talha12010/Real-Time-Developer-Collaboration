<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OpenTerminalRequest;
use App\Models\Project;
use App\Models\TerminalSession;
use App\Services\Terminal\TerminalService;
use App\Services\Workspace\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TerminalController extends Controller
{
    public function __construct(
        private TerminalService $terminals,
        private WorkspaceService $workspaces,
    ) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $workspace = $this->workspaces->ensure($project);

        $sessions = $workspace->terminalSessions()
            ->with('user:id,name,avatar_path')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (TerminalSession $session) => [
                ...$this->terminals->present($session),
                'user' => $session->user?->only(['id', 'name']),
                'user_avatar_url' => $session->user?->avatar_url,
            ]);

        return response()->json(['terminals' => $sessions]);
    }

    public function store(OpenTerminalRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('useTerminal', $project);

        $workspace = $this->workspaces->ensure($project);

        if (! $workspace->isRunning()) {
            $this->workspaces->start($project);
            $workspace->refresh();
        }

        $payload = $this->terminals->open(
            $request->user(),
            $workspace,
            $request->validated('label') ?? 'Terminal',
            (string) config('devspace.terminal.default_shell', 'bash'),
            (int) ($request->validated('cols') ?? 120),
            (int) ($request->validated('rows') ?? 30),
        );

        return response()->json($payload, 201);
    }

    public function destroy(Request $request, TerminalSession $terminal): JsonResponse
    {
        Gate::authorize('view', $terminal->workspace->project);

        abort_unless(
            $terminal->user_id === $request->user()->id || Gate::allows('update', $terminal->workspace->project),
            403,
        );

        $this->terminals->close($terminal, $request->user());

        return response()->json(['message' => 'Terminal closed.']);
    }

    public function token(Request $request, TerminalSession $terminal): JsonResponse
    {
        abort_unless(
            $terminal->user_id === $request->user()->id || Gate::allows('update', $terminal->workspace->project),
            403,
        );

        return response()->json($this->terminals->reissue($request->user(), $terminal));
    }

    public function heartbeat(Request $request, TerminalSession $terminal): JsonResponse
    {
        abort_unless($terminal->user_id === $request->user()->id, 403);

        if ($terminal->isActive()) {
            $terminal->forceFill(['last_activity_at' => now()])->save();
        }

        return response()->json(['active' => $terminal->isActive()]);
    }
}
