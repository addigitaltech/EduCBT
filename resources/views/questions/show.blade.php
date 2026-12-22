@extends('layouts.app')

@section('title', 'Question')

@section('content')
    @include('questions._head')
    @php($labels = ['question.created' => 'Created', 'question.updated' => 'Edited', 'question.version_created' => 'New version created', 'question.submitted' => 'Submitted for review', 'question.review_started' => 'Review started', 'question.approved' => 'Approved', 'question.correction_requested' => 'Changes requested', 'question.rejected' => 'Rejected', 'question.retired' => 'Retired', 'question.forked' => 'Copied from the central bank'])
    @php($neverSubmitted = $versions->every(fn ($v) => $v->status === 'draft'))

    <div class="stack-lg">
        <section class="card stack">
            <div class="row" style="justify-content: space-between; flex-wrap: wrap; gap: 0.75rem">
                <div>
                    <span class="badge {{ match ($question->status) { 'approved' => 'badge--ok', 'submitted', 'in_review', 'correction_requested' => 'badge--warn', default => 'badge--neutral' } }}">{{ $question->statusLabel() }}</span>
                    <span class="muted">{{ $question->isObjective() ? 'Objective' : 'Theory' }}@if ($question->is_locked) · From the central bank @endif @if ($question->forked_from_uuid) · Your copy of a central question @endif</span>
                </div>
                <div class="row">
                    @if ($canEdit)<a class="btn btn-primary" href="{{ route('questions.edit', $question) }}"><i data-lucide="pencil" class="icon" aria-hidden="true"></i><span>Edit</span></a>@endif
                    @if ($canFork)
                        <form method="POST" action="{{ route('questions.fork', $question) }}">@csrf<button type="submit" class="btn btn-primary"><i data-lucide="copy" class="icon" aria-hidden="true"></i><span>Make my own copy to edit</span></button></form>
                    @endif
                    @if ($canManage && in_array($question->status, ['draft', 'correction_requested'], true) && $current?->isDraft())
                        <form method="POST" action="{{ route('questions.submit', $question) }}">@csrf<button type="submit" class="btn btn-secondary"><i data-lucide="send" class="icon" aria-hidden="true"></i><span>Submit for review</span></button></form>
                    @endif
                    @if ($canManage && $question->status === 'approved')
                        <form method="POST" action="{{ route('questions.retire', $question) }}">@csrf<button type="submit" class="btn btn-secondary">Retire</button></form>
                    @endif
                    @if ($canManage && $question->status === 'draft' && $neverSubmitted)
                        <form method="POST" action="{{ route('questions.discard', $question) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-secondary">Delete draft</button></form>
                    @endif
                </div>
            </div>

            @if ($question->is_locked && \App\Support\Profile\Profile::current()->isSchool())
                <p class="alert alert--info" role="note"><i data-lucide="lock" class="icon" aria-hidden="true"></i><span>This question comes from the central bank and cannot be changed here. Make your own copy if you need a different version.</span></p>
            @endif
            @if (in_array($question->status, ['submitted', 'in_review'], true))
                <p class="alert alert--info" role="note"><i data-lucide="lock" class="icon" aria-hidden="true"></i><span>This version has been submitted and is frozen. It can only change if the reviewer sends it back.</span></p>
            @endif

            @include('questions._version', ['version' => $current])

            @if ($published)
                <details class="panel">
                    <summary>The approved version in use is version {{ $published->version_no }} (open to see it)</summary>
                    <div class="panel__body">@include('questions._version', ['version' => $published])</div>
                </details>
            @endif
        </section>

        @if ($canReview && in_array($question->status, ['submitted', 'in_review'], true))
            <section class="card stack">
                <h2>Review</h2>
                @if ($question->status === 'submitted')
                    <form method="POST" action="{{ route('questions.start_review', $question) }}">@csrf<button type="submit" class="btn btn-primary">Start review</button></form>
                @else
                    @if ($ownApprovalBlocked)
                        <p class="alert alert--warn" role="note">You wrote this question, so someone else must approve it. You can still send it back or reject it with a note.</p>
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
                        <form method="POST" action="{{ route('questions.reject', $question) }}" class="stack">
                            @csrf
                            <div class="field"><label for="reject-note">Why it is rejected</label><textarea id="reject-note" name="note" rows="2" required></textarea></div>
                            <button type="submit" class="btn btn-secondary">Reject</button>
                        </form>
                    </div>
                @endif
            </section>
        @endif

        <section class="card">
            <h2>Details</h2>
            <dl class="facts">
                <div><dt>Subject</dt><dd>{{ $question->subject->name }}</dd></div>
                <div><dt>Topic</dt><dd>{{ $question->topic?->path() ?? 'None' }}</dd></div>
                <div><dt>Level</dt><dd>{{ $question->level?->name ?? 'Any' }}</dd></div>
                <div><dt>Difficulty</dt><dd>{{ \App\Domain\QuestionBank\Models\Question::DIFFICULTIES[$question->difficulty] }}</dd></div>
                <div><dt>Examinations</dt><dd>@forelse ($question->mappings as $m){{ $m->category->name }}@if ($m->exam_year) {{ $m->exam_year }}@endif @if ($m->paper_reference) ({{ $m->paper_reference }})@endif{{ ! $loop->last ? '; ' : '' }}@empty None @endforelse</dd></div>
                <div><dt>Rights</dt><dd>{{ \App\Domain\QuestionBank\Models\Question::RIGHTS[$question->rights_status] }}@if ($question->rights_notes) · {{ $question->rights_notes }}@endif</dd></div>
                <div><dt>Written by</dt><dd>{{ $question->creator?->name ?? 'Unknown' }}</dd></div>
                <div><dt>Source</dt><dd>{{ \App\Domain\QuestionBank\Models\Question::SOURCE_TYPES[$question->source_type] ?? $question->source_type }}@if ($question->source_citation) · {{ $question->source_citation }}@endif @if ($question->source_year) ({{ $question->source_year }})@endif</dd></div>
                <div><dt>Contributor</dt><dd>{{ $question->contributor_name ?? 'None' }}</dd></div>
            </dl>
            @if ($question->published_version_no !== null)
                <p class="muted">{{ $question->isRightsCleared() && $question->status !== 'retired' ? 'This question can be included in a release.' : 'This question cannot be included in a release until its rights are cleared and it is not retired.' }}</p>
            @endif
        </section>

        <section class="card card--flush">
            <h2 style="padding: 1rem 1rem 0">Versions</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Version</th><th scope="col">Status</th><th scope="col">Content fingerprint</th></tr></thead>
                    <tbody>
                        @foreach ($versions as $v)
                            <tr><td data-label="Version">{{ $v->version_no }}</td><td data-label="Status">{{ ucfirst($v->status) }}</td><td data-label="Content fingerprint"><code>{{ $v->content_hash ? substr($v->content_hash, 0, 12) : 'not frozen yet' }}</code></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card card--flush">
            <h2 style="padding: 1rem 1rem 0">History</h2>
            @forelse ($history->filter(fn ($h) => isset($labels[$h->action])) as $entry)
                <div class="list-card">
                    <div>
                        <strong>{{ $labels[$entry->action] }}</strong>
                        <span class="muted">by {{ $entry->actor_label ?? 'unknown' }}, {{ $entry->occurred_at->format('j M Y H:i') }}</span>
                        @if (! empty($entry->after_json['note']))<p>{{ $entry->after_json['note'] }}</p>@endif
                    </div>
                </div>
            @empty
                <div class="empty"><p>No activity yet.</p></div>
            @endforelse
        </section>
    </div>
@endsection
