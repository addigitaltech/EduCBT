@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 5 of 7: staff accounts. This step is optional: you can do it later.</p></div></div>
    @include('school.setup._stepper')

    <div class="card stack" style="max-width: 40rem">
        @if ($staffCount > 0)
            <p><span class="badge badge--ok">Done</span> {{ $staffCount }} {{ \Illuminate\Support\Str::plural('staff member', $staffCount) }} added so far.</p>
        @else
            <p>Nobody has been added yet.</p>
        @endif
        <div class="row">
            <a class="btn btn-primary" href="{{ route('staff.create') }}">Add staff</a>
            <a class="btn btn-secondary" href="{{ route('imports.create', 'staff') }}">Import from a file</a>
        </div>
        <div class="row">
            <a class="btn btn-secondary" href="{{ route('setup.show', 'students') }}">Continue</a>
            @if ($staffCount === 0)
                <form method="POST" action="{{ route('setup.skip', 'staff') }}">@csrf<button type="submit" class="btn btn-secondary">Skip for now</button></form>
            @endif
        </div>
    </div>
@endsection
