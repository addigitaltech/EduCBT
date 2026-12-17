@extends('layouts.app')

@section('title', $heading)

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $heading }}</h1>
            <p>{{ $intro }}</p>
        </div>
    </div>

    <div class="stack-lg">
        @if (! empty($setupIncomplete))
            <section class="alert alert--info" role="note">
                <i data-lucide="list-checks" class="icon" aria-hidden="true"></i>
                <div class="stack">
                    <p><strong>Finish setting up your school.</strong> A short guided setup gets you ready for students and examinations.</p>
                    <p><a class="btn btn-primary" href="{{ route('setup.show', $setupNext) }}">Continue setup</a></p>
                </div>
            </section>
        @endif

        @if (isset($school))
            <section class="card">
                <h2>This term</h2>
                <dl class="facts">
                    <div><dt>Current session</dt><dd>{{ $school['session']?->name ?? 'Not set' }}</dd></div>
                    <div><dt>Current term</dt><dd>{{ $school['term']?->name ?? 'Not set' }}</dd></div>
                    @if ($school['students'] !== null)<div><dt>Active students</dt><dd>{{ $school['students'] }}</dd></div>@endif
                    @if ($school['staff'] !== null)<div><dt>Staff</dt><dd>{{ $school['staff'] }}</dd></div>@endif
                </dl>
            </section>
        @endif

        <section class="card">
            <h2>System status</h2>
            <p class="row" style="margin-top: 0.5rem">
                <x-status-badge :status="$overall" />
                <span class="muted">
                    @if ($overall === 'ok') Everything checked is working.
                    @elseif ($overall === 'warning') Something needs attention.
                    @else Something is not working and needs fixing. @endif
                </span>
            </p>
            @can('system.health.view')
                <p style="margin-top: 0.75rem"><a href="{{ route('system.health') }}">See system health details</a></p>
            @endcan
        </section>

        @canany(['users.manage', 'roles.view', 'settings.view', 'students.manage'])
            <section class="card">
                <h2>Quick actions</h2>
                <div class="row" style="margin-top: 0.75rem">
                    @if (\App\Support\Profile\Profile::current()->isSchool())
                        @can('students.manage')
                            <a class="btn btn-primary" href="{{ route('students.create') }}"><i data-lucide="user-plus" class="icon" aria-hidden="true"></i><span>Add student</span></a>
                        @endcan
                    @endif
                    @can('users.manage')
                        <a class="btn btn-secondary" href="{{ route('users.create') }}"><i data-lucide="user-cog" class="icon" aria-hidden="true"></i><span>Add user</span></a>
                    @endcan
                    @can('roles.view')
                        <a class="btn btn-secondary" href="{{ route('roles.index') }}"><i data-lucide="shield-check" class="icon" aria-hidden="true"></i><span>Roles</span></a>
                    @endcan
                    @can('settings.view')
                        <a class="btn btn-secondary" href="{{ route('settings.security') }}"><i data-lucide="lock" class="icon" aria-hidden="true"></i><span>Security settings</span></a>
                    @endcan
                </div>
            </section>
        @endcanany
    </div>
@endsection
