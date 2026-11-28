<?php

namespace App\Http\Requests;

use App\Enums\GitProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectGitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider' => ['sometimes', Rule::enum(GitProvider::class)],
            'remote_url' => ['required', 'string', 'max:255', 'regex:#^(https://|git@)#'],
            'default_branch' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
            'access_token' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
        ];
    }
}
