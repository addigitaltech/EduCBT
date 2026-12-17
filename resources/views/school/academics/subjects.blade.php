@extends('layouts.app')

@section('title', 'Subjects')

@section('content')
    @include('school.academics._tabs')
    @php($canManage = auth()->user()->can('academics.manage'))

    <div class="stack-lg">
        @if ($canManage)
            <details class="panel" @if ($errors->has('name') || $errors->has('code')) open @endif>
                <summary>Add a subject</summary>
                <form method="POST" action="{{ route('academics.subjects.store') }}" class="panel__body stack">
                    @csrf
                    <x-field name="name" label="Subject name" required />
                    <x-field name="code" label="Short code" hint="For example ENG. Optional." />
                    <div class="row"><button type="submit" class="btn btn-primary">Add subject</button></div>
                </form>
            </details>
        @endif

        <div class="card card--flush">
            @forelse ($subjects as $subject)
                <div class="list-card">
                    <div>
                        <strong>{{ $subject->name }}</strong>
                        @if ($subject->code)<span class="muted">({{ $subject->code }})</span>@endif
                        @if ($subject->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                        <p class="muted">Taken by {{ $subject->classes_count }} {{ \Illuminate\Support\Str::plural('class', $subject->classes_count) }}</p>
                    </div>
                    @if ($canManage)
                        <div class="row">
                            <details class="panel">
                                <summary>Rename</summary>
                                <form method="POST" action="{{ route('academics.subjects.update', $subject) }}" class="panel__body stack" style="min-width: 16rem">
                                    @csrf @method('PUT')
                                    <div class="field"><label for="sn-{{ $subject->id }}">Name</label><input id="sn-{{ $subject->id }}" type="text" name="name" value="{{ $subject->name }}" required></div>
                                    <div class="field"><label for="sc-{{ $subject->id }}">Code</label><input id="sc-{{ $subject->id }}" type="text" name="code" value="{{ $subject->code }}"></div>
                                    <button type="submit" class="btn btn-primary">Save</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('academics.subjects.status', $subject) }}">
                                @csrf
                                <input type="hidden" name="status" value="{{ $subject->status === 'archived' ? 'active' : 'archived' }}">
                                <button type="submit" class="btn btn-secondary">{{ $subject->status === 'archived' ? 'Make active' : 'Archive' }}</button>
                            </form>
                        </div>
                    @endif
                </div>
            @empty
                <div class="empty"><h2>No subjects yet</h2><p>Add a subject to get started.</p></div>
            @endforelse
        </div>
    </div>
@endsection
