@extends('layouts.app')

@section('title', $exam->title)

@section('content')
    @php($tz = config('profile.display_timezone', 'UTC'))
    @php($phase = $exam->phase())
    <div class="page-header">
        <div><h1>{{ $exam->title }}</h1><p>{{ $exam->category->name }} · {{ $exam->subject->name }} · {{ $exam->schoolClass->name }} · {{ $exam->duration_minutes }} minutes</p></div>
        <div class="row">
            @can('exams.results')<a class="btn btn-secondary" href="{{ route('exams.results', $exam) }}">Results</a>@endcan
            @can('exams.monitor')
                @if ($exam->status === 'published')
                    <form method="POST" action="{{ route('exams.end', $exam) }}" onsubmit="return confirm('End this examination for everyone? Attempts in progress will be handed in.')">@csrf<button type="submit" class="btn btn-secondary">End examination</button></form>
                @endif
            @endcan
            @can('exams.manage')
                @if ($exam->status === 'ended')<form method="POST" action="{{ route('exams.archive', $exam) }}">@csrf<button type="submit" class="btn btn-secondary">Archive</button></form>@endif
            @endcan
        </div>
    </div>
    @include('exams._errors')

    <div class="stack-lg">
        <section class="card">
            <span class="badge {{ match ($phase) { 'ongoing' => 'badge--ok', 'upcoming' => 'badge--warn', default => 'badge--neutral' } }}">{{ ucfirst($phase) }}</span>
            <span class="muted">{{ $exam->opens_at ? 'Opens '.$exam->opens_at->timezone($tz)->format('j M Y, H:i') : 'Opens any time' }}{{ $exam->closes_at ? ', closes '.$exam->closes_at->timezone($tz)->format('j M Y, H:i') : '' }} · {{ $questionCount }} {{ $exam->selection_method === 'manual' ? 'questions' : 'questions in the pool' }}</span>
            <dl class="facts" style="margin-top: 0.75rem">
                <div><dt>Assigned</dt><dd>{{ $counts['assigned'] }}</dd></div>
                <div><dt>Not started</dt><dd>{{ $counts['not_started'] }}</dd></div>
                <div><dt>In progress</dt><dd>{{ $counts['in_progress'] }}</dd></div>
                <div><dt>Handed in</dt><dd>{{ $counts['submitted'] }}</dd></div>
                @if ($counts['void'])<div><dt>Voided</dt><dd>{{ $counts['void'] }}</dd></div>@endif
            </dl>
            @if ($exam->status === 'published')<p class="muted"><a href="{{ route('exams.show', $exam) }}">Refresh</a> to see the latest. This page updates itself every 30 seconds.</p>@endif
        </section>

        <section class="card card--flush">
            <h2 style="padding: 1rem 1rem 0">Students</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col">Status</th><th scope="col">Progress</th>@can('exams.monitor')<th scope="col">Actions</th>@endcan</tr></thead>
                    <tbody>
                        @foreach ($assignments as $a)
                            @php($t = $a->attempt)
                            <tr>
                                <td data-label="Student">{{ $a->student->last_name }} {{ $a->student->first_name }}<span class="sub">{{ $a->student->admission_no }}@if ($a->time_extension_minutes) · +{{ $a->time_extension_minutes }} min @endif @if ($a->source === 'added_later') · added later @endif</span></td>
                                <td data-label="Class">{{ $a->enrolment?->schoolClass?->name }} {{ $a->enrolment?->arm?->name }}</td>
                                <td data-label="Status">
                                    @if ($t === null)<span class="badge badge--neutral">Not started</span>
                                    @elseif ($t->status === 'in_progress')<span class="badge badge--ok">In progress</span><span class="sub">{{ $t->remainingSeconds() > 0 ? floor($t->remainingSeconds() / 60).' min left' : 'time up' }}</span>
                                    @elseif ($t->status === 'void')<span class="badge badge--bad">Voided</span>
                                    @else<span class="badge badge--warn">{{ ['submitted' => 'Handed in', 'auto_submitted' => 'Handed in (time up)', 'ended_by_officer' => 'Ended by officer'][$t->status] ?? $t->status }}</span>@endif
                                </td>
                                <td data-label="Progress">
                                    @if ($t)
                                        {{ $t->answers()->where(fn ($q) => $q->whereNotNull('selected_option_uuid')->orWhereNotNull('answer_text'))->count() }} / {{ $t->question_count }} answered
                                        <span class="sub">last saved {{ $t->last_saved_at?->diffForHumans() ?? 'never' }}</span>
                                    @else — @endif
                                </td>
                                @can('exams.monitor')
                                    <td data-label="Actions">
                                        @if ($exam->status === 'published')
                                            <form method="POST" action="{{ route('exams.extend', [$exam, $a]) }}" class="inline-form">@csrf
                                                <input type="number" name="minutes" min="1" max="240" value="10" aria-label="Extra minutes for {{ $a->student->first_name }}" style="max-width: 5rem">
                                                <button type="submit" class="btn btn-secondary">Give extra time</button>
                                            </form>
                                        @endif
                                        @if ($t && $t->status === 'in_progress')
                                            <form method="POST" action="{{ route('exams.attempts.end', [$exam, $t]) }}" style="display: inline" onsubmit="return confirm('End this student\'s attempt and hand it in?')">@csrf<button type="submit" class="btn btn-secondary">End attempt</button></form>
                                        @endif
                                        @if ($t && $t->status !== 'void')
                                            <details class="panel" style="display: inline-block"><summary>Void</summary>
                                                <form method="POST" action="{{ route('exams.attempts.void', [$exam, $t]) }}" class="panel__body stack" style="min-width: 16rem">@csrf
                                                    <div class="field"><label for="void-{{ $t->id }}">Why is it voided?</label><input id="void-{{ $t->id }}" type="text" name="reason" required maxlength="500"></div>
                                                    <button type="submit" class="btn btn-secondary">Void this attempt</button>
                                                </form>
                                            </details>
                                        @endif
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @can('exams.monitor')
            @if ($exam->status === 'published' && $students->isNotEmpty())
                <section class="card">
                    <h2>Add a student</h2>
                    <form method="POST" action="{{ route('exams.candidates.add', $exam) }}" class="inline-form">@csrf
                        <div class="field"><label for="add-student">Student</label>
                            <select id="add-student" name="student_id" required><option value="">Choose</option>@foreach ($students as $s)<option value="{{ $s->id }}">{{ $s->last_name }} {{ $s->first_name }} ({{ $s->admission_no }})</option>@endforeach</select>
                        </div>
                        <button type="submit" class="btn btn-secondary">Add student</button>
                    </form>
                </section>
            @endif
        @endcan
    </div>

    @if ($exam->status === 'published')
        <script>
            // Refresh every 30 seconds, but never while someone is typing or has a menu open.
            setTimeout(function tick() {
                if (document.querySelector('details[open]') || ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) { return setTimeout(tick, 10000); }
                location.reload();
            }, 30000);
        </script>
    @endif
@endsection
