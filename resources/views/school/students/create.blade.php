@extends('layouts.app')

@section('title', 'Add student')

@section('content')
    <div class="page-header"><div><h1>Add student</h1><p>You can enrol them in a class and issue sign-in details on the next page.</p></div></div>

    <form method="POST" action="{{ route('students.store') }}" class="card stack" style="max-width: 40rem" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @include('school.students._form', ['student' => null])
        <div class="row">
            <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Adding...' : 'Add student'">Add student</span></button>
            <a class="btn btn-secondary" href="{{ route('students.index') }}">Cancel</a>
        </div>
    </form>
@endsection
