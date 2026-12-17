@extends('layouts.app')

@section('title', 'Sign-in details')

@section('content')
    <div class="page-header no-print">
        <div><h1>Sign-in details: {{ $title }}</h1></div>
        <div class="row">
            <button type="button" class="btn btn-primary" x-data @click="window.print()"><i data-lucide="printer" class="icon" aria-hidden="true"></i><span>Print</span></button>
            <a class="btn btn-secondary" href="{{ $back }}">Done</a>
        </div>
    </div>

    <div class="alert alert--warn no-print" role="alert">
        <i data-lucide="triangle-alert" class="icon" aria-hidden="true"></i>
        <div><strong>This list is shown only once.</strong> The passwords are not stored. Print or write them down now. If you leave this page, you will need to issue new passwords.</div>
    </div>

    <div class="card">
        <h2 style="margin-bottom: 0.75rem">{{ $title }} &middot; {{ count($slips) }} {{ \Illuminate\Support\Str::plural('person', count($slips)) }}</h2>
        <div class="table-wrap">
            <table class="slips">
                <thead><tr><th scope="col">Name</th><th scope="col">Sign-in ID</th><th scope="col">Password</th></tr></thead>
                <tbody>
                    @foreach ($slips as $slip)
                        <tr><td>{{ $slip['name'] }}</td><td>{{ $slip['login_id'] }}</td><td class="pw">{{ $slip['password'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if (! empty($staff))
            <p class="muted" style="margin-top: 0.75rem">Staff must choose their own password the first time they sign in. Give each person a role from Settings, Users before they can do anything.</p>
        @endif
    </div>
@endsection
