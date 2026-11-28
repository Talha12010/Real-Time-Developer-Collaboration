<?php

namespace App\Http\Requests;

use App\Enums\DeploymentEnvironment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeploymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'environment' => ['required', Rule::enum(DeploymentEnvironment::class)],
            'build_command' => ['nullable', 'string', 'max:2000'],
            'commit_sha' => ['nullable', 'string', 'max:64'],
            'runtime' => ['nullable', 'string', Rule::in(array_keys(config('devspace.runtimes')))],
            'region' => ['nullable', 'string', 'max:40'],
        ];
    }
}
