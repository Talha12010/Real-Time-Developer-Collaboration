<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrganizationInvitation;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvitationController extends Controller
{
    public function __construct(private OrganizationService $organizations) {}

    public function index(Request $request): JsonResponse
    {
        $invitations = OrganizationInvitation::with(['organization:id,name', 'inviter:id,name'])
            ->whereRaw('lower(email) = ?', [strtolower($request->user()->email)])
            ->whereNull('accepted_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest()
            ->get()
            ->map(fn (OrganizationInvitation $invitation) => [
                'id' => $invitation->id,
                'token' => $invitation->token,
                'organization' => $invitation->organization?->only(['id', 'name']),
                'invited_by' => $invitation->inviter?->name,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ]);

        return response()->json(['invitations' => $invitations]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $organization = $this->organizations->acceptInvitation($token, $request->user());

        return response()->json([
            'organization' => $organization->only(['id', 'name', 'slug']),
        ]);
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        $invitation = OrganizationInvitation::where('token', $token)->firstOrFail();

        abort_unless(
            strtolower($invitation->email) === strtolower($request->user()->email),
            403,
            'This invitation is not addressed to you.',
        );

        $invitation->delete();

        return response()->json(['message' => 'Invitation declined.']);
    }
}
