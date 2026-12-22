<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiAskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:2000'],
            'provider' => ['nullable', 'string', Rule::in(['auto', 'mock', 'openai', 'anthropic', 'gemini'])],
            'model' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:50'],
            'top_k' => ['nullable', 'integer', 'min:1', 'max:8'],
        ];
    }
}
