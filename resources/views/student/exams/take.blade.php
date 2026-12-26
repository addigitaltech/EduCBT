@extends('layouts.app')

@section('title', $attempt->exam->title)

@section('content')
    <div id="exam-root"
         data-state-url="{{ route('student.attempts.state', $attempt) }}"
         data-answer-url="{{ url('/student/attempts/'.$attempt->uuid.'/answers') }}"
         data-event-url="{{ route('student.attempts.event', $attempt) }}"
         data-submit-url="{{ route('student.attempts.submit', $attempt) }}"
         data-complete-url="{{ route('student.attempts.complete', $attempt) }}"
         data-attempt="{{ $attempt->uuid }}"
         data-csrf="{{ csrf_token() }}">
        <div class="exam-bar" role="banner">
            <div><strong>{{ $attempt->exam->title }}</strong></div>
            <div class="exam-bar__right">
                <span id="exam-save" class="muted" role="status" aria-live="polite">Loading…</span>
                <span id="exam-timer" class="exam-timer" aria-live="off">--:--</span>
            </div>
        </div>
        <div id="exam-banner" class="alert alert--warn" role="alert" hidden></div>
        <noscript><p class="alert alert--bad">This examination needs JavaScript. Please use the school's exam computer or ask your teacher.</p></noscript>
        <div class="exam-layout">
            <nav id="exam-nav" class="exam-nav" aria-label="Questions"></nav>
            <main id="exam-question" class="exam-question" tabindex="-1"><p class="muted">Loading your questions…</p></main>
        </div>
        <div class="exam-footer">
            <button type="button" id="exam-prev" class="btn btn-secondary">Previous</button>
            <button type="button" id="exam-flag" class="btn btn-secondary" aria-pressed="false">Flag for review</button>
            <button type="button" id="exam-next" class="btn btn-secondary">Next</button>
            <button type="button" id="exam-submit" class="btn btn-primary">Hand in</button>
        </div>
    </div>
@endsection
