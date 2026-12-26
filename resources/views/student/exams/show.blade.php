@extends('layouts.app')

@section('title', $exam->title)

@section('content')
    @php($tz = config('profile.display_timezone', 'UTC'))
    <div class="page-header"><div><h1>{{ $exam->title }}</h1><p>{{ $exam->subject->name }} · {{ $exam->duration_minutes }} minutes</p></div></div>
    @include('exams._errors')

    <section class="card stack" style="max-width: 40rem">
        @if ($exam->instructions)<div><strong>Instructions</strong><div class="q-plain">{{ $exam->instructions }}</div></div>@endif
        <ul>
            <li>You have {{ $exam->duration_minutes }} minutes{{ $assignment->time_extension_minutes ? ' plus '.$assignment->time_extension_minutes.' extra' : '' }}. The clock runs on the school computer system, not on your device.</li>
            <li>Your answers save automatically. If your connection drops, keep going: they will be sent when it returns.</li>
            <li>When time runs out your answers are handed in for you.</li>
            <li>Open the exam in one window only.</li>
        </ul>
        @if ($attempt?->status === 'in_progress')
            <a class="btn btn-primary" href="{{ route('student.attempts.take', $attempt) }}">Continue the exam</a>
        @elseif ($attempt)
            <p>You have already handed in this examination.</p><a class="btn btn-secondary" href="{{ route('student.attempts.complete', $attempt) }}">See what was handed in</a>
        @elseif ($exam->isOpenForStarting())
            <form method="POST" action="{{ route('student.exams.start', $exam) }}" class="stack">
                @csrf
                @if ($exam->access_code_hash)<div class="field"><label for="access_code">Access code</label><input id="access_code" type="text" name="access_code" autocomplete="off" required><p class="hint">Your teacher will give you the code.</p></div>@endif
                <button type="submit" class="btn btn-primary">Start the exam now</button>
            </form>
        @else
            <p class="alert alert--info" role="status">This examination is not open at the moment.@if ($exam->opens_at && now()->lt($exam->opens_at)) It opens {{ $exam->opens_at->timezone($tz)->format('j M Y, H:i') }}.@endif</p>
        @endif
    </section>
@endsection
