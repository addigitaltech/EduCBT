@extends('layouts.app')

@section('title', 'Classes and arms')

@section('content')
    @include('school.academics._tabs')
    @php($canManage = auth()->user()->can('academics.manage'))

    <div class="stack-lg">
        @if ($canManage)
            <details class="panel" @if ($errors->has('name') || $errors->has('education_level_id')) open @endif>
                <summary>Add a class</summary>
                <form method="POST" action="{{ route('academics.classes.store') }}" class="panel__body stack">
                    @csrf
                    <x-field name="name" label="Class name" required hint="For example JSS 1. The class starts with one arm called A." />
                    <div class="field">
                        <label for="education_level_id">Level <span class="optional">(optional)</span></label>
                        <select id="education_level_id" name="education_level_id">
                            <option value="">No level</option>
                            @foreach ($levels as $level)<option value="{{ $level->id }}" @selected((int) old('education_level_id') === $level->id)>{{ $level->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="row"><button type="submit" class="btn btn-primary">Add class</button></div>
                </form>
            </details>
        @endif

        <div class="card card--flush">
            @forelse ($classes as $class)
                <div class="list-card">
                    <div>
                        <strong>{{ $class->name }}</strong>
                        @if ($class->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                        <p class="muted">{{ $class->level?->name ?? 'No level' }} &middot; Arms: {{ $class->arms->pluck('name')->join(', ') }}</p>
                    </div>
                    <a class="btn btn-secondary" href="{{ route('academics.classes.edit', $class) }}">{{ $canManage ? 'Edit' : 'View' }}<span class="sr-only"> {{ $class->name }}</span></a>
                </div>
            @empty
                <div class="empty"><h2>No classes yet</h2><p>Add a class to get started.</p></div>
            @endforelse
        </div>

        <section class="card stack">
            <h2>Levels</h2>
            <p class="muted">Levels group classes, for example Junior Secondary. They help choose the right questions for a class later.</p>
            <p>{{ $levels->isEmpty() ? 'No levels yet.' : $levels->pluck('name')->join(', ') }}</p>
            @if ($canManage)
                <form method="POST" action="{{ route('academics.levels.store') }}" class="inline-form">
                    @csrf
                    <x-field name="level_name" label="New level name" required />
                    <button type="submit" class="btn btn-secondary">Add level</button>
                </form>
            @endif
        </section>
    </div>
@endsection
