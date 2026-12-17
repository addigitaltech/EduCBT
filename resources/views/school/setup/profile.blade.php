@extends('layouts.app')

@section('title', 'School setup')

@section('content')
    <div class="page-header"><div><h1>School setup</h1><p>Step 1 of 7: tell us about your school.</p></div></div>
    @include('school.setup._stepper')

    <form method="POST" action="{{ route('setup.profile.save') }}" enctype="multipart/form-data" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @include('school.partials.profile-fields', ['profile' => $profile])
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Save and continue'">Save and continue</span></button>
        </div>
    </form>
@endsection
