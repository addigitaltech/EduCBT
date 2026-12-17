@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 3 of 7: classes and arms.</p></div></div>
    @include('school.setup._stepper')

    @if ($classes->isNotEmpty())
        <div class="card stack" style="max-width: 40rem; margin-bottom: 1rem">
            <p><span class="badge badge--ok">Done</span> {{ $classes->count() }} {{ \Illuminate\Support\Str::plural('class', $classes->count()) }} set up: {{ $classes->pluck('name')->take(8)->join(', ') }}{{ $classes->count() > 8 ? '...' : '' }}.</p>
            <p class="muted">Every class starts with one arm called A. Edit arms under Academics.</p>
            <div class="row">
                <a class="btn btn-primary" href="{{ route('setup.show', 'subjects') }}">Continue</a>
                <a class="btn btn-secondary" href="{{ route('academics.classes') }}">Open Academics</a>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('setup.classes.save') }}" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        <h2>{{ $classes->isEmpty() ? 'Add your classes' : 'Add more classes' }}</h2>
        <div class="field">
            <label for="preset">Start from a common structure <span class="optional">(optional)</span></label>
            <select id="preset" name="preset">
                <option value="">None, I will type my own</option>
                @foreach ($classPresets as $key => $preset)
                    <option value="{{ $key }}" @selected(old('preset') === $key)>{{ $preset['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="class_names">Or type class names, one per line <span class="optional">(optional)</span></label>
            <textarea id="class_names" name="class_names" rows="4">{{ old('class_names') }}</textarea>
            @error('class_names')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <x-field name="arm_names" label="Arm names for these new classes" hint="Separate with commas, for example A, B, C. Leave empty to use a single arm called A." :value="null" />
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Add classes'">Add classes</span></button>
        </div>
    </form>
@endsection
