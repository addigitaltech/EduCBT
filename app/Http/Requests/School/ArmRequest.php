<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class ArmRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
        ];
    }
}
