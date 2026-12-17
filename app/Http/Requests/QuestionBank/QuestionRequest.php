<?php

namespace App\Http\Requests\QuestionBank;

use App\Domain\QuestionBank\Actions\QuestionMediaStore;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Support\QuestionAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checks the shape of the question form. The content rules (options, answer, formulas, topic
 * belongs to subject) are enforced again in the SaveQuestion action, so no other entry point
 * can skip them.
 */
class QuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $question = $this->route('question');

        if ($user === null || ! $user->can('questions.manage')) {
            return false;
        }

        return $question instanceof Question ? app(QuestionAccess::class)->canEdit($user, $question) : true;
    }

    public function messages(): array
    {
        return [
            'subject_id.in' => 'You can only write questions for the subjects you teach.',
            'stem.required' => 'The question text is required.',
            'correct.required' => 'Choose which option is correct.',
            'stem_images.*.mimes' => 'Pictures must be PNG, JPEG or WebP images.',
            'stem_images.*.max' => 'Each picture must be smaller than 2 MB.',
            'option_images.*.mimes' => 'Pictures must be PNG, JPEG or WebP images.',
            'option_images.*.max' => 'Each picture must be smaller than 2 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $writable = app(QuestionAccess::class)->writableSubjectIds($this->user());
        $subject = ['required', 'integer', 'exists:subjects,id'];

        if ($writable !== null) {
            $subject[] = Rule::in($writable);
        }

        $image = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.(QuestionMediaStore::MAX_BYTES / 1024)];

        return [
            'subject_id' => $subject,
            'topic_id' => ['nullable', 'integer', 'exists:question_topics,id'],
            'education_level_id' => ['nullable', 'integer', 'exists:education_levels,id'],
            'difficulty' => ['required', Rule::in(array_keys(Question::DIFFICULTIES))],
            'rights_status' => ['required', Rule::in(array_keys(Question::RIGHTS))],
            'source_type' => ['nullable', Rule::in(array_keys(Question::SOURCE_TYPES))],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'source_year' => ['nullable', 'integer', 'between:1900,2100'],
            'author_name' => ['nullable', 'string', 'max:120'],
            'stem' => ['required', 'string', 'max:5000'],
            'explanation' => ['nullable', 'string', 'max:3000'],
            'options' => ['required', 'array', 'max:'.Question::MAX_OPTIONS],
            'options.*' => ['nullable', 'string', 'max:1000'],
            'correct' => ['required', 'string', 'size:1', 'regex:/^[A-Fa-f]$/'],
            'stem_images' => ['nullable', 'array', 'max:'.QuestionMediaStore::MAX_STEM_IMAGES],
            'stem_images.*' => $image,
            'stem_alt' => ['nullable', 'array'],
            'stem_alt.*' => ['nullable', 'string', 'max:255'],
            'option_images' => ['nullable', 'array', 'max:'.Question::MAX_OPTIONS],
            'option_images.*' => $image,
            'option_alt' => ['nullable', 'array'],
            'option_alt.*' => ['nullable', 'string', 'max:255'],
            'remove_media' => ['nullable', 'array'],
            'remove_media.*' => ['integer'],
        ];
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        return $this->safe()->only([
            'subject_id', 'topic_id', 'education_level_id', 'difficulty', 'rights_status', 'source_type',
            'source_reference', 'source_year', 'author_name', 'stem', 'explanation', 'options', 'correct',
        ]);
    }

    /** @return list<array{slot: string, file: \Illuminate\Http\UploadedFile, alt: ?string}> */
    public function uploads(): array
    {
        $uploads = [];

        foreach ((array) $this->file('stem_images', []) as $i => $file) {
            if ($file !== null) {
                $uploads[] = ['slot' => 'stem', 'file' => $file, 'alt' => $this->input('stem_alt.'.$i)];
            }
        }

        foreach ((array) $this->file('option_images', []) as $i => $file) {
            if ($file !== null && is_numeric($i) && (int) $i >= 0 && (int) $i < Question::MAX_OPTIONS) {
                $uploads[] = ['slot' => 'option:'.chr(65 + (int) $i), 'file' => $file, 'alt' => $this->input('option_alt.'.$i)];
            }
        }

        return $uploads;
    }

    /** @return list<int> */
    public function removals(): array
    {
        return array_map('intval', (array) $this->input('remove_media', []));
    }
}
