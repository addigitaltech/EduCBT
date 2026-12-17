@extends('layouts.app')

@section('title', 'Students')

@section('content')
    @php($user = auth()->user())
    <div class="page-header">
        <div>
            <h1>Students</h1>
            <p>{{ $user->can('students.view_all') ? 'Everyone in the school.' : 'Students in the classes you teach.' }}@if ($session) Session: {{ $session->name }}.@endif</p>
        </div>
        <div class="row">
            @can('students.manage')<a class="btn btn-primary" href="{{ route('students.create') }}"><i data-lucide="user-plus" class="icon" aria-hidden="true"></i><span>Add student</span></a>@endcan
            @can('students.import')<a class="btn btn-secondary" href="{{ route('imports.create', 'students') }}"><i data-lucide="upload" class="icon" aria-hidden="true"></i><span>Import</span></a>@endcan
            @can('students.credentials')<a class="btn btn-secondary" href="{{ route('students.credentials.form') }}"><i data-lucide="key-round" class="icon" aria-hidden="true"></i><span>Sign-in details</span></a>@endcan
            <a class="btn btn-secondary" href="{{ route('students.export', request()->query()) }}"><i data-lucide="download" class="icon" aria-hidden="true"></i><span>Export</span></a>
        </div>
    </div>

    <form method="GET" action="{{ route('students.index') }}" class="card grid-2" style="margin-bottom: 1rem" role="search">
        <div class="field"><label for="q">Search by name or admission number</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></div>
        <div class="field">
            <label for="class_id">Class</label>
            <select id="class_id" name="class_id">
                <option value="">All classes</option>
                @foreach ($classes as $class)<option value="{{ $class->id }}" @selected((int) ($filters['class_id'] ?? 0) === $class->id)>{{ $class->name }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                @foreach (\App\Domain\School\Models\Student::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="row">
            <button type="submit" class="btn btn-primary"><i data-lucide="search" class="icon" aria-hidden="true"></i><span>Apply filters</span></button>
            @if (! empty($filters['q']) || ! empty($filters['class_id']) || ! empty($filters['status']))<a class="btn btn-secondary" href="{{ route('students.index') }}">Clear filters</a>@endif
        </div>
    </form>

    <div class="card card--flush">
        @if ($students->isEmpty())
            <div class="empty">
                <h2>No students found</h2>
                <p>{{ empty($filters['q']) && empty($filters['class_id']) && empty($filters['status']) ? 'Add students one by one or import them from a file.' : 'No one matches these filters. Try a different search.' }}</p>
                @can('students.manage')<a class="btn btn-primary" href="{{ route('students.create') }}">Add student</a>@endcan
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col">Status</th><th scope="col">Sign-in</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                        @foreach ($students as $student)
                            @php($enrolment = $student->currentEnrollment)
                            <tr>
                                <td data-label="Student"><strong>{{ $student->last_name }} {{ $student->first_name }}</strong><span class="sub">{{ $student->admission_no }}</span></td>
                                <td data-label="Class">{{ $enrolment ? $enrolment->schoolClass->name.' '.$enrolment->arm->name : 'Not enrolled' }}</td>
                                <td data-label="Status"><span class="badge {{ $student->status === 'active' ? 'badge--ok' : 'badge--neutral' }}">{{ $student->statusLabel() }}</span></td>
                                <td data-label="Sign-in">{{ $student->user->status->value === 'pending' ? 'Not issued yet' : ($student->user->status->value === 'active' ? 'Ready' : 'Off') }}</td>
                                <td data-label="Action"><a href="{{ route('students.show', $student) }}">Open<span class="sr-only"> {{ $student->fullName() }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $students->links('partials.pagination') }}
@endsection
