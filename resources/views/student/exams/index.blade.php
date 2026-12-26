@extends('layouts.app')

@section('title', 'My exams')

@section('content')
    @php($tz = config('profile.display_timezone', 'UTC'))
    <div class="page-header"><div><h1>My exams{{ $student ? ', '.$student->first_name : '' }}</h1><p>Your examinations appear here when your school schedules them.</p></div></div>
    @include('exams._errors')

    @forelse ($assignments as $a)
        @php($exam = $a->exam)
        @php($attempt = $a->attempt)
        <div class="card stack" style="max-width: 40rem; margin-bottom: 1rem">
            <div class="row" style="justify-content: space-between; flex-wrap: wrap; gap: 0.5rem">
                <div><strong>{{ $exam->title }}</strong><div class="muted">{{ $exam->subject->name }} · {{ $exam->duration_minutes }} minutes</div></div>
                @if ($attempt?->status === 'in_progress')<span class="badge badge--ok">In progress</span>
                @elseif ($attempt && $attempt->status !== 'void')<span class="badge badge--neutral">Handed in</span>
                @elseif ($exam->isOpenForStarting())<span class="badge badge--ok">Open now</span>
                @elseif ($exam->opens_at && now()->lt($exam->opens_at))<span class="badge badge--warn">Upcoming</span>
                @else<span class="badge badge--neutral">Closed</span>@endif
            </div>
            @if ($exam->opens_at)<p class="muted">Opens {{ $exam->opens_at->timezone($tz)->format('j M Y, H:i') }}{{ $exam->closes_at ? ' and closes '.$exam->closes_at->timezone($tz)->format('j M Y, H:i') : '' }}.</p>@endif
            <div class="row">
                @if ($attempt?->status === 'in_progress')<a class="btn btn-primary" href="{{ route('student.attempts.take', $attempt) }}">Continue the exam</a>
                @elseif ($attempt && $attempt->status !== 'void')<a class="btn btn-secondary" href="{{ route('student.attempts.complete', $attempt) }}">See what was handed in</a>
                @elseif ($exam->isOpenForStarting())<a class="btn btn-primary" href="{{ route('student.exams.show', $exam) }}">Read the instructions and start</a>
                @else<a class="btn btn-secondary" href="{{ route('student.exams.show', $exam) }}">Details</a>@endif
            </div>
        </div>
    @empty
        <div class="card" style="max-width: 36rem"><p>You have no examinations right now. When your school assigns you one, it will show here.</p></div>
    @endforelse
@endsection
