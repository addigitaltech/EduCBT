@extends('layouts.app')

@section('title', $class->name)

@section('content')
    @include('school.academics._tabs')
    @php($canManage = auth()->user()->can('academics.manage'))

    <div class="page-header">
        <div>
            <h2>{{ $class->name }} @if ($class->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif</h2>
            <p>{{ $class->level?->name ?? 'No level' }}</p>
        </div>
        <a class="btn btn-secondary" href="{{ route('academics.classes') }}">Back to classes</a>
    </div>

    <div class="stack-lg" style="max-width: 44rem">
        <form method="POST" action="{{ route('academics.classes.update', $class) }}" class="card stack">
            @csrf @method('PUT')
            <x-field name="name" label="Class name" required :value="$class->name" :readonly="! $canManage" />
            <div class="field">
                <label for="education_level_id">Level <span class="optional">(optional)</span></label>
                <select id="education_level_id" name="education_level_id" @disabled(! $canManage)>
                    <option value="">No level</option>
                    @foreach ($levels as $level)<option value="{{ $level->id }}" @selected((int) old('education_level_id', $class->education_level_id) === $level->id)>{{ $level->name }}</option>@endforeach
                </select>
            </div>
            @if ($canManage)<div class="row"><button type="submit" class="btn btn-primary">Save changes</button></div>@endif
        </form>

        <section class="card stack">
            <h2>Arms</h2>
            <p class="muted">An arm is a group within the class, for example A or B. A class needs at least one arm.</p>
            @foreach ($class->arms as $arm)
                <div class="list-card" style="padding-left: 0; padding-right: 0">
                    @if ($canManage)
                        <form method="POST" action="{{ route('academics.arms.update', $arm) }}" class="inline-form" style="flex: 1 1 14rem">
                            @csrf @method('PUT')
                            <div class="field"><label for="arm-{{ $arm->id }}">Arm name</label><input id="arm-{{ $arm->id }}" type="text" name="name" value="{{ $arm->name }}" required></div>
                            <button type="submit" class="btn btn-secondary">Rename</button>
                        </form>
                        <form method="POST" action="{{ route('academics.arms.destroy', $arm) }}" x-data @submit="if (! confirm('Delete arm {{ addslashes($arm->name) }}?')) $event.preventDefault()">
                            @csrf @method('DELETE')<button type="submit" class="btn btn-danger">Delete</button>
                        </form>
                    @else
                        <span>{{ $arm->name }}</span>
                    @endif
                </div>
            @endforeach
            @if ($canManage)
                <form method="POST" action="{{ route('academics.arms.store', $class) }}" class="inline-form">
                    @csrf
                    <div class="field"><label for="new-arm">Add an arm</label><input id="new-arm" type="text" name="name" required placeholder="B"></div>
                    <button type="submit" class="btn btn-secondary">Add arm</button>
                </form>
            @endif
        </section>

        <form method="POST" action="{{ route('academics.classes.subjects', $class) }}" class="card stack">
            @csrf @method('PUT')
            <h2>Subjects this class takes</h2>
            @forelse ($subjects as $subject)
                <div class="row" style="justify-content: space-between">
                    <label class="check" style="margin: 0">
                        <input type="checkbox" name="subjects[]" value="{{ $subject->id }}" @checked(array_key_exists($subject->id, $taken)) @disabled(! $canManage)>
                        <span>{{ $subject->name }}</span>
                    </label>
                    <label class="check" style="margin: 0">
                        <input type="checkbox" name="compulsory[]" value="{{ $subject->id }}" @checked($taken[$subject->id] ?? true) @disabled(! $canManage)>
                        <span>Compulsory</span>
                    </label>
                </div>
            @empty
                <p class="muted">No subjects yet. Add subjects first.</p>
            @endforelse
            @error('subjects')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if ($canManage && $subjects->isNotEmpty())<div class="row"><button type="submit" class="btn btn-primary">Save subjects</button></div>@endif
        </form>

        @if ($canManage)
            <section class="card stack">
                <h2>{{ $class->status === 'archived' ? 'Use this class again' : 'Archive this class' }}</h2>
                <p class="muted">{{ $class->status === 'archived' ? 'Make the class available for new enrolments again.' : 'An archived class is hidden from new enrolments but its history is kept. A class with enrolled students cannot be archived.' }}</p>
                <form method="POST" action="{{ route('academics.classes.status', $class) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $class->status === 'archived' ? 'active' : 'archived' }}">
                    <button type="submit" class="btn {{ $class->status === 'archived' ? 'btn-primary' : 'btn-danger' }}">{{ $class->status === 'archived' ? 'Make active' : 'Archive class' }}</button>
                </form>
            </section>
        @endif
    </div>
@endsection
