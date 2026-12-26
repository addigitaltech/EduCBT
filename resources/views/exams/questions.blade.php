@extends('layouts.app')

@section('title', 'Choose questions')

@section('content')
    @php($H = \App\Domain\QuestionBank\Support\HtmlBasic::class)
    <div class="page-header"><div><h1>{{ $exam->title }}</h1><p>Step 2 of 4: the questions. {{ $exam->subject->name }}, {{ $exam->schoolClass->name }}.</p></div></div>
    @include('exams._steps', ['exam' => $exam])

    @if ($exam->selection_method === 'manual')
        <section class="card card--flush">
            <h2 style="padding: 1rem 1rem 0">Chosen questions ({{ $chosen->count() }})</h2>
            @forelse ($chosen as $row)
                <div class="list-card">
                    <div>
                        <div class="q-snippet" data-math>{{ $H::snippet((string) $row->version?->stem, 120) }}</div>
                        <span class="muted">Version {{ $row->version?->version_no }} · {{ rtrim(rtrim((string) ($row->marks_override ?? $row->version?->max_marks), '0'), '.') }} marks</span>
                    </div>
                    <div class="row">
                        <form method="POST" action="{{ route('exams.questions.marks', [$exam, $row]) }}" class="inline-form">@csrf @method('PUT')
                            <input type="number" step="0.5" min="0" name="marks_override" value="{{ $row->marks_override }}" placeholder="Marks" aria-label="Marks for this exam" style="max-width: 6rem">
                            <button type="submit" class="btn btn-secondary">Set marks</button>
                        </form>
                        <form method="POST" action="{{ route('exams.questions.remove', [$exam, $row]) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-secondary">Remove</button></form>
                    </div>
                </div>
            @empty
                <div class="empty"><p>No questions chosen yet. Tick questions below and add them.</p></div>
            @endforelse
        </section>

        <form method="GET" class="card grid-2" style="margin: 1rem 0" role="search">
            <div class="field"><label for="q">Search approved questions</label><input id="q" type="search" name="q" value="{{ request('q') }}"></div>
            <div class="field"><label for="topic_id">Topic</label>
                <select id="topic_id" name="topic_id"><option value="">Any</option>@foreach ($topics as $t)<option value="{{ $t->id }}" @selected((string) request('topic_id') === (string) $t->id)>{{ $t->path() }}</option>@endforeach</select>
            </div>
            <div class="row"><button type="submit" class="btn btn-secondary">Search</button></div>
        </form>

        <form method="POST" action="{{ route('exams.questions.add', $exam) }}" class="card card--flush">
            @csrf
            @if ($available->isEmpty())
                <div class="empty"><h2>No approved questions to add</h2><p>Questions must be approved in the question bank first.</p></div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th scope="col">Add</th><th scope="col">Question</th><th scope="col">Topic</th><th scope="col">Difficulty</th></tr></thead>
                        <tbody>
                            @foreach ($available as $q)
                                <tr>
                                    <td data-label="Add"><input type="checkbox" name="question_ids[]" value="{{ $q->id }}" aria-label="Add this question"></td>
                                    <td data-label="Question"><div class="q-snippet" data-math>{{ $H::snippet((string) $q->currentVersion?->stem, 120) }}</div></td>
                                    <td data-label="Topic">{{ $q->topic?->path() ?? '—' }}</td>
                                    <td data-label="Difficulty">{{ ucfirst($q->difficulty) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="row" style="padding: 1rem"><button type="submit" class="btn btn-primary">Add ticked questions</button></div>
            @endif
        </form>
        {{ $available->links('partials.pagination') }}
    @else
        <form method="POST" action="{{ route('exams.blueprint', $exam) }}" class="stack-lg" style="max-width: 44rem">
            @csrf
            <section class="card stack">
                <h2>How many questions?</h2>
                <x-field name="total_questions" label="Total number of questions" type="number" :value="old('total_questions', $blueprint?->total_questions)" required hint="Each student gets this many, drawn at random from the approved questions that fit." />
            </section>

            @if ($exam->selection_method === 'topic_quota')
                <section class="card stack">
                    <h2>How many from each topic?</h2>
                    <p class="hint">The counts must add up to the total. Choose a topic or its subtopics, not both.</p>
                    @php($quota = $blueprint?->topics->pluck('question_count', 'topic_id')->all() ?? [])
                    @forelse ($topics as $t)
                        <div class="field"><label for="topic-{{ $t->id }}">{{ $t->path() }}</label><input id="topic-{{ $t->id }}" type="number" min="0" name="topics[{{ $t->id }}]" value="{{ old('topics.'.$t->id, $quota[$t->id] ?? '') }}" style="max-width: 8rem"></div>
                    @empty
                        <p class="muted">This subject has no topics yet. Add them under Question bank, Topics and categories.</p>
                    @endforelse
                </section>
            @endif

            <section class="card stack">
                <h2>Difficulty mix (optional)</h2>
                <p class="hint">If you fill this in, the counts must add up to the total.</p>
                @php($mix = $blueprint?->difficulties->pluck('question_count', 'difficulty')->all() ?? [])
                <div class="grid-2">
                    @foreach (\App\Domain\QuestionBank\Models\Question::DIFFICULTIES as $key => $label)
                        <div class="field"><label for="diff-{{ $key }}">{{ $label }}</label><input id="diff-{{ $key }}" type="number" min="0" name="difficulties[{{ $key }}]" value="{{ old('difficulties.'.$key, $mix[$key] ?? '') }}"></div>
                    @endforeach
                </div>
            </section>
            <div class="row"><button type="submit" class="btn btn-primary">Save and continue</button></div>
        </form>
    @endif

    @if ($exam->selection_method === 'manual')
        <div class="row" style="margin-top: 1rem"><a class="btn btn-primary" href="{{ route('exams.setup', [$exam, 'candidates']) }}">Continue to students</a></div>
    @endif
@endsection
