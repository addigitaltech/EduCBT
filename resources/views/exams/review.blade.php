@extends('layouts.app')

@section('title', 'Review and publish')

@section('content')
    <div class="page-header"><div><h1>{{ $exam->title }}</h1><p>Step 4 of 4: check everything, then publish.</p></div></div>
    @if ($exam->isDraft()) @include('exams._steps', ['exam' => $exam]) @endif

    <section class="card stack" style="max-width: 44rem">
        <dl class="facts">
            <div><dt>Examination</dt><dd>{{ $exam->category->name }} · {{ $exam->subject->name }} · {{ $exam->schoolClass->name }}</dd></div>
            <div><dt>Questions</dt><dd>{{ \App\Domain\Exams\Models\Examination::METHODS[$exam->selection_method] }}</dd></div>
            <div><dt>Duration</dt><dd>{{ $exam->duration_minutes }} minutes{{ $exam->hard_close ? ' (hard close)' : '' }}</dd></div>
            <div><dt>Window</dt><dd>{{ $exam->opens_at ? $exam->opens_at->timezone(config('profile.display_timezone', 'UTC'))->format('j M Y, H:i') : 'Any time' }} to {{ $exam->closes_at ? $exam->closes_at->timezone(config('profile.display_timezone', 'UTC'))->format('j M Y, H:i') : 'no closing time' }}</dd></div>
            <div><dt>After the exam</dt><dd>{{ \App\Domain\Exams\Models\Examination::FEEDBACK[$exam->feedback_policy] }}</dd></div>
        </dl>

        @if ($problems === [])
            <p class="alert alert--ok" role="status"><i data-lucide="check" class="icon" aria-hidden="true"></i><span>Everything is ready.</span></p>
            <p class="muted">Publishing fixes the questions and shows the examination to the chosen students. After that it cannot be edited.</p>
            @if ($exam->isDraft())
                <form method="POST" action="{{ route('exams.publish', $exam) }}">@csrf<button type="submit" class="btn btn-primary">Publish examination</button></form>
            @endif
        @else
            <div class="alert alert--warn" role="alert"><i data-lucide="triangle-alert" class="icon" aria-hidden="true"></i><div><strong>Not ready yet</strong><ul style="margin: 0.25rem 0 0; padding-left: 1.25rem">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul></div></div>
        @endif

        @if ($exam->isDraft())
            <form method="POST" action="{{ route('exams.destroy', $exam) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-secondary">Delete this draft</button></form>
        @endif
    </section>
@endsection
