@extends('layouts.app')

@section('title', $exam ? 'Examination details' : 'New examination')

@section('content')
    @php
        $f = fn (string $key, $fallback = null) => old($key, $exam?->{$key} ?? $fallback);
        $local = fn ($dt) => $dt ? $dt->copy()->timezone(config('profile.display_timezone', 'UTC'))->format('Y-m-d\TH:i') : null;
    @endphp
    <div class="page-header"><div><h1>{{ $exam ? $exam->title : 'New examination' }}</h1><p>Step 1 of 4: the basics.</p></div></div>
    @include('exams._steps', ['exam' => $exam])

    <form method="POST" action="{{ $exam ? route('exams.update', $exam) : route('exams.store') }}" class="stack-lg" style="max-width: 48rem">
        @csrf
        @if ($exam) @method('PUT') @endif

        <section class="card stack">
            <h2>What and for whom</h2>
            <x-field name="title" label="Title" :value="$f('title')" required hint="For example Mathematics, Second Term Examination." />
            <div class="grid-2">
                <div class="field"><label for="category_id">Examination category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Choose</option>
                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $f('category_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    @if ($categories->isEmpty())<p class="hint">Add examination categories under Question bank, Topics and categories first.</p>@endif
                </div>
                <div class="field"><label for="subject_id">Subject</label>
                    <select id="subject_id" name="subject_id" required>
                        <option value="">Choose</option>
                        @foreach ($subjects as $s)<option value="{{ $s->id }}" @selected((string) $f('subject_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field"><label for="class_id">Class</label>
                    <select id="class_id" name="class_id" required>
                        <option value="">Choose</option>
                        @foreach ($classes as $c)<option value="{{ $c->id }}" @selected((string) $f('class_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field"><label for="session_id">Session</label>
                    <select id="session_id" name="session_id" required>
                        @foreach ($sessions as $s)<option value="{{ $s->id }}" @selected((string) $f('session_id', $activeSession?->id) === (string) $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field"><label for="term_id">Term</label>
                    <select id="term_id" name="term_id" required>
                        @foreach ($terms as $t)<option value="{{ $t->id }}" @selected((string) $f('term_id', $activeTerm?->id) === (string) $t->id)>{{ $t->name }} ({{ $t->session->name ?? '' }})</option>@endforeach
                    </select>
                </div>
                <div class="field"><label for="selection_method">How are the questions chosen?</label>
                    <select id="selection_method" name="selection_method" required>
                        @foreach (\App\Domain\Exams\Models\Examination::METHODS as $value => $label)<option value="{{ $value }}" @selected($f('selection_method', 'manual') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field"><label for="instructions">Instructions for students (optional)</label><textarea id="instructions" name="instructions" rows="4" maxlength="5000">{{ $f('instructions') }}</textarea></div>
        </section>

        <section class="card stack">
            <h2>Time</h2>
            <div class="grid-2">
                <x-field name="duration_minutes" label="Duration (minutes)" type="number" :value="$f('duration_minutes', 60)" required />
                <x-field name="pass_mark" label="Pass mark (%)" type="number" :value="$f('pass_mark') !== null ? rtrim(rtrim((string) $f('pass_mark'), '0'), '.') : null" hint="Optional." />
                <div class="field"><label for="opens_at">Opens (optional)</label><input id="opens_at" type="datetime-local" name="opens_at" value="{{ old('opens_at', $local($exam?->opens_at)) }}"></div>
                <div class="field"><label for="closes_at">Closes (optional)</label><input id="closes_at" type="datetime-local" name="closes_at" value="{{ old('closes_at', $local($exam?->closes_at)) }}"></div>
            </div>
            <label><input type="checkbox" name="hard_close" value="1" @checked($f('hard_close', false))> Hard close: a student who starts late still has to finish by the closing time</label>
            <label><input type="checkbox" name="auto_submit_on_expiry" value="1" @checked($f('auto_submit_on_expiry', true))> Hand in automatically when time runs out</label>
            <p class="hint">Times are in {{ config('profile.display_timezone', 'UTC') }}.</p>
        </section>

        <section class="card stack">
            <h2>Rules for students</h2>
            <label><input type="checkbox" name="randomize_questions" value="1" @checked($f('randomize_questions', false))> Show the questions in a different order to each student</label>
            <label><input type="checkbox" name="randomize_options" value="1" @checked($f('randomize_options', false))> Show the options in a different order to each student</label>
            <div class="field"><label for="feedback_policy">After the exam, students see</label>
                <select id="feedback_policy" name="feedback_policy" required>
                    @foreach (\App\Domain\Exams\Models\Examination::FEEDBACK as $value => $label)<option value="{{ $value }}" @selected($f('feedback_policy', 'none') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <x-field name="access_code" label="Access code (optional)" :hint="$exam?->access_code_hash ? 'A code is set. Type a new one to replace it.' : 'Students must type this to start.'" />
            @if ($exam?->access_code_hash)<label><input type="checkbox" name="clear_access_code" value="1"> Remove the access code</label>@endif
        </section>

        <div class="row">
            <button type="submit" class="btn btn-primary">{{ $exam ? 'Save and continue' : 'Save as a draft and continue' }}</button>
            @if ($exam)<a class="btn btn-secondary" href="{{ route('exams.setup', [$exam, 'questions']) }}">Skip to questions</a>@endif
        </div>
    </form>
@endsection
