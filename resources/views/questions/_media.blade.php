@php($items = $version->media->filter(fn ($m) => $m->role === $role && ($optionId === null ? $m->option_id === null : $m->option_id === $optionId)))
@foreach ($items as $media)
    <figure class="q-media">
        <img src="{{ route('questions.media', $media) }}" alt="{{ $media->alt_text ?? '' }}" loading="lazy">
        @if ($media->alt_text)<figcaption class="muted">{{ $media->alt_text }}</figcaption>@endif
    </figure>
@endforeach
