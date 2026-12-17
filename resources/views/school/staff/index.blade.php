@extends('layouts.app')

@section('title', 'Staff')

@section('content')
    <div class="page-header">
        <div><h1>Staff</h1><p>Teachers and other staff of this school.</p></div>
        <div class="row">
            @can('staff.manage')<a class="btn btn-primary" href="{{ route('staff.create') }}"><i data-lucide="user-plus" class="icon" aria-hidden="true"></i><span>Add staff</span></a>@endcan
            @can('staff.import')<a class="btn btn-secondary" href="{{ route('imports.create', 'staff') }}"><i data-lucide="upload" class="icon" aria-hidden="true"></i><span>Import</span></a>@endcan
        </div>
    </div>

    @if ($pendingCount > 0 && auth()->user()->can('staff.manage'))
        <div class="alert alert--info" role="note">
            <i data-lucide="key-round" class="icon" aria-hidden="true"></i>
            <div class="stack">
                <p>{{ $pendingCount }} {{ \Illuminate\Support\Str::plural('person', $pendingCount) }} {{ $pendingCount === 1 ? 'is' : 'are' }} waiting for sign-in details.</p>
                <form method="POST" action="{{ route('staff.credentials') }}" x-data @submit="if (! confirm('Create sign-in details for everyone who is waiting? The passwords are shown once.')) $event.preventDefault()">
                    @csrf<button type="submit" class="btn btn-primary">Create sign-in details</button>
                </form>
            </div>
        </div>
    @endif

    <form method="GET" action="{{ route('staff.index') }}" class="card" style="margin-bottom: 1rem" role="search">
        <div class="inline-form">
            <div class="field"><label for="q">Search by name or sign-in ID</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <button type="submit" class="btn btn-primary">Search</button>
            @if (! empty($filters['q']))<a class="btn btn-secondary" href="{{ route('staff.index') }}">Clear</a>@endif
        </div>
    </form>

    <div class="card card--flush">
        @if ($staff->isEmpty())
            <div class="empty"><h2>No staff found</h2><p>Add staff one by one or import them from a file.</p></div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Roles</th><th scope="col">Staff number</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                        @foreach ($staff as $member)
                            @php($profile = $profiles->get($member->id))
                            <tr>
                                <td data-label="Name"><strong>{{ $member->name }}</strong><span class="sub">{{ $member->login_id }}</span></td>
                                <td data-label="Roles">{{ $member->roles->pluck('name')->join(', ') ?: 'No role' }}</td>
                                <td data-label="Staff number">{{ $profile?->staff_no ?: '—' }}</td>
                                <td data-label="Status"><span class="badge {{ $member->status->value === 'active' ? 'badge--ok' : 'badge--neutral' }}">{{ $member->status->value === 'pending' ? 'Waiting for sign-in details' : $member->status->label() }}</span></td>
                                <td data-label="Action"><a href="{{ route('staff.show', $member) }}">Open<span class="sr-only"> {{ $member->name }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $staff->links('partials.pagination') }}
@endsection
