<?php

namespace App\Http\Requests\School;

use App\Domain\Academics\Models\Subject;
use Illuminate\Validation\Rule;

class SubjectRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The code may only use letters, numbers, - and _.',
            'code.unique' => 'This code is already used by another subject.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $subject = $this->route('subject');

        return [
            'name' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, \Closure $fail) use ($subject): void {
                $query = Subject::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))]);

                if ($subject !== null) {
                    $query->where('id', '!=', $subject->id);
                }

                if ($query->exists()) {
                    $fail('A subject with this name already exists.');
                }
            }],
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('subjects', 'code')->ignore($subject)],
        ];
    }
}
