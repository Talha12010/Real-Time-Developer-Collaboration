<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => [
                ...$user->only(['id', 'name', 'username', 'email', 'headline', 'timezone', 'settings', 'current_organization_id']),
                'avatar_url' => $user->avatar_url,
                'initials' => $user->initials,
                'is_admin' => $user->isAdmin(),
                'email_verified' => $user->hasVerifiedEmail(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'organizations' => $user->organizations()->get(['organizations.id', 'organizations.name', 'organizations.slug']),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'username' => ['sometimes', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'headline' => ['nullable', 'string', 'max:140'],
            'timezone' => ['sometimes', 'timezone'],
            'settings' => ['sometimes', 'array'],
        ]);

        $user->fill($data);

        if (array_key_exists('settings', $data)) {
            $user->settings = array_merge($user->settings ?? [], $data['settings']);
        }

        $user->save();

        return response()->json(['user' => $user->fresh()]);
    }

    public function avatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'max:4096', 'mimes:jpg,jpeg,png,webp'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $user->forceFill([
            'avatar_path' => $request->file('avatar')->store('avatars', 'public'),
        ])->save();

        return response()->json(['avatar_url' => $user->avatar_url]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->forceFill(['password' => Hash::make($data['password'])])->save();

        return response()->json(['message' => 'Password updated.']);
    }

    public function activateOrganization(Request $request, Organization $organization): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->belongsToOrganization($organization)) {
            throw ValidationException::withMessages(['organization' => 'You are not a member of this organization.']);
        }

        $user->forceFill(['current_organization_id' => $organization->id])->save();

        return response()->json(['current_organization_id' => $organization->id]);
    }
}
