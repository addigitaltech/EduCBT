<?php

namespace App\Http\Requests\School;

use Illuminate\Foundation\Http\FormRequest;

/** Base for school forms: the person must hold the named permission. */
abstract class PermissionedRequest extends FormRequest
{
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        return $this->user()?->can($this->permission()) ?? false;
    }
}
