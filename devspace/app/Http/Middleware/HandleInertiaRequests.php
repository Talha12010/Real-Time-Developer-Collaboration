<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? $this->presentUser($user) : null,
            ],
            'organizations' => $user
                ? $user->organizations()->get(['organizations.id', 'organizations.name', 'organizations.slug'])
                : [],
            'notifications_count' => $user
                ? $user->unreadNotifications()->count()
                : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentUser($user): array
    {
        $organization = $user->current_organization_id
            ? Organization::find($user->current_organization_id)
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'initials' => $user->initials,
            'headline' => $user->headline,
            'timezone' => $user->timezone,
            'is_admin' => $user->isAdmin(),
            'email_verified' => $user->hasVerifiedEmail(),
            'current_organization' => $organization?->only(['id', 'name', 'slug']),
            'organization_role' => $organization ? $user->organizationRole($organization)?->value : null,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
