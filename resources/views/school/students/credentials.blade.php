@extends('layouts.app')

@section('title', 'Student sign-in details')

@section('content')
    <div class="page-header"><div><h1>Student sign-in details</h1><p>Create sign-in details for a whole class and print them as slips.</p></div></div>

    @if ($errors->any())
        <div class="alert alert--bad" role="alert"><div>@foreach (array_unique($errors->all()) as $m)<p>{{ $m }}</p>@endforeach</div></div>
    @endif

    <form method="POST" action="{{ route('students.credentials.issue') }}" class="card stack" style="max-width: 40rem" x-data="{ scope: '{{ old('scope', 'pending_only') }}', busy: false }" @submit="busy = true">
        @csrf
        <div class="field">
            <label for="class_id">Class</label>
            <select id="class_id" name="class_id" required>
                <option value="">Choose a class...</option>
                @foreach ($classes as $class)<option value="{{ $class->id }}" @selected((int) old('class_id') === $class->id)>{{ $class->name }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="arm_id">Arm <span class="optional">(optional)</span></label>
            <select id="arm_id" name="arm_id">
                <option value="">All arms</option>
                @foreach ($classes as $class)
                    <optgroup label="{{ $class->name }}">@foreach ($class->arms as $arm)<option value="{{ $arm->id }}" @selected((int) old('arm_id') === $arm->id)>{{ $class->name }} {{ $arm->name }}</option>@endforeach</optgroup>
                @endforeach
            </select>
        </div>

        <fieldset>
            <legend>Who should get new details?</legend>
            <label class="check"><input type="radio" name="scope" value="pending_only" x-model="scope"><span>Only students who have none yet<small>Safe: nobody's existing password changes.</small></span></label>
            <label class="check"><input type="radio" name="scope" value="all" x-model="scope"><span>Replace all passwords in this class<small>Every student's current password stops working.</small></span></label>
        </fieldset>

        <label class="check" x-show="scope === 'all'" x-cloak>
            <input type="checkbox" name="confirm_reset" value="1">
            <span>I understand that existing passwords will stop working.</span>
        </label>

        <div class="alert alert--info"><i data-lucide="info" class="icon" aria-hidden="true"></i><div>The passwords are shown once on the next page, ready to print. They are not stored. If you lose them, issue new ones.</div></div>

        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Working...' : 'Create sign-in details'">Create sign-in details</span></button>
            <a class="btn btn-secondary" href="{{ route('students.index') }}">Cancel</a>
        </div>
    </form>
@endsection
