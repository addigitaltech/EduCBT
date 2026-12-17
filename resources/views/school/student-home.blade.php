@extends('layouts.app')

@section('title', 'Home')

@section('content')
    <div class="page-header"><div><h1>Welcome{{ $student ? ', '.$student->first_name : '' }}</h1><p>Your examinations will appear here when your school schedules them.</p></div></div>
    <div class="card" style="max-width: 36rem">
        <p>You are signed in as a student. There is nothing for you to do right now.</p>
    </div>
@endsection
