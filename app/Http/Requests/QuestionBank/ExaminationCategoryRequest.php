<?php

namespace App\Http\Requests\QuestionBank;

use Illuminate\Foundation\Http\FormRequest;

class ExaminationCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('topics.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:24'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
