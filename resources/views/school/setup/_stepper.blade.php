<nav aria-label="Setup steps">
    <ol class="stepper">
        @foreach ($steps as $key => $label)
            @php($state = $statuses[$key] ?? 'todo')
            <li @if ($key === $step) aria-current="step" @endif>
                <a href="{{ route('setup.show', $key) }}">
                    <span class="mark" aria-hidden="true">{{ $state === 'done' ? '✓' : ($state === 'skipped' ? '–' : $loop->iteration) }}</span>
                    <span>{{ $label }}</span>
                    <span class="sr-only">({{ $state === 'done' ? 'done' : ($state === 'skipped' ? 'skipped' : 'not done yet') }})</span>
                </a>
            </li>
        @endforeach
    </ol>
</nav>

@if ($errors->any())
    <div class="alert alert--bad" role="alert">
        <i data-lucide="circle-alert" class="icon" aria-hidden="true"></i>
        <div>
            <strong>Please fix the following:</strong>
            <ul style="margin: 0.25rem 0 0; padding-left: 1.25rem">
                @foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        </div>
    </div>
@endif
