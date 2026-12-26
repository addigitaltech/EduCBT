@extends('layouts.app')

@section('title', 'Handed in')

@section('content')
    <div class="page-header"><div><h1>{{ $attempt->exam->title }}</h1><p>{{ $attempt->exam->subject->name }}</p></div></div>
    <section class="card stack" style="max-width: 40rem">
        <p class="alert alert--ok" role="status"><i data-lucide="check" class="icon" aria-hidden="true"></i><span>
            {{ $attempt->status === 'auto_submitted' ? 'Time ran out and your answers were handed in.' : ($attempt->status === 'ended_by_officer' ? 'Your examination was ended and your answers were handed in.' : 'Your answers have been handed in.') }}
        </span></p>

        @if ($feedback['score'])
            <p><strong>Your score:</strong> {{ rtrim(rtrim((string) $feedback['score']['score'], '0'), '.') ?: '0' }} out of {{ rtrim(rtrim((string) $feedback['score']['total'], '0'), '.') }} ({{ $feedback['score']['percentage'] }}%)@if ($feedback['score']['passed'] !== null) · {{ $feedback['score']['passed'] ? 'Pass' : 'Below the pass mark' }}@endif</p>
        @elseif ($feedback['policy'] !== 'none')
            <p class="muted">{{ in_array($feedback['marking'], ['awaiting_theory'], true) ? 'Some answers are still being marked. Your score will appear when marking is finished.' : 'Your score will appear here when marking is finished.' }}</p>
        @else
            <p class="muted">Your school will tell you about your result.</p>
        @endif

        @foreach ($feedback['answers'] as $a)
            <div class="card stack">
                <strong>Question {{ $a['position'] }}</strong>
                <div class="q-text q-html" data-math>{!! \App\Domain\QuestionBank\Support\HtmlBasic::sanitize((string) $a['stem']) !!}</div>
                @if ($a['type'] === 'objective')
                    <p>Your answer: {!! $a['your_answer'] !== null ? \App\Domain\QuestionBank\Support\HtmlBasic::sanitize($a['your_answer']) : '<em>none</em>' !!}</p>
                    <p>Correct answer: {!! \App\Domain\QuestionBank\Support\HtmlBasic::sanitize((string) $a['correct_answer']) !!}</p>
                    <span class="badge {{ $a['is_correct'] ? 'badge--ok' : 'badge--warn' }}">{{ $a['is_correct'] ? 'Correct' : 'Not correct' }}</span>
                @else
                    <p class="q-plain">Your answer: {{ $a['your_answer'] ?? 'none' }}</p>
                @endif
                @if ($a['explanation'])<div><strong>Explanation</strong><div class="q-html" data-math>{!! \App\Domain\QuestionBank\Support\HtmlBasic::sanitize($a['explanation']) !!}</div></div>@endif
            </div>
        @endforeach

        <a class="btn btn-secondary" href="{{ route('student.exams') }}">Back to my exams</a>
    </section>
@endsection
