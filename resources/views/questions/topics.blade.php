@extends('layouts.app')

@section('title', 'Categories and topics')

@section('content')
    @include('questions._head')
    @php($canManage = auth()->user()->can('topics.manage'))
    @php($isSchool = \App\Support\Profile\Profile::current()->isSchool())

    <div class="stack-lg">
        <p class="muted">Each subject has categories (for example "Algebra"), and each category has topics (for example "Quadratic equations"). A question belongs to one category or topic.</p>

        @forelse ($subjects as $subject)
            @php($cats = $categories->get($subject->id, collect()))
            <section class="card stack">
                <h2>{{ $subject->name }}</h2>
                @forelse ($cats as $category)
                    <div class="stack">
                        <div class="list-card" style="padding-left: 0; padding-right: 0">
                            <div>
                                <strong>{{ $category->name }}</strong>
                                @if ($category->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                                @if ($category->origin === 'central' && $isSchool)<span class="badge badge--neutral">Central</span>@endif
                                <span class="muted">{{ $category->questions_count }} {{ \Illuminate\Support\Str::plural('question', $category->questions_count) }}</span>
                            </div>
                            @if ($canManage && ! ($category->origin === 'central' && $isSchool))
                                <div class="row">
                                    <details class="panel">
                                        <summary>Rename</summary>
                                        <form method="POST" action="{{ route('topics.update', $category) }}" class="panel__body stack" style="min-width: 16rem">
                                            @csrf @method('PUT')
                                            <div class="field"><label for="cn-{{ $category->id }}">Name</label><input id="cn-{{ $category->id }}" type="text" name="name" value="{{ $category->name }}" required maxlength="120"></div>
                                            <button type="submit" class="btn btn-primary">Save</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('topics.status', $category) }}">@csrf<input type="hidden" name="status" value="{{ $category->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $category->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                                </div>
                            @endif
                        </div>
                        <ul style="margin: 0; padding-left: 1.25rem">
                            @foreach ($category->children as $topic)
                                <li>
                                    {{ $topic->name }} <span class="muted">({{ $topic->questions_count }})</span>
                                    @if ($topic->status === 'archived')<span class="badge badge--neutral">Archived</span>@endif
                                    @if ($canManage && ! ($topic->origin === 'central' && $isSchool))
                                        <details class="panel" style="display: inline-block; vertical-align: middle">
                                            <summary>Rename</summary>
                                            <form method="POST" action="{{ route('topics.update', $topic) }}" class="panel__body stack" style="min-width: 16rem">
                                                @csrf @method('PUT')
                                                <div class="field"><label for="tn-{{ $topic->id }}">Name</label><input id="tn-{{ $topic->id }}" type="text" name="name" value="{{ $topic->name }}" required maxlength="120"></div>
                                                <button type="submit" class="btn btn-primary">Save</button>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('topics.status', $topic) }}" style="display: inline">@csrf<input type="hidden" name="status" value="{{ $topic->status === 'archived' ? 'active' : 'archived' }}"><button type="submit" class="btn btn-secondary">{{ $topic->status === 'archived' ? 'Make active' : 'Archive' }}</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($canManage && $category->status === 'active')
                            <form method="POST" action="{{ route('topics.store') }}" class="inline-form">
                                @csrf
                                <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                                <input type="hidden" name="parent_id" value="{{ $category->id }}">
                                <div class="field"><label for="nt-{{ $category->id }}">New topic in {{ $category->name }}</label><input id="nt-{{ $category->id }}" type="text" name="name" required maxlength="120"></div>
                                <button type="submit" class="btn btn-secondary">Add topic</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="muted">No categories yet.</p>
                @endforelse

                @if ($canManage && $subject->status === 'active')
                    <form method="POST" action="{{ route('topics.store') }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                        <div class="field"><label for="nc-{{ $subject->id }}">New category in {{ $subject->name }}</label><input id="nc-{{ $subject->id }}" type="text" name="name" required maxlength="120"></div>
                        <button type="submit" class="btn btn-primary">Add category</button>
                    </form>
                @endif
            </section>
        @empty
            <div class="card empty"><h2>No subjects yet</h2><p>{{ $isSchool ? 'Add subjects under Academics first.' : 'Add subjects under Subjects and levels first.' }}</p></div>
        @endforelse
    </div>
@endsection
