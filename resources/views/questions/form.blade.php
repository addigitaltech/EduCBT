@extends('layouts.app')

@section('title', $question ? 'Edit question' : 'Write a question')

@section('content')
    @php
        $editing = $question !== null;
        $H = \App\Domain\QuestionBank\Support\HtmlBasic::class;
        $Q = \App\Domain\QuestionBank\Models\Question::class;
        $val = fn (string $key, $fallback = null) => old($key, $editing ? $fallback : ($defaults[$key] ?? $fallback));
        $existingOptions = $editing ? $version->options->mapWithKeys(fn ($o) => [$o->position => $H::toText($o->content)])->all() : [];
        $correctLetter = old('correct', $editing ? $version?->correctLetter() : null);
        $frozen = $editing && ! $version->isDraft();
        $mappingRows = old('mappings', $editing ? $question->mappings->map(fn ($m) => ['category_id' => $m->category_id, 'exam_year' => $m->exam_year, 'paper_reference' => $m->paper_reference])->all() : []);
    @endphp

    @include('questions._head')

    @if ($frozen)
        <p class="alert alert--info" role="note"><i data-lucide="info" class="icon" aria-hidden="true"></i><span>The current version is frozen. Saving here creates a new version, and the approved version stays in use until the new one is approved.</span></p>
    @endif

    <form method="POST" enctype="multipart/form-data" class="stack-lg" style="max-width: 52rem"
          action="{{ $editing ? route('questions.update', $question) : route('questions.store') }}"
          x-data="{ subject: '{{ $val('subject_id', $question?->subject_id) }}', type: '{{ $val('question_type', $question?->question_type) }}' }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card stack">
            <h2>1. The question</h2>
            <div class="grid-2">
                <div class="field">
                    <label for="question_type">Type</label>
                    <select id="question_type" name="question_type" x-model="type" required>
                        @foreach ($Q::TYPES as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                    </select>
                </div>
                <x-field name="max_marks" label="Marks" type="number" :value="$val('max_marks', $version?->max_marks ? rtrim(rtrim((string) $version->max_marks, '0'), '.') : '1')" hint="For example 1, or 5 for a theory question." />
            </div>
            <div class="field">
                <label for="stem">Question text</label>
                <textarea id="stem" name="stem" rows="4" required maxlength="5000" aria-describedby="stem-hint">{{ $val('stem', $version ? $H::toText($version->stem) : null) }}</textarea>
                <p class="hint" id="stem-hint">Plain text. A blank line starts a new paragraph. Write formulas between dollar signs, for example <code>$x^2 + 3x = 0$</code>. They work without an internet connection.</p>
                @error('stem')<p class="error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="q-preview" aria-live="polite"><span class="muted">Preview</span><div class="q-text" data-preview-for="stem"></div></div>

            <div class="field">
                <label for="stem_images">Pictures (optional, up to 3)</label>
                <input id="stem_images" type="file" name="stem_images[]" accept="image/png,image/jpeg,image/webp" multiple>
                <p class="hint">PNG, JPEG or WebP, up to 2 MB each. Describe each picture for people who cannot see it.</p>
                @for ($i = 0; $i < 3; $i++)
                    <input type="text" name="stem_alt[{{ $i }}]" value="{{ old('stem_alt.'.$i) }}" placeholder="Description of picture {{ $i + 1 }}" maxlength="255" aria-label="Description of picture {{ $i + 1 }}" style="margin-top: 0.375rem">
                @endfor
                @error('stem_images.*')<p class="error" role="alert">{{ $message }}</p>@enderror
            </div>

            @if ($editing && $version->media->where('role', 'stem')->isNotEmpty())
                <div class="field">
                    <span class="label-like">Pictures on this question</span>
                    @foreach ($version->media->where('role', 'stem') as $media)
                        <label class="q-media-edit"><input type="checkbox" name="remove_media[]" value="{{ $media->id }}"> Remove <img src="{{ route('questions.media', $media) }}" alt="{{ $media->alt_text ?? 'Picture without a description' }}" loading="lazy"></label>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="card stack" x-show="type === 'objective'">
            <h2>2. The options and the correct answer</h2>
            <p class="hint">Fill the options from the top. Use at least two, up to six. Choose the correct one.</p>
            @for ($i = 0; $i < 6; $i++)
                @php($letter = chr(65 + $i))
                <div class="q-option-edit">
                    <div class="row" style="align-items: center; gap: 0.5rem">
                        <input type="radio" id="correct-{{ $letter }}" name="correct" value="{{ $letter }}" @checked($correctLetter === $letter) aria-label="Option {{ $letter }} is correct">
                        <label for="opt-{{ $i }}" style="flex: 1"><span class="q-label">{{ $letter }}</span> Option {{ $letter }}@if ($i >= 2) <span class="optional">(optional)</span>@endif</label>
                    </div>
                    <textarea id="opt-{{ $i }}" name="options[{{ $i }}]" rows="2" maxlength="1000">{{ old('options.'.$i, $existingOptions[$i + 1] ?? '') }}</textarea>
                    <div class="q-text q-preview-small" data-preview-for="opt-{{ $i }}"></div>
                    <input type="file" name="option_images[{{ $i }}]" accept="image/png,image/jpeg,image/webp" aria-label="Picture for option {{ $letter }}">
                    <input type="text" name="option_alt[{{ $i }}]" value="{{ old('option_alt.'.$i) }}" placeholder="Description of the picture for option {{ $letter }}" maxlength="255" aria-label="Description of the picture for option {{ $letter }}">
                    @if ($editing)
                        @foreach ($version->media->where('role', 'option')->filter(fn ($m) => $version->options->firstWhere('id', $m->option_id)?->position === $i + 1) as $media)
                            <label class="q-media-edit"><input type="checkbox" name="remove_media[]" value="{{ $media->id }}"> Remove current picture <img src="{{ route('questions.media', $media) }}" alt="{{ $media->alt_text ?? 'Picture without a description' }}" loading="lazy"></label>
                        @endforeach
                    @endif
                </div>
            @endfor
            @error('correct')<p class="error" role="alert">{{ $message }}</p>@enderror
            @error('options')<p class="error" role="alert">{{ $message }}</p>@enderror
        </section>

        <section class="card stack" x-show="type === 'theory'">
            <h2>2. The expected answer</h2>
            <div class="field">
                <label for="expected_answer">Expected answer (optional)</label>
                <textarea id="expected_answer" name="expected_answer" rows="4" maxlength="5000">{{ $val('expected_answer', $version?->answer?->expected_answer) }}</textarea>
                <p class="hint">Only staff see this. It helps the person marking the answer.</p>
            </div>
        </section>

        <section class="card stack">
            <h2>3. Explanation (optional)</h2>
            <div class="field">
                <label for="explanation">Explanation</label>
                <textarea id="explanation" name="explanation" rows="3" maxlength="3000">{{ $val('explanation', $version?->explanation?->explanation ? $H::toText($version->explanation->explanation) : null) }}</textarea>
                <p class="hint">Shown with the answer after an examination, when your school allows it.</p>
            </div>
            <div class="field">
                <label for="marking_guide">Marking guide</label>
                <textarea id="marking_guide" name="marking_guide" rows="2" maxlength="3000">{{ $val('marking_guide', $version?->explanation?->marking_guide) }}</textarea>
                <p class="hint">Only staff see this.</p>
            </div>
            @if ($editing)
                <x-field name="change_note" label="What changed in this version" :value="$val('change_note', null)" />
            @endif
        </section>

        <section class="card stack">
            <h2>4. Where it belongs</h2>
            <div class="grid-2">
                <div class="field">
                    <label for="subject_id">Subject</label>
                    <select id="subject_id" name="subject_id" required x-model="subject">
                        <option value="">Choose a subject</option>
                        @foreach ($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach
                    </select>
                    @error('subject_id')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @if ($subjects->isEmpty())<p class="hint">No subjects are available to you yet. Ask your administrator to assign you a subject.</p>@endif
                </div>
                <div class="field">
                    <label for="topic_id">Topic or subtopic (optional)</label>
                    <select id="topic_id" name="topic_id">
                        <option value="">No topic</option>
                        @foreach ($topics->groupBy('subject_id') as $subjectId => $group)
                            <optgroup label="{{ $subjects->firstWhere('id', $subjectId)?->name }}" x-bind:hidden="subject !== '' && subject !== '{{ $subjectId }}'" x-bind:disabled="subject !== '' && subject !== '{{ $subjectId }}'">
                                @foreach ($group as $topic)<option value="{{ $topic->id }}" @selected((string) $val('topic_id', $question?->topic_id) === (string) $topic->id)>{{ $topic->path() }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('topic_id')<p class="error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="education_level_id">Education level (optional)</label>
                    <select id="education_level_id" name="education_level_id">
                        <option value="">Any level</option>
                        @foreach ($levels as $level)<option value="{{ $level->id }}" @selected((string) $val('education_level_id', $question?->education_level_id) === (string) $level->id)>{{ $level->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="difficulty">Difficulty</label>
                    <select id="difficulty" name="difficulty" required>
                        @foreach ($Q::DIFFICULTIES as $value => $text)<option value="{{ $value }}" @selected($val('difficulty', $question?->difficulty) === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
            </div>

            <div class="field">
                <span class="label-like">Past examinations (optional)</span>
                <p class="hint">If this question appeared in an examination, say which one and the year.</p>
                @for ($i = 0; $i < 3; $i++)
                    <div class="grid-2" style="margin-top: 0.375rem">
                        <select name="mappings[{{ $i }}][category_id]" aria-label="Examination {{ $i + 1 }}">
                            <option value="">No examination</option>
                            @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) ($mappingRows[$i]['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>@endforeach
                        </select>
                        <div class="row">
                            <input type="number" name="mappings[{{ $i }}][exam_year]" value="{{ $mappingRows[$i]['exam_year'] ?? '' }}" placeholder="Year" aria-label="Year {{ $i + 1 }}" style="max-width: 7rem">
                            <input type="text" name="mappings[{{ $i }}][paper_reference]" value="{{ $mappingRows[$i]['paper_reference'] ?? '' }}" placeholder="Paper or question number" maxlength="80" aria-label="Paper reference {{ $i + 1 }}">
                        </div>
                    </div>
                @endfor
            </div>
        </section>

        <section class="card stack">
            <h2>5. Where it came from</h2>
            <p class="hint">Rights decide whether a question may be shared in a release. If you are unsure, leave it as "Not yet checked".</p>
            <div class="grid-2">
                <div class="field">
                    <label for="rights_status">Rights</label>
                    <select id="rights_status" name="rights_status" required>
                        @foreach ($Q::RIGHTS as $value => $text)<option value="{{ $value }}" @selected($val('rights_status', $question?->rights_status) === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="source_type">Source</label>
                    <select id="source_type" name="source_type">
                        @foreach ($Q::SOURCE_TYPES as $value => $text)<option value="{{ $value }}" @selected($val('source_type', $question?->source_type ?? 'teacher_authored') === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
                <x-field name="source_citation" label="Source details" :value="$val('source_citation', $question?->source_citation)" hint="For example the examination name, book title or page." />
                <x-field name="source_year" label="Year" type="number" :value="$val('source_year', $question?->source_year)" />
                <x-field name="contributor_name" label="Author credit" :value="$val('contributor_name', $question?->contributor_name)" />
                <x-field name="rights_notes" label="Rights notes" :value="$val('rights_notes', $question?->rights_notes)" />
            </div>
        </section>

        <div class="row">
            <button type="submit" class="btn btn-primary"><i data-lucide="save" class="icon" aria-hidden="true"></i><span>{{ $editing ? ($frozen ? 'Save as a new version' : 'Save changes') : 'Save as draft' }}</span></button>
            <a class="btn btn-secondary" href="{{ $editing ? route('questions.show', $question) : route('questions.index') }}">Cancel</a>
        </div>
    </form>
@endsection
