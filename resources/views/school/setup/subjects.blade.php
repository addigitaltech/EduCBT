@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 4 of 7: subjects.</p></div></div>
    @include('school.setup._stepper')

    @if ($subjectCount > 0)
        <div class="card stack" style="max-width: 40rem; margin-bottom: 1rem">
            <p><span class="badge badge--ok">Done</span> {{ $subjectCount }} {{ \Illuminate\Support\Str::plural('subject', $subjectCount) }} set up.</p>
            <div class="row">
                <a class="btn btn-primary" href="{{ route('setup.show', 'staff') }}">Continue</a>
                <a class="btn btn-secondary" href="{{ route('academics.subjects') }}">Open Academics</a>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('setup.subjects.save') }}" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        <h2>{{ $subjectCount === 0 ? 'Add your subjects' : 'Add more subjects' }}</h2>
        <fieldset>
            <legend>Start from a common list <span class="optional">(optional)</span></legend>
            @foreach ($subjectSets as $key => $set)
                <label class="check">
                    <input type="checkbox" name="sets[]" value="{{ $key }}" @checked(in_array($key, (array) old('sets', []), true))>
                    <span>{{ $set['label'] }}<small>{{ collect($set['subjects'])->take(5)->join(', ') }}, ...</small></span>
                </label>
            @endforeach
        </fieldset>
        <div class="field">
            <label for="subject_names">Or type subject names, one per line <span class="optional">(optional)</span></label>
            <textarea id="subject_names" name="subject_names" rows="4">{{ old('subject_names') }}</textarea>
            @error('subject_names')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <p class="hint">You choose which subjects each class takes later, under Academics. Subjects that already exist are not added twice.</p>
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Add subjects'">Add subjects</span></button>
        </div>
    </form>
@endsection
