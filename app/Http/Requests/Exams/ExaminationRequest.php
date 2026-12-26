<?php

namespace App\Http\Requests\Exams;

use App\Domain\Exams\Models\Examination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExaminationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exams.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'category_id' => ['required', 'integer', 'exists:examination_categories,id'],
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'selection_method' => ['required', Rule::in(array_keys(Examination::METHODS))],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'integer', 'between:1,600'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date'],
            'hard_close' => ['nullable', 'boolean'],
            'pass_mark' => ['nullable', 'numeric', 'between:0,100'],
            'randomize_questions' => ['nullable', 'boolean'],
            'randomize_options' => ['nullable', 'boolean'],
            'auto_submit_on_expiry' => ['nullable', 'boolean'],
            'feedback_policy' => ['required', Rule::in(array_keys(Examination::FEEDBACK))],
            'access_code' => ['nullable', 'string', 'max:40'],
            'clear_access_code' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        $data = $this->validated();

        foreach (['hard_close', 'randomize_questions', 'randomize_options', 'auto_submit_on_expiry', 'clear_access_code'] as $flag) {
            $data[$flag] = $this->boolean($flag);
        }

        return $data;
    }
}
