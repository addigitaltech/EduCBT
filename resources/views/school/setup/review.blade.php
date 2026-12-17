@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 7 of 7: review and finish.</p></div></div>
    @include('school.setup._stepper')

    @error('setup')<div class="alert alert--bad" role="alert"><div>{{ $message }}</div></div>@enderror

    <div class="card stack" style="max-width: 40rem">
        <ul class="stack" style="list-style: none; padding: 0; margin: 0">
            @foreach ($steps as $key => $label)
                @continue($key === 'review')
                @php($state = $statuses[$key])
                <li class="row" style="justify-content: space-between">
                    <span>{{ $label }} @if (in_array($key, ['staff', 'students'], true))<span class="muted">(optional)</span>@endif</span>
                    <span class="row">
                        <span class="badge {{ $state === 'done' ? 'badge--ok' : ($state === 'skipped' ? 'badge--neutral' : 'badge--warn') }}">{{ $state === 'done' ? 'Done' : ($state === 'skipped' ? 'Skipped' : 'Not done') }}</span>
                        @if ($state === 'todo')<a href="{{ route('setup.show', $key) }}">Do this step</a>@endif
                    </span>
                </li>
            @endforeach
            <li class="row muted" style="justify-content: space-between"><span>Assessment configuration</span><span class="badge badge--neutral">Comes in a later release</span></li>
            <li class="row muted" style="justify-content: space-between"><span>Result portal connection</span><span class="badge badge--neutral">Optional, comes later</span></li>
        </ul>

        @if ($requiredComplete)
            <form method="POST" action="{{ route('setup.finish') }}">@csrf<button type="submit" class="btn btn-primary">Finish setup</button></form>
        @else
            <p class="muted">Finish the required steps (school profile, academic structure, classes, subjects) to complete setup.</p>
        @endif
    </div>
@endsection
