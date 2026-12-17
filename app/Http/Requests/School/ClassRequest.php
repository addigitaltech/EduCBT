<?php

namespace App\Http\Requests\School;

use App\Domain\Academics\Models\SchoolClass;
use Illuminate\Validation\Rule;

class ClassRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $class = $this->route('schoolClass');

        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail) use ($class): void {
                $query = SchoolClass::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))]);

                if ($class !== null) {
                    $query->where('id', '!=', $class->id);
                }

                if ($query->exists()) {
                    $fail('A class with this name already exists.');
                }
            }],
            'education_level_id' => ['nullable', 'integer', Rule::exists('education_levels', 'id')],
        ];
    }
}
