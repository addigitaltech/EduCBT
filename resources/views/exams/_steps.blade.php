<nav class="tabs" aria-label="Examination setup steps">
    @foreach ($steps as $key => $label)
        @if ($exam)
            <a href="{{ route('exams.setup', [$exam, $key]) }}" @if ($step === $key) aria-current="page" @endif>{{ $loop->iteration }}. {{ $label }}</a>
        @else
            <a href="{{ route('exams.create') }}" @if ($step === $key) aria-current="page" @endif>{{ $loop->iteration }}. {{ $label }}</a>
        @endif
    @endforeach
</nav>
@include('exams._errors')
