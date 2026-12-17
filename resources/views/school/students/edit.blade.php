@extends('layouts.app')

@section('title', 'Edit student')

@section('content')
    <div class="page-header"><div><h1>Edit {{ $student->fullName() }}</h1></div></div>

    <form method="POST" action="{{ route('students.update', $student) }}" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf @method('PUT')
        @include('school.students._form', ['student' => $student])
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Saving...' : 'Save changes'">Save changes</span></button>
            <a class="btn btn-secondary" href="{{ route('students.show', $student) }}">Cancel</a>
        </div>
    </form>
@endsection
