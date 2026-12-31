@extends('layouts.app')

@section('title', 'Score sheets')

@section('content')
    <h1>Score sheets</h1>
    <p><a href="{{ route('results.classes') }}">Class results and report cards</a></p>
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach

    @can('results.review')
        <form method="post" action="{{ route('results.components.store') }}">
            @csrf
            <input name="code" placeholder="Code (ca1)" required>
            <input name="name" placeholder="Component name" required>
            <input name="max_mark" type="number" placeholder="Max mark" required>
            <button>Add component</button>
        </form>
        <form method="post" action="{{ route('results.sheets.store') }}">
            @csrf
            @foreach ($lists as $field => $options)
                <select name="{{ $field }}" required>
                    <option value="">Choose {{ str_replace('_id', '', $field) }}</option>
                    @foreach ($options as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                </select>
            @endforeach
            <button>Open sheet</button>
        </form>
    @endcan

    <ul>
        @forelse ($sheets as $sheet)
            <li><a href="{{ route('results.sheets.show', $sheet->id) }}">{{ $sheet->class }} · {{ $sheet->subject }} · {{ $sheet->component }} · {{ $sheet->term }}</a> ({{ $sheet->status }})</li>
        @empty
            <li>No score sheets yet.</li>
        @endforelse
    </ul>
    {{ $sheets->links() }}
@endsection
