<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpsertEnvironmentVariableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'value' => ['present', 'string', 'max:10000'],
            'is_secret' => ['sometimes', 'boolean'],
        ];
    }
}
