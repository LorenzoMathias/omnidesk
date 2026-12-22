<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketAiSuggestRequest extends FormRequest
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
            'provider' => ['nullable', 'string', Rule::in(['auto', 'mock', 'openai', 'anthropic', 'gemini'])],
            'model' => ['nullable', 'string', 'max:100'],
            'top_k' => ['nullable', 'integer', 'min:1', 'max:8'],
        ];
    }
}
