@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 2 of 7: the school year and its terms.</p></div></div>
    @include('school.setup._stepper')

    @if ($session && $term)
        <div class="card stack" style="max-width: 40rem">
            <p><span class="badge badge--ok">Done</span> The current session is <strong>{{ $session->name }}</strong> and the current term is <strong>{{ $term->name }}</strong>.</p>
            <p class="muted">Change sessions and terms any time under Academics.</p>
            <div class="row">
                <a class="btn btn-primary" href="{{ route('setup.show', 'classes') }}">Continue</a>
                <a class="btn btn-secondary" href="{{ route('academics.sessions') }}">Open Academics</a>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('setup.academic.save') }}" class="card stack" style="max-width: 44rem" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <x-field name="session_name" label="Session name" required hint="For example 2026/2027." />
            <div class="grid-2">
                <x-field name="session_starts_on" label="Session starts" type="date" required />
                <x-field name="session_ends_on" label="Session ends" type="date" required />
            </div>

            <fieldset>
                <legend>Terms</legend>
                <p class="hint">Fill in as many terms as you use. Leave unused rows empty.</p>
                @php($defaults = ['First term', 'Second term', 'Third term', ''])
                @foreach (range(0, 3) as $i)
                    <div class="grid-2" style="margin-top: 0.75rem">
                        <div class="field">
                            <label for="term-name-{{ $i }}">Term {{ $i + 1 }} name</label>
                            <input id="term-name-{{ $i }}" type="text" name="terms[{{ $i }}][name]" value="{{ old('terms.'.$i.'.name', $defaults[$i]) }}">
                        </div>
                        <div class="grid-2">
                            <div class="field">
                                <label for="term-start-{{ $i }}">Starts</label>
                                <input id="term-start-{{ $i }}" type="date" name="terms[{{ $i }}][starts_on]" value="{{ old('terms.'.$i.'.starts_on') }}">
                            </div>
                            <div class="field">
                                <label for="term-end-{{ $i }}">Ends</label>
                                <input id="term-end-{{ $i }}" type="date" name="terms[{{ $i }}][ends_on]" value="{{ old('terms.'.$i.'.ends_on') }}">
                            </div>
                        </div>
                    </div>
                @endforeach
            </fieldset>

            <div class="field">
                <label for="current_term">Which term is it now?</label>
                <select id="current_term" name="current_term">
                    @foreach (range(1, 4) as $n)
                        <option value="{{ $n }}" @selected((int) old('current_term', 1) === $n)>Term {{ $n }}</option>
                    @endforeach
                </select>
                @error('current_term')<p class="error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="row">
                <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Save and continue'">Save and continue</span></button>
            </div>
        </form>
    @endif
@endsection
