@extends('layouts.app')

@section('title', 'Add staff')

@section('content')
    <div class="page-header"><div><h1>Add staff</h1><p>They get a temporary password and must choose their own when they first sign in.</p></div></div>

    <form method="POST" action="{{ route('staff.store') }}" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        <x-field name="name" label="Full name" required autocomplete="off" />
        <x-field name="login_id" label="Sign-in ID" required autocomplete="off" hint="Letters, numbers and . _ @ / - only. This cannot be changed later." />
        <x-field name="email" label="Email address" type="email" autocomplete="off" />
        <div class="grid-2">
            <x-field name="staff_no" label="Staff number" />
            <x-field name="phone" label="Phone" />
        </div>
        <div class="grid-2">
            <div class="field">
                <label for="gender">Gender <span class="optional">(optional)</span></label>
                <select id="gender" name="gender"><option value="">Not stated</option>@foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $v => $l)<option value="{{ $v }}" @selected(old('gender') === $v)>{{ $l }}</option>@endforeach</select>
            </div>
            <div class="field">
                <label for="employment_status">Employment</label>
                <select id="employment_status" name="employment_status">@foreach (['active' => 'Active', 'on_leave' => 'On leave', 'left' => 'Left'] as $v => $l)<option value="{{ $v }}" @selected(old('employment_status', 'active') === $v)>{{ $l }}</option>@endforeach</select>
            </div>
        </div>
        @can('users.manage')
            @include('users._roles', ['roles' => $roles, 'selected' => []])
        @endcan
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Adding...' : 'Add staff'">Add staff</span></button>
            <a class="btn btn-secondary" href="{{ route('staff.index') }}">Cancel</a>
        </div>
    </form>
@endsection
