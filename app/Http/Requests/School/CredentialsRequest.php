<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class CredentialsRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.credentials';
    }

    public function messages(): array
    {
        return ['confirm_reset.accepted' => 'Tick the box to confirm that you want to replace existing passwords.'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')],
            'arm_id' => ['nullable', 'integer', Rule::exists('class_arms', 'id')],
            'scope' => ['required', Rule::in(['pending_only', 'all'])],
            // Only needed when replacing every password; the controller checks it for scope "all".
            // ("accepted" would demand the box even when nothing is being replaced.)
            'confirm_reset' => ['nullable'],
        ];
    }
}
