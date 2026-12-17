@php($items = $version->media->where('slot', $slot))
@foreach ($items as $media)
    <figure class="q-media">
        <img src="{{ route('questions.media', $media) }}" alt="{{ $media->alt_text ?? '' }}" loading="lazy">
        @if ($media->alt_text)<figcaption class="muted">{{ $media->alt_text }}</figcaption>@endif
    </figure>
@endforeach
