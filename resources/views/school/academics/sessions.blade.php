@extends('layouts.app')

@section('title', 'Sessions and terms')

@section('content')
    @include('school.academics._tabs')
    @php($canManage = auth()->user()->can('academics.manage'))

    <div class="stack-lg">
        @if ($canManage)
            <details class="panel" @if ($errors->has('name') || $errors->has('starts_on') || $errors->has('ends_on')) open @endif>
                <summary>Add a session</summary>
                <form method="POST" action="{{ route('academics.sessions.store') }}" class="panel__body stack" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <x-field name="name" label="Session name" required hint="For example 2026/2027." />
                    <div class="grid-2">
                        <x-field name="starts_on" label="Starts" type="date" required />
                        <x-field name="ends_on" label="Ends" type="date" required />
                    </div>
                    <div class="row"><button type="submit" class="btn btn-primary" :disabled="busy">Add session</button></div>
                </form>
            </details>
        @endif

        @forelse ($sessions as $session)
            <section class="card card--flush">
                <div class="list-card">
                    <div>
                        <h2>{{ $session->name }}
                            <span class="badge {{ $session->isActive() ? 'badge--ok' : ($session->isClosed() ? 'badge--neutral' : 'badge--warn') }}">{{ $session->isActive() ? 'Current' : ($session->isClosed() ? 'Closed' : 'Draft') }}</span>
                        </h2>
                        <p class="muted">{{ $session->starts_on->format('d M Y') }} to {{ $session->ends_on->format('d M Y') }}</p>
                    </div>
                    @if ($canManage)
                        <div class="row">
                            @if ($session->status === 'draft')
                                <form method="POST" action="{{ route('academics.sessions.activate', $session) }}"
                                      x-data @submit="if (! confirm('Make {{ addslashes($session->name) }} the current session? The session that is current now will be closed and kept as history.')) $event.preventDefault()">
                                    @csrf<button type="submit" class="btn btn-primary">Make current</button>
                                </form>
                                <form method="POST" action="{{ route('academics.sessions.destroy', $session) }}"
                                      x-data @submit="if (! confirm('Delete the draft session {{ addslashes($session->name) }} and its terms?')) $event.preventDefault()">
                                    @csrf @method('DELETE')<button type="submit" class="btn btn-danger">Delete</button>
                                </form>
                            @elseif ($session->isActive())
                                <form method="POST" action="{{ route('academics.sessions.close', $session) }}"
                                      x-data @submit="if (! confirm('Close {{ addslashes($session->name) }}? It becomes read-only history and cannot be reopened.')) $event.preventDefault()">
                                    @csrf<button type="submit" class="btn btn-secondary">Close session</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($canManage && ! $session->isClosed())
                    <details class="panel" style="margin: 0 1rem 1rem">
                        <summary>Change this session</summary>
                        <form method="POST" action="{{ route('academics.sessions.update', $session) }}" class="panel__body stack">
                            @csrf @method('PUT')
                            <div class="field"><label for="n-{{ $session->id }}">Session name</label><input id="n-{{ $session->id }}" type="text" name="name" value="{{ $session->name }}" required></div>
                            <div class="grid-2">
                                <div class="field"><label for="s-{{ $session->id }}">Starts</label><input id="s-{{ $session->id }}" type="date" name="starts_on" value="{{ $session->starts_on->toDateString() }}" required></div>
                                <div class="field"><label for="e-{{ $session->id }}">Ends</label><input id="e-{{ $session->id }}" type="date" name="ends_on" value="{{ $session->ends_on->toDateString() }}" required></div>
                            </div>
                            <div class="row"><button type="submit" class="btn btn-primary">Save changes</button></div>
                        </form>
                    </details>
                @endif

                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th scope="col">Term</th><th scope="col">Dates</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @forelse ($session->terms as $term)
                                <tr>
                                    <td data-label="Term"><strong>{{ $term->name }}</strong></td>
                                    <td data-label="Dates">{{ $term->starts_on->format('d M Y') }} to {{ $term->ends_on->format('d M Y') }}</td>
                                    <td data-label="Status"><span class="badge {{ $term->isActive() ? 'badge--ok' : ($term->status === 'closed' ? 'badge--neutral' : 'badge--warn') }}">{{ $term->isActive() ? 'Current' : ucfirst($term->status) }}</span></td>
                                    <td data-label="Actions">
                                        @if ($canManage && $term->status !== 'closed')
                                            <div class="row">
                                                @if ($session->isActive() && ! $term->isActive())
                                                    <form method="POST" action="{{ route('academics.terms.activate', $term) }}">@csrf<button class="btn btn-secondary" type="submit">Make current</button></form>
                                                @endif
                                                @if ($term->status === 'upcoming')
                                                    <form method="POST" action="{{ route('academics.terms.destroy', $term) }}" x-data @submit="if (! confirm('Delete this term?')) $event.preventDefault()">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">Delete</button></form>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="muted">No terms yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($canManage && ! $session->isClosed())
                    <details class="panel" style="margin: 1rem">
                        <summary>Add a term to {{ $session->name }}</summary>
                        <form method="POST" action="{{ route('academics.terms.store', $session) }}" class="panel__body stack">
                            @csrf
                            <div class="field"><label for="tn-{{ $session->id }}">Term name</label><input id="tn-{{ $session->id }}" type="text" name="name" required placeholder="First term"></div>
                            <div class="grid-2">
                                <div class="field"><label for="ts-{{ $session->id }}">Starts</label><input id="ts-{{ $session->id }}" type="date" name="starts_on" required></div>
                                <div class="field"><label for="te-{{ $session->id }}">Ends</label><input id="te-{{ $session->id }}" type="date" name="ends_on" required></div>
                            </div>
                            <div class="row"><button type="submit" class="btn btn-primary">Add term</button></div>
                        </form>
                    </details>
                @endif
            </section>
        @empty
            <div class="card empty">
                <h2>No sessions yet</h2>
                <p>Add your first school session, then its terms.</p>
            </div>
        @endforelse
    </div>
@endsection
