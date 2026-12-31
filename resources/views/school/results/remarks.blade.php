@extends('layouts.app')

@section('title', 'Ratings and remarks')

@section('content')
    <h1>Ratings and remarks</h1>
    @if (session('status'))<p>{{ session('status') }}</p>@endif
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach

    <form method="post" action="{{ route('results.remarks.save', $version->id) }}">
        @csrf @method('put')
        @foreach ($students as $student)
            @php($saved = $remarks->get($student->id))
            @php($ratings = json_decode($saved->ratings ?? '[]', true))
            <fieldset>
                <legend>{{ $student->last_name }} {{ $student->first_name }}</legend>
                @foreach ($traits as $key => $label)
                    <label>{{ $label }} <input type="number" min="1" max="5" name="rows[{{ $student->id }}][ratings][{{ $key }}]" value="{{ $ratings[$key] ?? '' }}"></label>
                @endforeach
                <input name="rows[{{ $student->id }}][teacher_remark]" placeholder="Class teacher’s remark" maxlength="255" value="{{ $saved->teacher_remark ?? '' }}">
                <input name="rows[{{ $student->id }}][principal_remark]" placeholder="Principal’s remark" maxlength="255" value="{{ $saved->principal_remark ?? '' }}">
            </fieldset>
        @endforeach
        <button>Save</button>
    </form>
@endsection
