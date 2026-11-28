<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DomainController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['domains' => $project->domains()->latest()->get()]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('deploy', $project);

        $data = $request->validate([
            'domain' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i',
                Rule::unique('project_domains', 'domain'),
            ],
            'deployment_id' => ['nullable', 'integer', 'exists:deployments,id'],
        ]);

        $domain = $project->domains()->create([
            'domain' => strtolower($data['domain']),
            'deployment_id' => $data['deployment_id'] ?? $project->active_deployment_id,
            'ssl_status' => 'pending',
            'meta' => ['verification_token' => 'devspace-verify='.Str::random(32)],
        ]);

        return response()->json(['domain' => $domain], 201);
    }

    public function verify(Project $project, ProjectDomain $domain): JsonResponse
    {
        Gate::authorize('deploy', $project);

        abort_unless($domain->project_id === $project->id, 404);

        $token = (string) data_get($domain->meta, 'verification_token', '');
        $verified = false;

        if ($token !== '') {
            try {
                $records = @dns_get_record($domain->domain, DNS_TXT) ?: [];
                $verified = collect($records)->contains(fn ($record) => str_contains((string) ($record['txt'] ?? ''), $token));
            } catch (\Throwable) {
                $verified = false;
            }

            if (! $verified) {
                foreach (['https://', 'http://'] as $scheme) {
                    try {
                        $response = Http::timeout(5)->get($scheme.$domain->domain.'/.well-known/devspace-verify');

                        if ($response->successful() && str_contains($response->body(), $token)) {
                            $verified = true;
                            break;
                        }
                    } catch (\Throwable) {
                        continue;
                    }
                }
            }
        }

        if (! $verified) {
            throw ValidationException::withMessages([
                'domain' => 'Verification record not found. Add the TXT record or the .well-known/devspace-verify file, then retry.',
            ]);
        }

        $domain->forceFill([
            'verified_at' => now(),
            'ssl_status' => 'active',
        ])->save();

        return response()->json(['domain' => $domain->fresh()]);
    }

    public function destroy(Project $project, ProjectDomain $domain): JsonResponse
    {
        Gate::authorize('deploy', $project);

        abort_unless($domain->project_id === $project->id, 404);

        $domain->delete();

        return response()->json(['message' => 'Domain removed.']);
    }
}
