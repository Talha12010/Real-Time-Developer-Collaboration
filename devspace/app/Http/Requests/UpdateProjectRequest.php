<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:4000'],
            'language' => ['sometimes', 'string', Rule::in(array_keys(config('devspace.languages')))],
            'framework' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
        ];
    }
}
