<?php

namespace App\Http\Requests\QuestionBank;

use Illuminate\Foundation\Http\FormRequest;

class TopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('topics.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_id' => [$this->route('topic') === null ? 'required' : 'nullable', 'integer', 'exists:subjects,id'],
            'parent_id' => ['nullable', 'integer', 'exists:question_topics,id'],
            'name' => ['required', 'string', 'max:120'],
        ];
    }
}
