<div class="stack">
    @include('questions._text', ['text' => $version->stem])
    @include('questions._media', ['version' => $version, 'slot' => 'stem'])
    <ol class="q-options" type="A">
        @foreach ($version->options as $option)
            @php($correct = $version->correctLabel() === $option->label)
            <li class="{{ $correct ? 'is-correct' : '' }}">
                <span class="q-label" aria-hidden="true">{{ $option->label }}</span>
                <div>
                    @include('questions._text', ['text' => $option->body])
                    @include('questions._media', ['version' => $version, 'slot' => 'option:'.$option->label])
                    @if ($correct)<span class="badge badge--ok">Correct answer</span>@endif
                </div>
            </li>
        @endforeach
    </ol>
    @if ($version->explanation)
        <div><strong>Explanation</strong>@include('questions._text', ['text' => $version->explanation])</div>
    @endif
</div>
