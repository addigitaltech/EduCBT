<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class LevelRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    public function messages(): array
    {
        return ['level_name.unique' => 'A level with this name already exists.'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'level_name' => ['required', 'string', 'max:80', Rule::unique('education_levels', 'name')],
        ];
    }
}
