<?php

namespace App\Http\Requests;

use App\Enums\KbArticleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreKbArticleRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'content' => ['required', 'string', 'min:20', 'max:50000'],
            'category' => ['sometimes', 'string', 'min:2', 'max:50'],
            'status' => ['sometimes', Rule::enum(KbArticleStatus::class)],
        ];
    }
}
