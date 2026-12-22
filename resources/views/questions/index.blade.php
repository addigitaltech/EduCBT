@extends('layouts.app')

@section('title', 'Question bank')

@section('content')
    @include('questions._head')

    <form method="GET" action="{{ route('questions.index') }}" class="card grid-2" style="margin-bottom: 1rem" role="search"
          x-data="{ subject: '{{ $filters['subject_id'] ?? '' }}' }">
        <div class="field"><label for="q">Search the question text</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></div>
        <div class="field">
            <label for="subject_id">Subject</label>
            <select id="subject_id" name="subject_id" x-model="subject">
                <option value="">All subjects</option>
                @foreach ($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="topic_id">Topic or subtopic</label>
            <select id="topic_id" name="topic_id">
                <option value="">Any</option>
                @foreach ($topics->groupBy('subject_id') as $subjectId => $group)
                    <optgroup label="{{ $subjects->firstWhere('id', $subjectId)?->name }}" x-bind:hidden="subject !== '' && subject !== '{{ $subjectId }}'" x-bind:disabled="subject !== '' && subject !== '{{ $subjectId }}'">
                        @foreach ($group as $topic)<option value="{{ $topic->id }}" @selected((string) ($filters['topic_id'] ?? '') === (string) $topic->id)>{{ $topic->path() }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                @foreach (\App\Domain\QuestionBank\Models\Question::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="difficulty">Difficulty</label>
            <select id="difficulty" name="difficulty">
                <option value="">Any</option>
                @foreach (\App\Domain\QuestionBank\Models\Question::DIFFICULTIES as $value => $label)<option value="{{ $value }}" @selected(($filters['difficulty'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="type">Type</label>
            <select id="type" name="type">
                <option value="">Any</option>
                @foreach (\App\Domain\QuestionBank\Models\Question::TYPES as $value => $label)<option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="category_id">Examination</label>
            <select id="category_id" name="category_id">
                <option value="">Any</option>
                @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="rights">Rights</label>
            <select id="rights" name="rights">
                <option value="">Any</option>
                @foreach (\App\Domain\QuestionBank\Models\Question::RIGHTS as $value => $label)<option value="{{ $value }}" @selected(($filters['rights'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @if (\App\Support\Profile\Profile::current()->isSchool())
            <div class="field">
                <label for="origin">Where from</label>
                <select id="origin" name="origin">
                    <option value="">Anywhere</option>
                    <option value="local" @selected(($filters['origin'] ?? '') === 'local')>Written in this school</option>
                    <option value="central" @selected(($filters['origin'] ?? '') === 'central')>From the central bank</option>
                </select>
            </div>
        @endif
        <div class="field"><label><input type="checkbox" name="mine" value="1" @checked(! empty($filters['mine']))> Only questions I wrote</label></div>
        <div class="row">
            <button type="submit" class="btn btn-primary"><i data-lucide="search" class="icon" aria-hidden="true"></i><span>Apply filters</span></button>
            @if ($filters !== [])<a class="btn btn-secondary" href="{{ route('questions.index') }}">Clear filters</a>@endif
            @can('questions.export')<a class="btn btn-secondary" href="{{ route('questions.export', request()->query()) }}"><i data-lucide="download" class="icon" aria-hidden="true"></i><span>Export</span></a>@endcan
        </div>
    </form>

    <div class="card card--flush">
        @if ($questions->isEmpty())
            <div class="empty">
                <h2>No questions found</h2>
                <p>{{ $filters === [] ? 'Write the first question, or ask your administrator for access to a subject.' : 'No question matches these filters. Try a different search.' }}</p>
                @can('questions.manage')<a class="btn btn-primary" href="{{ route('questions.create') }}">Write a question</a>@endcan
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Question</th><th scope="col">Subject and topic</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                        @foreach ($questions as $question)
                            <tr>
                                <td data-label="Question">
                                    <div class="q-snippet" data-math>{{ \App\Domain\QuestionBank\Support\HtmlBasic::snippet((string) $question->currentVersion?->stem) }}</div>
                                    <span class="sub">{{ \App\Domain\QuestionBank\Models\Question::DIFFICULTIES[$question->difficulty] ?? $question->difficulty }}· {{ $question->isObjective() ? 'Objective' : 'Theory' }}@if ($question->is_locked) · Central bank @endif</span>
                                </td>
                                <td data-label="Subject and topic">{{ $question->subject->name }}<span class="sub">{{ $question->topic?->path() ?? 'No topic' }}</span></td>
                                <td data-label="Status">
                                    <span class="badge {{ match ($question->status) { 'approved' => 'badge--ok', 'submitted', 'in_review', 'correction_requested' => 'badge--warn', default => 'badge--neutral' } }}">{{ $question->statusLabel() }}</span>
                                    @if ($question->published_version_no !== null && ! $question->isRightsCleared())<span class="sub">Rights not cleared</span>@endif
                                </td>
                                <td data-label="Action"><a href="{{ route('questions.show', $question) }}">Open<span class="sr-only"> question</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $questions->links('partials.pagination') }}
@endsection
