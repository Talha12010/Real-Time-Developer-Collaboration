<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'description' => ['nullable', 'string', 'max:4000'],
            'language' => ['sometimes', 'string', Rule::in(array_keys(config('devspace.languages')))],
            'framework' => ['nullable', 'string', 'max:60'],
            'repository_url' => ['nullable', 'string', 'max:255', 'regex:#^(https://|git@)#'],
            'default_branch' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/'],
            'preview_port' => ['nullable', 'integer', 'min:1024', 'max:65000'],
        ];
    }
}
