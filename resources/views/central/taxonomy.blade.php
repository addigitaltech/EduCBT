@extends('layouts.app')

@section('title', 'Subjects and levels')

@section('content')
    <div class="page-header"><div><h1>Subjects and levels</h1><p>The subjects and education levels that questions are filed under.</p></div></div>
    @include('questions._errors')

    <div class="stack-lg">
        <section class="card stack">
            <h2>Subjects</h2>
            <details class="panel" @if ($errors->has('name') || $errors->has('code')) open @endif>
                <summary>Add a subject</summary>
                <form method="POST" action="{{ route('taxonomy.subjects.store') }}" class="panel__body stack">
                    @csrf
                    <x-field name="name" label="Subject name" required />
                    <x-field name="code" label="Short code" hint="For example ENG. Optional." />
                    <div class="row"><button type="submit" class="btn btn-primary">Add subject</button></div>
                </form>
            </details>
            <div class="card card--flush">
                @forelse ($subjects as $subject)
                    <div class="list-card">
                        <div><strong>{{ $subject->name }}</strong>@if ($subject->code) <span class="muted">({{ $subject->code }})</span>@endif @if ($subject->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif</div>
                        <div class="row">
                            <details class="panel">
                                <summary>Rename</summary>
                                <form method="POST" action="{{ route('taxonomy.subjects.update', $subject) }}" class="panel__body stack" style="min-width: 16rem">
                                    @csrf @method('PUT')
                                    <div class="field"><label for="sn-{{ $subject->id }}">Name</label><input id="sn-{{ $subject->id }}" type="text" name="name" value="{{ $subject->name }}" required></div>
                                    <div class="field"><label for="sc-{{ $subject->id }}">Code</label><input id="sc-{{ $subject->id }}" type="text" name="code" value="{{ $subject->code }}"></div>
                                    <button type="submit" class="btn btn-primary">Save</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('taxonomy.subjects.status', $subject) }}">@csrf<input type="hidden" name="status" value="{{ $subject->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $subject->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                        </div>
                    </div>
                @empty
                    <div class="empty"><h2>No subjects yet</h2><p>Add a subject to start filing questions.</p></div>
                @endforelse
            </div>
        </section>

        <section class="card stack">
            <h2>Education levels</h2>
            <form method="POST" action="{{ route('taxonomy.levels.store') }}" class="inline-form">
                @csrf
                <div class="field"><label for="level_name">New level</label><input id="level_name" type="text" name="level_name" required maxlength="80" placeholder="For example Junior secondary"></div>
                <button type="submit" class="btn btn-primary">Add level</button>
            </form>
            <ul style="margin: 0; padding-left: 1.25rem">@forelse ($levels as $level)<li>{{ $level->name }}</li>@empty<li class="muted">No levels yet.</li>@endforelse</ul>
        </section>
    </div>
@endsection
