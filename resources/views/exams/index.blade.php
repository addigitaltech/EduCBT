@extends('layouts.app')

@section('title', 'Examinations')

@section('content')
    <div class="page-header">
        <div><h1>Examinations</h1><p>Set up, run and review computer-based examinations.</p></div>
        @can('exams.manage')<a class="btn btn-primary" href="{{ route('exams.create') }}"><i data-lucide="plus" class="icon" aria-hidden="true"></i><span>New examination</span></a>@endcan
    </div>
    <nav class="tabs" aria-label="Examination lists">
        @foreach (['ongoing' => 'Ongoing', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'draft' => 'Drafts', 'archived' => 'Archived', 'all' => 'All'] as $key => $label)
            <a href="{{ route('exams.index', ['view' => $key]) }}" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @include('exams._errors')

    <div class="card card--flush">
        @if ($exams->isEmpty())
            <div class="empty"><h2>Nothing here</h2><p>No examinations in this list.</p></div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Examination</th><th scope="col">Class and subject</th><th scope="col">When</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                        @foreach ($exams as $exam)
                            @php($phase = $exam->phase())
                            <tr>
                                <td data-label="Examination">{{ $exam->title }}<span class="sub">{{ $exam->category->name }} · {{ $exam->duration_minutes }} min</span></td>
                                <td data-label="Class and subject">{{ $exam->schoolClass->name }}<span class="sub">{{ $exam->subject->name }}</span></td>
                                <td data-label="When">{{ $exam->opens_at ? $exam->opens_at->timezone(config('profile.display_timezone', 'UTC'))->format('j M Y, H:i') : 'Any time' }}@if ($exam->closes_at)<span class="sub">until {{ $exam->closes_at->timezone(config('profile.display_timezone', 'UTC'))->format('j M, H:i') }}</span>@endif</td>
                                <td data-label="Status"><span class="badge {{ match ($phase) { 'ongoing' => 'badge--ok', 'upcoming' => 'badge--warn', default => 'badge--neutral' } }}">{{ ucfirst($phase) }}</span><span class="sub">{{ $exam->assignments_count }} students · {{ $exam->attempts_count }} started</span></td>
                                <td data-label="Action"><a href="{{ $exam->isDraft() ? route('exams.setup', [$exam, 'details']) : route('exams.show', $exam) }}">{{ $exam->isDraft() ? 'Continue setup' : 'Open' }}<span class="sr-only"> {{ $exam->title }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $exams->links('partials.pagination') }}
@endsection
