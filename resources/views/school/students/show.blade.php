@extends('layouts.app')

@section('title', $student->fullName())

@section('content')
    @php($user = auth()->user())
    @php($canManage = $user->can('students.manage'))
    @php($current = $student->currentEnrollment)

    <div class="page-header">
        <div>
            <h1>{{ $student->fullName() }}</h1>
            <p>{{ $student->admission_no }} &middot; <span class="badge {{ $student->status === 'active' ? 'badge--ok' : 'badge--neutral' }}">{{ $student->statusLabel() }}</span>
               &middot; {{ $current ? $current->schoolClass->name.' '.$current->arm->name : 'Not enrolled' }}</p>
        </div>
        <div class="row">
            @if ($canManage)<a class="btn btn-secondary" href="{{ route('students.edit', $student) }}">Edit</a>@endif
            <a class="btn btn-secondary" href="{{ route('students.index') }}">Back to students</a>
        </div>
    </div>

    @foreach (['arm_id', 'reason', 'status', 'credentials', 'full_name'] as $key)
        @error($key)<div class="alert alert--bad" role="alert"><div>{{ $message }}</div></div>@enderror
    @endforeach

    <nav class="tabs" aria-label="Student sections">
        @foreach (['overview' => 'Overview', 'enrolment' => 'Class history', 'account' => 'Sign-in'] as $key => $label)
            <a href="{{ route('students.show', [$student, 'tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($tab === 'overview')
        <div class="stack-lg" style="max-width: 44rem">
            <section class="card">
                <h2>Details</h2>
                <dl class="facts">
                    <div><dt>Gender</dt><dd>{{ $student->gender ? ucfirst($student->gender) : 'Not stated' }}</dd></div>
                    <div><dt>Date of birth</dt><dd>{{ $student->date_of_birth?->format('d M Y') ?? 'Not stated' }}</dd></div>
                    <div><dt>Admitted</dt><dd>{{ $student->admitted_on?->format('d M Y') ?? 'Not stated' }}</dd></div>
                </dl>
            </section>

            <section class="card stack">
                <h2>Guardians</h2>
                @forelse ($student->guardians as $guardian)
                    <div class="list-card" style="padding-left: 0; padding-right: 0">
                        <div>
                            <strong>{{ $guardian->full_name }}</strong> @if ($guardian->pivot->is_primary)<span class="badge badge--neutral">Primary</span>@endif
                            <p class="muted">{{ $guardian->pivot->relationship ?: 'Guardian' }}{{ $guardian->phone ? ' · '.$guardian->phone : '' }}{{ $guardian->email ? ' · '.$guardian->email : '' }}</p>
                        </div>
                        @if ($canManage)
                            <form method="POST" action="{{ route('students.guardians.remove', [$student, $guardian]) }}" x-data @submit="if (! confirm('Remove this guardian from the student?')) $event.preventDefault()">
                                @csrf @method('DELETE')<button type="submit" class="btn btn-danger">Remove</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="muted">No guardians added yet.</p>
                @endforelse

                @if ($canManage)
                    <details class="panel" @if ($errors->has('full_name')) open @endif>
                        <summary>Add a guardian</summary>
                        <form method="POST" action="{{ route('students.guardians.add', $student) }}" class="panel__body stack">
                            @csrf
                            <x-field name="full_name" label="Full name" required />
                            <div class="grid-2">
                                <x-field name="phone" label="Phone" />
                                <x-field name="email" label="Email" type="email" />
                            </div>
                            <x-field name="relationship" label="Relationship" hint="For example Mother or Uncle." />
                            <label class="check"><input type="checkbox" name="is_primary" value="1"><span>Primary contact</span></label>
                            <div class="row"><button type="submit" class="btn btn-primary">Add guardian</button></div>
                        </form>
                    </details>
                @endif
            </section>
        </div>
    @elseif ($tab === 'enrolment')
        <div class="stack-lg" style="max-width: 44rem">
            @if ($canManage && $student->status === 'active')
                <section class="card stack">
                    <h2>{{ $current ? 'Change class or arm' : 'Enrol in a class' }}</h2>
                    @if (! $session)
                        <div class="alert alert--warn"><div>There is no current session. Make a session current under Academics first.</div></div>
                    @else
                        <p class="muted">Session: {{ $session->name }}. A change keeps the earlier class in the history below.</p>
                        <form method="POST" action="{{ route('students.enrol', $student) }}" class="inline-form">
                            @csrf
                            <div class="field">
                                <label for="arm_id">Class and arm</label>
                                <select id="arm_id" name="arm_id" required>
                                    <option value="">Choose...</option>
                                    @foreach ($classes as $class)
                                        <optgroup label="{{ $class->name }}">
                                            @foreach ($class->arms as $arm)<option value="{{ $arm->id }}" @selected((int) old('arm_id', $current?->arm_id) === $arm->id)>{{ $class->name }} {{ $arm->name }}</option>@endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">Save enrolment</button>
                        </form>
                        @if ($current)
                            <form method="POST" action="{{ route('students.enrolment.end', $student) }}" class="inline-form" x-data @submit="if (! confirm('End this enrolment? The student will not be in any class this session.')) $event.preventDefault()">
                                @csrf
                                <div class="field">
                                    <label for="reason">End the enrolment because</label>
                                    <select id="reason" name="reason">
                                        @foreach (\App\Domain\School\Models\StudentEnrollment::REASONS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-danger">End enrolment</button>
                            </form>
                        @endif
                    @endif
                </section>
            @endif

            <section class="card card--flush">
                <div class="list-card"><h2>Class history</h2></div>
                @forelse ($history as $row)
                    <div class="list-card">
                        <div>
                            <strong>{{ $row->schoolClass->name }} {{ $row->arm->name }}</strong>
                            <p class="muted">{{ $row->session->name }} &middot; from {{ $row->enrolled_on->format('d M Y') }}{{ $row->ended_on ? ' to '.$row->ended_on->format('d M Y') : '' }}</p>
                        </div>
                        <span class="badge {{ $row->isCurrent() ? 'badge--ok' : 'badge--neutral' }}">{{ $row->isCurrent() ? 'Current' : (\App\Domain\School\Models\StudentEnrollment::REASONS[$row->end_reason] ?? 'Ended') }}</span>
                    </div>
                @empty
                    <div class="list-card"><span class="muted">No enrolments yet.</span></div>
                @endforelse
            </section>
        </div>
    @else
        <div class="stack-lg" style="max-width: 44rem">
            <section class="card stack">
                <h2>Sign-in details</h2>
                <p>Sign-in ID: <strong>{{ $student->user->login_id }}</strong></p>
                <p>Status: <strong>{{ $student->user->status->value === 'pending' ? 'No password issued yet' : ($student->user->status->value === 'active' ? 'Ready to sign in' : 'Cannot sign in') }}</strong></p>
                @if ($user->can('students.credentials') && $student->status === 'active')
                    <form method="POST" action="{{ route('students.credentials', $student) }}" x-data
                          @submit="@if ($credentialEvents->isNotEmpty()) if (! confirm('Replace this student\'s password? The old password will stop working.')) $event.preventDefault() @endif">
                        @csrf
                        <button type="submit" class="btn btn-primary"><i data-lucide="key-round" class="icon" aria-hidden="true"></i><span>{{ $credentialEvents->isNotEmpty() ? 'Reset password' : 'Issue sign-in details' }}</span></button>
                    </form>
                    <p class="hint">The new password is shown once, on the next page. It is not stored, so write it down or print it straight away.</p>
                @endif
            </section>

            <section class="card stack">
                <h2>Status</h2>
                @if ($canManage)
                    <form method="POST" action="{{ route('students.status', $student) }}" class="inline-form" x-data @submit="if (document.getElementById('st').value !== 'active' && ! confirm('Change this student\'s status? A student who is not active cannot sign in. Their records are kept.')) $event.preventDefault()">
                        @csrf
                        <div class="field">
                            <label for="st">Status</label>
                            <select id="st" name="status">
                                @foreach (\App\Domain\School\Models\Student::STATUSES as $value => $label)<option value="{{ $value }}" @selected($student->status === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-secondary">Change status</button>
                    </form>
                @else
                    <p>{{ $student->statusLabel() }}</p>
                @endif
            </section>

            @if ($credentialEvents->isNotEmpty())
                <section class="card card--flush">
                    <div class="list-card"><h2>Sign-in history</h2></div>
                    @foreach ($credentialEvents as $event)
                        <div class="list-card"><span>{{ $event->action === 'reset' ? 'Password reset' : 'Sign-in details issued' }}</span><span class="muted">{{ $event->created_at?->timezone(config('profile.display_timezone'))->format('d M Y, H:i') }}</span></div>
                    @endforeach
                </section>
            @endif
        </div>
    @endif
@endsection
