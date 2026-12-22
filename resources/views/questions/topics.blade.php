@extends('layouts.app')

@section('title', 'Topics and categories')

@section('content')
    @include('questions._head')
    @php($canManage = auth()->user()->can('topics.manage'))

    <div class="stack-lg">
        <p class="muted">Each subject has topics (for example "Algebra"), and each topic can have subtopics (for example "Quadratic equations"). A question belongs to one topic or subtopic. Examination categories (WAEC, NECO, JAMB ...) are separate: a question can be linked to several of them.</p>

        <section class="card stack">
            <h2>Examination categories</h2>
            <div class="card card--flush">
                @forelse ($examCategories as $category)
                    <div class="list-card">
                        <div><strong>{{ $category->name }}</strong>@if ($category->code) <span class="muted">({{ $category->code }})</span>@endif @if ($category->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif</div>
                        @if ($canManage)
                            <div class="row">
                                <details class="panel">
                                    <summary>Rename</summary>
                                    <form method="POST" action="{{ route('categories.update', $category) }}" class="panel__body stack" style="min-width: 16rem">
                                        @csrf @method('PUT')
                                        <div class="field"><label for="ecn-{{ $category->id }}">Name</label><input id="ecn-{{ $category->id }}" type="text" name="name" value="{{ $category->name }}" required maxlength="120"></div>
                                        <div class="field"><label for="ecc-{{ $category->id }}">Code</label><input id="ecc-{{ $category->id }}" type="text" name="code" value="{{ $category->code }}" maxlength="24"></div>
                                        <button type="submit" class="btn btn-primary">Save</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route('categories.status', $category) }}">@csrf<input type="hidden" name="status" value="{{ $category->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $category->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="empty"><p>No examination categories yet.</p></div>
                @endforelse
            </div>
            @if ($canManage)
                <form method="POST" action="{{ route('categories.store') }}" class="inline-form">
                    @csrf
                    <div class="field"><label for="new-ec">New examination category</label><input id="new-ec" type="text" name="name" required maxlength="120" placeholder="For example WAEC"></div>
                    <div class="field"><label for="new-ec-code">Code (optional)</label><input id="new-ec-code" type="text" name="code" maxlength="24"></div>
                    <button type="submit" class="btn btn-primary">Add category</button>
                </form>
            @endif
        </section>

        @forelse ($subjects as $subject)
            @php($tops = $categories->get($subject->id, collect()))
            <section class="card stack">
                <h2>{{ $subject->name }}</h2>
                @forelse ($tops as $top)
                    <div class="stack">
                        <div class="list-card" style="padding-left: 0; padding-right: 0">
                            <div>
                                <strong>{{ $top->name }}</strong>
                                @if ($top->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                                <span class="muted">{{ $top->questions_count }} {{ \Illuminate\Support\Str::plural('question', $top->questions_count) }}</span>
                            </div>
                            @if ($canManage)
                                <div class="row">
                                    <details class="panel">
                                        <summary>Rename</summary>
                                        <form method="POST" action="{{ route('topics.update', $top) }}" class="panel__body stack" style="min-width: 16rem">
                                            @csrf @method('PUT')
                                            <div class="field"><label for="cn-{{ $top->id }}">Name</label><input id="cn-{{ $top->id }}" type="text" name="name" value="{{ $top->name }}" required maxlength="120"></div>
                                            <button type="submit" class="btn btn-primary">Save</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('topics.status', $top) }}">@csrf<input type="hidden" name="status" value="{{ $top->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $top->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                                </div>
                            @endif
                        </div>
                        <ul style="margin: 0; padding-left: 1.25rem">
                            @foreach ($top->children as $sub)
                                <li>
                                    {{ $sub->name }} <span class="muted">({{ $sub->questions_count }})</span>
                                    @if ($sub->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                                    @if ($canManage)
                                        <details class="panel" style="display: inline-block; vertical-align: middle">
                                            <summary>Rename</summary>
                                            <form method="POST" action="{{ route('topics.update', $sub) }}" class="panel__body stack" style="min-width: 16rem">
                                                @csrf @method('PUT')
                                                <div class="field"><label for="tn-{{ $sub->id }}">Name</label><input id="tn-{{ $sub->id }}" type="text" name="name" value="{{ $sub->name }}" required maxlength="120"></div>
                                                <button type="submit" class="btn btn-primary">Save</button>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('topics.status', $sub) }}" style="display: inline">@csrf<input type="hidden" name="status" value="{{ $sub->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $sub->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($canManage && $top->status === 'active')
                            <form method="POST" action="{{ route('topics.store') }}" class="inline-form">
                                @csrf
                                <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                                <input type="hidden" name="parent_id" value="{{ $top->id }}">
                                <div class="field"><label for="nt-{{ $top->id }}">New subtopic in {{ $top->name }}</label><input id="nt-{{ $top->id }}" type="text" name="name" required maxlength="120"></div>
                                <button type="submit" class="btn btn-secondary">Add subtopic</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="muted">No topics yet.</p>
                @endforelse

                @if ($canManage && $subject->status === 'active')
                    <form method="POST" action="{{ route('topics.store') }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                        <div class="field"><label for="nc-{{ $subject->id }}">New topic in {{ $subject->name }}</label><input id="nc-{{ $subject->id }}" type="text" name="name" required maxlength="120"></div>
                        <button type="submit" class="btn btn-primary">Add topic</button>
                    </form>
                @endif
            </section>
        @empty
            <div class="card empty"><h2>No subjects yet</h2><p>{{ \App\Support\Profile\Profile::current()->isSchool() ? 'Add subjects under Academics first.' : 'Add subjects under Subjects and levels first.' }}</p></div>
        @endforelse
    </div>
@endsection
