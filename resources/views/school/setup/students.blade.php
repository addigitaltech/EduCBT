@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 6 of 7: students. This step is optional: you can do it later.</p></div></div>
    @include('school.setup._stepper')

    <div class="card stack" style="max-width: 40rem">
        @if ($studentCount > 0)
            <p><span class="badge badge--ok">Done</span> {{ $studentCount }} {{ \Illuminate\Support\Str::plural('student', $studentCount) }} added so far.</p>
        @else
            <p>Nobody has been added yet.</p>
        @endif
        <div class="row">
            <a class="btn btn-primary" href="{{ route('students.create') }}">Add a student</a>
            <a class="btn btn-secondary" href="{{ route('imports.create', 'students') }}">Import from a file</a>
        </div>
        <div class="row">
            <a class="btn btn-secondary" href="{{ route('setup.show', 'review') }}">Continue</a>
            @if ($studentCount === 0)
                <form method="POST" action="{{ route('setup.skip', 'students') }}">@csrf<button type="submit" class="btn btn-secondary">Skip for now</button></form>
            @endif
        </div>
    </div>
@endsection
