<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['sometimes', Rule::in(['video', 'audio', 'screen'])],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'scheduled_at' => ['nullable', 'date'],
            'mute_on_join' => ['sometimes', 'boolean'],
        ];
    }
}
