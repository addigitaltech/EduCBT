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
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'education_level_id' => ['nullable', 'integer', 'exists:education_levels,id'],
            'question_type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'difficulty' => ['required', Rule::in(array_keys(Question::DIFFICULTIES))],
            'max_marks' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'rights_status' => ['required', Rule::in(array_keys(Question::RIGHTS))],
            'rights_notes' => ['nullable', 'string', 'max:2000'],
            'source_type' => ['nullable', Rule::in(array_keys(Question::SOURCE_TYPES))],
            'source_citation' => ['nullable', 'string', 'max:255'],
            'source_year' => ['nullable', 'integer', 'between:1900,2100'],
            'contributor_name' => ['nullable', 'string', 'max:160'],
            'stem' => ['required', 'string', 'max:5000'],
            'options' => ['nullable', 'array', 'max:'.Question::MAX_OPTIONS],
            'options.*' => ['nullable', 'string', 'max:1000'],
            'correct' => ['nullable', 'string', 'size:1', 'regex:/^[A-Fa-f]$/', 'required_if:question_type,objective'],
            'expected_answer' => ['nullable', 'string', 'max:5000'],
            'explanation' => ['nullable', 'string', 'max:3000'],
            'marking_guide' => ['nullable', 'string', 'max:3000'],
            'change_note' => ['nullable', 'string', 'max:255'],
            'mappings' => ['nullable', 'array', 'max:6'],
            'mappings.*.category_id' => ['nullable', 'integer', 'exists:examination_categories,id'],
            'mappings.*.exam_year' => ['nullable', 'integer', 'between:1900,2100'],
            'mappings.*.paper_reference' => ['nullable', 'string', 'max:80'],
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
            'subject_id', 'topic_id', 'education_level_id', 'question_type', 'difficulty', 'max_marks', 'rights_status', 'rights_notes',
            'source_type', 'source_citation', 'source_year', 'contributor_name', 'stem', 'options', 'correct', 'expected_answer',
            'explanation', 'marking_guide', 'change_note', 'mappings',
        ]);
    }

    /** @return list<array{role: string, position: ?int, file: \Illuminate\Http\UploadedFile, alt: ?string}> */
    public function uploads(): array
    {
        $uploads = [];

        foreach ((array) $this->file('stem_images', []) as $i => $file) {
            if ($file !== null) {
                $uploads[] = ['role' => 'stem', 'position' => null, 'file' => $file, 'alt' => $this->input('stem_alt.'.$i)];
            }
        }

        foreach ((array) $this->file('option_images', []) as $i => $file) {
            if ($file !== null && is_numeric($i) && (int) $i >= 0 && (int) $i < Question::MAX_OPTIONS) {
                $uploads[] = ['role' => 'option', 'position' => (int) $i + 1, 'file' => $file, 'alt' => $this->input('option_alt.'.$i)];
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
