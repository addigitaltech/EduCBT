@extends('layouts.app')

@section('title', 'Question')

@section('content')
    @include('questions._head')

    <div class="stack-lg">
        <section class="card stack">
            <div class="row" style="justify-content: space-between; flex-wrap: wrap; gap: 0.75rem">
                <div>
                    <span class="badge {{ match ($question->status) { 'approved' => 'badge--ok', 'in_review', 'changes_requested' => 'badge--warn', default => 'badge--neutral' } }}">{{ $question->statusLabel() }}</span>
                    <span class="muted">Version {{ $current?->version_number }}@if ($question->isCentralOrigin()) · From the central bank @endif @if ($question->forked_from_uuid) · Your copy of a central question @endif</span>
                </div>
                <div class="row">
                    @if ($canEdit)<a class="btn btn-primary" href="{{ route('questions.edit', $question) }}"><i data-lucide="pencil" class="icon" aria-hidden="true"></i><span>Edit</span></a>@endif
                    @if ($canFork)
                        <form method="POST" action="{{ route('questions.fork', $question) }}">@csrf<button type="submit" class="btn btn-primary"><i data-lucide="copy" class="icon" aria-hidden="true"></i><span>Make my own copy to edit</span></button></form>
                    @endif
                    @if ($canManage && in_array($question->status, ['draft', 'changes_requested'], true))
                        <form method="POST" action="{{ route('questions.submit', $question) }}">@csrf<button type="submit" class="btn btn-secondary"><i data-lucide="send" class="icon" aria-hidden="true"></i><span>Send for review</span></button></form>
                    @endif
                    @if ($question->status === 'in_review' && ($canManage || auth()->user()->can('questions.review')))
                        <form method="POST" action="{{ route('questions.withdraw', $question) }}">@csrf<button type="submit" class="btn btn-secondary">Take out of review</button></form>
                    @endif
                    @if ($canManage && $question->status !== 'archived')
                        <form method="POST" action="{{ route('questions.archive', $question) }}">@csrf<button type="submit" class="btn btn-secondary">Archive</button></form>
                    @elseif ($canManage && $question->status === 'archived')
                        <form method="POST" action="{{ route('questions.restore', $question) }}">@csrf<button type="submit" class="btn btn-secondary">Restore</button></form>
                    @endif
                </div>
            </div>

            @if ($question->isCentralOrigin() && \App\Support\Profile\Profile::current()->isSchool())
                <p class="alert alert--info" role="note"><i data-lucide="lock" class="icon" aria-hidden="true"></i><span>This question comes from the central bank and cannot be changed here. Make your own copy if you need a different version.</span></p>
            @endif

            @include('questions._version', ['version' => $current])

            @if ($approved)
                <details class="panel">
                    <summary>The approved version in use is version {{ $approved->version_number }} (open to see it)</summary>
                    <div class="panel__body">@include('questions._version', ['version' => $approved])</div>
                </details>
            @endif
        </section>

        @if ($canReview)
            <section class="card stack">
                <h2>Review</h2>
                @if ($ownApprovalBlocked)
                    <p class="alert alert--warn" role="note">You wrote this question, so someone else must approve it. You can still send it back with a note.</p>
                @endif
                <div class="grid-2">
                    @unless ($ownApprovalBlocked)
                        <form method="POST" action="{{ route('questions.approve', $question) }}" class="stack">
                            @csrf
                            <div class="field"><label for="approve-note">Note (optional)</label><textarea id="approve-note" name="note" rows="2"></textarea></div>
                            <button type="submit" class="btn btn-primary"><i data-lucide="check" class="icon" aria-hidden="true"></i><span>Approve this version</span></button>
                        </form>
                    @endunless
                    <form method="POST" action="{{ route('questions.changes', $question) }}" class="stack">
                        @csrf
                        <div class="field"><label for="changes-note">What needs to change</label><textarea id="changes-note" name="note" rows="2" required></textarea></div>
                        <button type="submit" class="btn btn-secondary">Send back to the author</button>
                    </form>
                </div>
            </section>
        @endif

        <section class="card">
            <h2>Details</h2>
            <dl class="facts">
                <div><dt>Subject</dt><dd>{{ $question->subject->name }}</dd></div>
                <div><dt>Topic</dt><dd>{{ $question->topic?->path() ?? 'None' }}</dd></div>
                <div><dt>Level</dt><dd>{{ $question->level?->name ?? 'Any' }}</dd></div>
                <div><dt>Difficulty</dt><dd>{{ \App\Domain\QuestionBank\Models\Question::DIFFICULTIES[$question->difficulty] }}</dd></div>
                <div><dt>Rights</dt><dd>{{ \App\Domain\QuestionBank\Models\Question::RIGHTS[$question->rights_status] }}</dd></div>
                <div><dt>Written by</dt><dd>{{ $question->creator?->name ?? 'Unknown' }}</dd></div>
                <div><dt>Source</dt><dd>{{ $question->source_type ? \App\Domain\QuestionBank\Models\Question::SOURCE_TYPES[$question->source_type] : 'Not stated' }}@if ($question->source_reference) · {{ $question->source_reference }}@endif @if ($question->source_year) ({{ $question->source_year }})@endif</dd></div>
                <div><dt>Author credit</dt><dd>{{ $question->author_name ?? 'None' }}</dd></div>
                @if ($question->approved_at)<div><dt>Approved</dt><dd>{{ $question->approved_at->format('j M Y') }} by {{ $question->approver?->name ?? 'unknown' }}</dd></div>@endif
            </dl>
            @if ($question->approved_version_id !== null)
                <p class="muted">{{ $question->isRightsCleared() && $question->status !== 'archived' ? 'This question can be included in a release.' : 'This question cannot be included in a release until its rights are cleared and it is not archived.' }}</p>
            @endif
        </section>

        <section class="card card--flush">
            <h2 style="padding: 1rem 1rem 0">History</h2>
            @forelse ($question->reviews as $review)
                <div class="list-card">
                    <div>
                        <strong>{{ ['submitted' => 'Sent for review', 'approved' => 'Approved', 'changes_requested' => 'Changes requested'][$review->decision] ?? $review->decision }}</strong>
                        <span class="muted">by {{ $review->actor?->name ?? 'unknown' }}, {{ $review->decided_at->format('j M Y H:i') }}</span>
                        @if ($review->note)<p>{{ $review->note }}</p>@endif
                    </div>
                </div>
            @empty
                <div class="empty"><p>No review activity yet.</p></div>
            @endforelse
            <p class="muted" style="padding: 0 1rem 1rem">{{ $versions->count() }} {{ \Illuminate\Support\Str::plural('version', $versions->count()) }} so far.</p>
        </section>
    </div>
@endsection
