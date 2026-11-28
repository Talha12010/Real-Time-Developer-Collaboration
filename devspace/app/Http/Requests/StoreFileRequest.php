<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:512'],
            'is_directory' => ['sometimes', 'boolean'],
            'content' => ['nullable', 'string', 'max:2000000'],
        ];
    }
}
