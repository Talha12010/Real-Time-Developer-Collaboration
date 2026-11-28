<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InvitationPageController extends Controller
{
    public function __invoke(Request $request, string $token, OrganizationService $organizations): RedirectResponse
    {
        try {
            $organization = $organizations->acceptInvitation($token, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('organizations.index')
                ->with('error', $exception->validator->errors()->first());
        }

        return redirect()
            ->route('organizations.show', $organization)
            ->with('success', 'You joined '.$organization->name.'.');
    }
}
