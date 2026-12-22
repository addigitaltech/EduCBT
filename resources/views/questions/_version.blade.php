<div class="stack">
    <p class="muted">Version {{ $version->version_no }} · {{ ucfirst($version->status) }} · {{ rtrim(rtrim((string) $version->max_marks, '0'), '.') }} {{ \Illuminate\Support\Str::plural('mark', (float) $version->max_marks == 1.0 ? 1 : 2) }}</p>
    @include('questions._text', ['html' => $version->stem])
    @include('questions._media', ['version' => $version, 'role' => 'stem', 'optionId' => null])
    @if ($version->options->isNotEmpty())
        <ol class="q-options" type="A">
            @foreach ($version->options as $option)
                @php($correct = $version->answer?->option_id === $option->id)
                <li class="{{ $correct ? 'is-correct' : '' }}">
                    <span class="q-label" aria-hidden="true">{{ $option->letter() }}</span>
                    <div>
                        @include('questions._text', ['html' => $option->content])
                        @include('questions._media', ['version' => $version, 'role' => 'option', 'optionId' => $option->id])
                        @if ($correct)<span class="badge badge--ok">Correct answer</span>@endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($version->answer?->expected_answer)
        <div><strong>Expected answer</strong><div class="q-plain">{{ $version->answer->expected_answer }}</div></div>
    @endif
    @if ($version->explanation?->explanation)
        <div><strong>Explanation</strong>@include('questions._text', ['html' => $version->explanation->explanation])</div>
    @endif
    @if ($version->explanation?->marking_guide)
        <div><strong>Marking guide</strong><div class="q-plain">{{ $version->explanation->marking_guide }}</div></div>
    @endif
</div>
