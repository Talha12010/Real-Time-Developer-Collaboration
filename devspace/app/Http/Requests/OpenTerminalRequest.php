<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpenTerminalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:60'],
            'cols' => ['sometimes', 'integer', 'min:20', 'max:400'],
            'rows' => ['sometimes', 'integer', 'min:5', 'max:200'],
        ];
    }
}
