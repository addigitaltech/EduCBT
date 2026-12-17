@extends('layouts.app')

@section('title', 'School profile')

@section('content')
    @include('partials.settings-tabs')

    <div class="page-header"><div><h2>School profile</h2><p>Your school's details.</p></div></div>

    <form method="POST" action="{{ route('settings.school.update') }}" enctype="multipart/form-data" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @method('PUT')
        @include('school.partials.profile-fields', ['profile' => $profile])
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Save changes'">Save changes</span></button>
        </div>
    </form>
@endsection
