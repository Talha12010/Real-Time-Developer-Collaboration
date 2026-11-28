<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\Project;
use App\Services\MeetingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MeetingPageController extends Controller
{
    public function __construct(private MeetingService $meetings) {}

    public function index(Request $request): Response
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $meetings = Meeting::query()
            ->where(function ($query) use ($user) {
                $query->where('host_id', $user->id)
                    ->orWhereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                    ->orWhereHas('project', fn ($q) => $q->whereIn('id', $user->accessibleProjectIds()))
                    ->orWhereHas('organization.members', fn ($q) => $q->where('user_id', $user->id));
            })
            ->with(['host:id,name,avatar_path', 'participants.user:id,name,avatar_path'])
            ->orderByRaw("case when status = 'live' then 0 when status = 'scheduled' then 1 else 2 end")
            ->orderByDesc('scheduled_at')
            ->limit(50)
            ->get()
            ->map(fn (Meeting $meeting) => $this->meetings->present($meeting));

        return Inertia::render('meetings/index', [
            'meetings' => $meetings,
            'projects' => Project::whereIn('id', $user->accessibleProjectIds())
                ->orderBy('name')
                ->get(['id', 'name', 'organization_id']),
            'organizations' => $user->organizations()->get(['organizations.id', 'organizations.name']),
        ]);
    }

    public function show(Request $request, Meeting $meeting): Response
    {
        Gate::authorize('view', $meeting);

        $meeting->load(['host', 'participants.user', 'chat']);

        return Inertia::render('meetings/show', [
            'meeting' => [
                ...$this->meetings->present($meeting),
                'chat_id' => $meeting->chat?->id,
            ],
        ]);
    }
}
