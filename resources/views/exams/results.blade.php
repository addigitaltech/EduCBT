@extends('layouts.app')

@section('title', 'Results')

@section('content')
    <div class="page-header">
        <div><h1>{{ $exam->title }}: results</h1><p>{{ $exam->subject->name }} · {{ $exam->schoolClass->name }}</p></div>
        <div class="row"><a class="btn btn-secondary" href="{{ route('exams.show', $exam) }}">Back to the examination</a><a class="btn btn-primary" href="{{ route('exams.results.export', $exam) }}"><i data-lucide="download" class="icon" aria-hidden="true"></i><span>Download</span></a></div>
    </div>
    <div class="card card--flush">
        @if ($rows->isEmpty())
            <div class="empty"><h2>No results yet</h2><p>Results appear here once students hand in their answers.</p></div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Student</th><th scope="col">Status</th><th scope="col">Objective score</th><th scope="col">Total</th><th scope="col">Percentage</th><th scope="col">Result</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $a)
                            @php($r = $a->result)
                            <tr>
                                <td data-label="Student">{{ $a->student->last_name }} {{ $a->student->first_name }}<span class="sub">{{ $a->student->admission_no }}</span></td>
                                <td data-label="Status">{{ ['submitted' => 'Handed in', 'auto_submitted' => 'Handed in (time up)', 'ended_by_officer' => 'Ended by officer', 'void' => 'Voided'][$a->status] ?? $a->status }}<span class="sub">{{ $a->marking_status === 'complete' ? 'Marked' : ucfirst(str_replace('_', ' ', $a->marking_status)) }}</span></td>
                                <td data-label="Objective score">{{ $r ? rtrim(rtrim((string) $r->objective_score, '0'), '.') ?: '0' : '—' }}</td>
                                <td data-label="Total">{{ $r?->total_score !== null ? rtrim(rtrim((string) $r->total_score, '0'), '.') ?: '0' : '—' }} / {{ rtrim(rtrim((string) $a->total_marks, '0'), '.') }}</td>
                                <td data-label="Percentage">{{ $r?->percentage !== null ? $r->percentage.'%' : '—' }}</td>
                                <td data-label="Result">@if ($a->status === 'void')<span class="badge badge--bad">Voided</span>@elseif ($r?->passed === true)<span class="badge badge--ok">Pass</span>@elseif ($r?->passed === false)<span class="badge badge--warn">Below pass mark</span>@else — @endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
