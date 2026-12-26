@extends('layouts.app')

@section('title', 'Choose students')

@section('content')
    <div class="page-header"><div><h1>{{ $exam->title }}</h1><p>Step 3 of 4: who sits this examination.</p></div></div>
    @include('exams._steps', ['exam' => $exam])

    <form method="POST" action="{{ route('exams.candidates', $exam) }}" class="stack-lg" style="max-width: 44rem" x-data="{ mode: '{{ old('mode', $selection['mode'] ?? 'class_arm') }}' }">
        @csrf
        <section class="card stack">
            <label><input type="radio" name="mode" value="class_arm" x-model="mode"> Everyone in {{ $exam->schoolClass->name }}</label>
            <div class="stack" x-show="mode === 'class_arm'">
                <p class="hint">Leave all arms unticked for the whole class, or tick the arms that sit this examination.</p>
                @foreach ($arms as $arm)
                    <label><input type="checkbox" name="arm_ids[]" value="{{ $arm->id }}" @checked(in_array($arm->id, old('arm_ids', $selection['arm_ids'] ?? []))) > {{ $exam->schoolClass->name }} {{ $arm->name }}</label>
                @endforeach
            </div>
            <label><input type="radio" name="mode" value="individual" x-model="mode"> Named students</label>
            <div class="stack" x-show="mode === 'individual'">
                <select name="student_ids[]" multiple size="12" aria-label="Students">
                    @foreach ($students as $s)<option value="{{ $s->id }}" @selected(in_array($s->id, old('student_ids', $selection['student_ids'] ?? [])))>{{ $s->last_name }} {{ $s->first_name }} ({{ $s->admission_no }})</option>@endforeach
                </select>
                <p class="hint">Hold Ctrl (or Cmd) to choose several.</p>
            </div>
        </section>
        <div class="row"><button type="submit" class="btn btn-primary">Save and continue</button></div>
    </form>

    <p class="muted" style="margin-top: 1rem">With the current choice, {{ $resolved->count() }} {{ \Illuminate\Support\Str::plural('student', $resolved->count()) }} would sit this examination.</p>
@endsection
