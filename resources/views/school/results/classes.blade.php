@extends('layouts.app')

@section('title', 'Class results')

@section('content')
    <h1>Class results</h1>
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach

    @can('results.review')
        <form method="post" action="{{ route('results.compute') }}">
            @csrf
            <select name="term_id">@foreach ($terms as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            <select name="class_id">@foreach ($classes as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            <button>Compute results</button>
        </form>
    @endcan

    <ul>
        @forelse ($versions as $version)
            <li>
                {{ $classes[$version->class_id] ?? '' }} · {{ $terms[$version->term_id] ?? '' }} · version {{ $version->version_no }} ({{ $version->status }})
                @if ($version->status !== 'approved' && auth()->user()->can('results.review'))
                    <a href="{{ route('results.remarks', $version->id) }}">Ratings and remarks</a>
                @endif
                @if ($version->status === 'approved')
                    <a href="{{ route('results.cards', $version->id) }}">Report cards</a>
                @elseif (auth()->user()->can('results.approve'))
                    <form method="post" action="{{ route('results.approve', $version->id) }}">@csrf <button>Approve</button></form>
                @endif
            </li>
        @empty
            <li>No results computed yet.</li>
        @endforelse
    </ul>
    {{ $versions->links() }}
@endsection
