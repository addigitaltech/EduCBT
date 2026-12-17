@extends('layouts.app')

@section('title', $member->name)

@section('content')
    @php($canManage = auth()->user()->can('staff.manage'))
    @php($canAssign = auth()->user()->can('teaching.manage'))

    <div class="page-header">
        <div>
            <h1>{{ $member->name }}</h1>
            <p>{{ $member->login_id }} &middot; {{ $member->roles->pluck('name')->join(', ') ?: 'No role' }}</p>
        </div>
        <a class="btn btn-secondary" href="{{ route('staff.index') }}">Back to staff</a>
    </div>

    @if ($errors->any())
        <div class="alert alert--bad" role="alert"><div>@foreach (array_unique($errors->all()) as $m)<p>{{ $m }}</p>@endforeach</div></div>
    @endif

    <div class="stack-lg" style="max-width: 44rem">
        <form method="POST" action="{{ route('staff.update', $member) }}" class="card stack">
            @csrf @method('PUT')
            <h2>Details</h2>
            <x-field name="name" label="Full name" required :value="$member->name" :readonly="! $canManage" />
            <x-field name="email" label="Email address" type="email" :value="$member->email" :readonly="! $canManage" />
            <div class="grid-2">
                <x-field name="staff_no" label="Staff number" :value="$profile->staff_no" :readonly="! $canManage" />
                <x-field name="phone" label="Phone" :value="$profile->phone" :readonly="! $canManage" />
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="gender">Gender <span class="optional">(optional)</span></label>
                    <select id="gender" name="gender" @disabled(! $canManage)><option value="">Not stated</option>@foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $v => $l)<option value="{{ $v }}" @selected(old('gender', $profile->gender) === $v)>{{ $l }}</option>@endforeach</select>
                </div>
                <div class="field">
                    <label for="employment_status">Employment</label>
                    <select id="employment_status" name="employment_status" @disabled(! $canManage)>@foreach (['active' => 'Active', 'on_leave' => 'On leave', 'left' => 'Left'] as $v => $l)<option value="{{ $v }}" @selected(old('employment_status', $profile->employment_status) === $v)>{{ $l }}</option>@endforeach</select>
                </div>
            </div>
            @if ($canManage)<div class="row"><button type="submit" class="btn btn-primary">Save changes</button></div>@endif
            @can('users.view')<p class="muted">To change roles or reset the password, use <a href="{{ route('users.edit', $member) }}">Settings, Users</a>.</p>@endcan
        </form>

        <section class="card stack">
            <h2>What this person teaches{{ $session ? ' ('.$session->name.')' : '' }}</h2>
            @if (! $session)
                <div class="alert alert--warn"><div>There is no current session, so assignments cannot be made yet.</div></div>
            @else
                @forelse ($assignments as $assignment)
                    <div class="list-card" style="padding-left: 0; padding-right: 0">
                        <div>
                            <strong>{{ $assignment->kind === 'class_teacher' ? 'Class teacher' : $assignment->subject?->name }}</strong>
                            <p class="muted">{{ $assignment->schoolClass->name }} {{ $assignment->arm?->name ?? '(all arms)' }}</p>
                        </div>
                        @if ($canAssign)
                            <form method="POST" action="{{ route('staff.unassign', [$member, $assignment]) }}" x-data @submit="if (! confirm('Remove this assignment?')) $event.preventDefault()">
                                @csrf @method('DELETE')<button type="submit" class="btn btn-danger">Remove</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="muted">Not assigned to any class yet. Teachers only see the students in the classes they are assigned to.</p>
                @endforelse

                @if ($canAssign)
                    <details class="panel">
                        <summary>Add an assignment</summary>
                        <form method="POST" action="{{ route('staff.assign', $member) }}" class="panel__body stack">
                            @csrf
                            <div class="field">
                                <label for="kind">Role in the class</label>
                                <select id="kind" name="kind"><option value="subject_teacher">Subject teacher</option><option value="class_teacher">Class teacher</option></select>
                            </div>
                            <div class="field">
                                <label for="class_id">Class</label>
                                <select id="class_id" name="class_id" required><option value="">Choose...</option>@foreach ($classes as $class)<option value="{{ $class->id }}">{{ $class->name }}</option>@endforeach</select>
                            </div>
                            <div class="field">
                                <label for="arm_id">Arm <span class="optional">(optional)</span></label>
                                <select id="arm_id" name="arm_id"><option value="">All arms of the class</option>@foreach ($classes as $class)<optgroup label="{{ $class->name }}">@foreach ($class->arms as $arm)<option value="{{ $arm->id }}">{{ $class->name }} {{ $arm->name }}</option>@endforeach</optgroup>@endforeach</select>
                            </div>
                            <div class="field">
                                <label for="subject_id">Subject <span class="optional">(for subject teachers)</span></label>
                                <select id="subject_id" name="subject_id"><option value="">None</option>@foreach ($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select>
                            </div>
                            <div class="row"><button type="submit" class="btn btn-primary">Add assignment</button></div>
                        </form>
                    </details>
                @endif
            @endif
        </section>
    </div>
@endsection
