@extends('layouts.app')

@section('title', 'Import '.$batch->file_name)

@section('content')
    <div class="page-header">
        <div><h1>Import: {{ $batch->file_name }}</h1><p>{{ $definition->label() }} &middot; {{ $batch->total_rows }} {{ \Illuminate\Support\Str::plural('row', $batch->total_rows) }}</p></div>
        <a class="btn btn-secondary" href="{{ route('imports.create', $batch->kind) }}">Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert--bad" role="alert"><div>@foreach (array_unique($errors->all()) as $m)<p>{{ $m }}</p>@endforeach</div></div>
    @endif

    <div class="stack-lg" style="max-width: 48rem">
        @if ($batch->status === 'committed')
            <div class="alert alert--ok" role="status">
                <i data-lucide="circle-check" class="icon" aria-hidden="true"></i>
                <div class="stack">
                    <p><strong>Import finished.</strong> {{ $batch->committed_rows }} added, {{ $batch->duplicate_rows }} already existed (skipped), {{ $batch->error_rows }} not imported.</p>
                    @if ($batch->kind === 'students')<p>The new students cannot sign in yet. Issue their sign-in details from <a href="{{ route('students.credentials.form') }}">Student sign-in details</a>.</p>@elseif ($batch->kind === 'questions')<p>The new questions are drafts. Open the <a href="{{ route('questions.index') }}">question bank</a> to check them and send them for review.</p>@else<p>The new staff cannot sign in yet. Create their sign-in details from <a href="{{ route('staff.index') }}">Staff</a>.</p>@endif
                </div>
            </div>
        @elseif ($batch->status === 'failed')
            <div class="alert alert--bad" role="alert"><div><strong>Nothing was imported.</strong> {{ $batch->failure_reason }}</div></div>
        @elseif ($batch->status === 'cancelled')
            <div class="alert alert--warn"><div>This import was cancelled.</div></div>
        @endif

        @if (in_array($batch->status, ['uploaded', 'validated'], true))
            <form method="POST" action="{{ route('imports.mapping', $batch) }}" class="card stack" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <h2>Match your columns</h2>
                <p class="muted">We matched your columns automatically. Check them and change any that are wrong.</p>
                @foreach ($columns as $field => $column)
                    <div class="field">
                        <label for="map-{{ $field }}">{{ $column['label'] }}@if ($column['required']) <strong>(required)</strong>@else <span class="optional">(optional)</span>@endif</label>
                        <select id="map-{{ $field }}" name="mapping[{{ $field }}]">
                            <option value="">Not in my file</option>
                            @foreach ($headers as $index => $header)<option value="{{ $index }}" @selected((string) old('mapping.'.$field, $mapping[$field] ?? '') === (string) $index)>{{ $header }}</option>@endforeach
                        </select>
                        @error('mapping.'.$field)<p class="error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="row">
                    <button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Checking...' : 'Check my file'">Check my file</span></button>
                </div>
            </form>
        @endif

        @if ($batch->status === 'validated' || $batch->status === 'committed' || $batch->status === 'failed')
            <section class="card stack">
                <h2>Result of the check</h2>
                <dl class="facts">
                    <div><dt>Ready to import</dt><dd>{{ $batch->valid_rows }}</dd></div>
                    <div><dt>Already exist (skipped)</dt><dd>{{ $batch->duplicate_rows }}</dd></div>
                    <div><dt>Have problems</dt><dd>{{ $batch->error_rows }}</dd></div>
                </dl>

                @if ($previewRows->isNotEmpty())
                    <details class="panel"><summary>Preview the first rows</summary>
                        <div class="panel__body table-wrap"><table class="table"><thead><tr>@foreach (array_keys($columns) as $field)<th scope="col">{{ $columns[$field]['label'] }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($previewRows as $row)<tr>@foreach (array_keys($columns) as $field)<td data-label="{{ $columns[$field]['label'] }}">{{ $row->raw_json[$field] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                    </details>
                @endif

                @if ($problems->isNotEmpty())
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th scope="col">Row</th><th scope="col">Result</th><th scope="col">What to fix</th></tr></thead>
                            <tbody>
                                @foreach ($problems as $row)
                                    <tr><td data-label="Row">{{ $row->row_number }}</td><td data-label="Result">{{ $row->status === 'error' ? 'Not imported' : 'Already exists' }}</td><td data-label="What to fix">{{ implode(' ', $row->errors_json ?? []) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($batch->error_rows + $batch->duplicate_rows > $problems->count())<p class="muted">Showing the first {{ $problems->count() }}. Download the full list below.</p>@endif
                    <p><a class="btn btn-secondary" href="{{ route('imports.errors', $batch) }}"><i data-lucide="download" class="icon" aria-hidden="true"></i><span>Download the problem list</span></a></p>
                @endif
            </section>
        @endif

        @if ($batch->status === 'validated' && $batch->valid_rows > 0)
            <form method="POST" action="{{ route('imports.commit', $batch) }}" class="card stack" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <h2>Import</h2>
                <fieldset>
                    <legend>How should we import?</legend>
                    <label class="check"><input type="radio" name="commit_mode" value="all_or_nothing" @checked(old('commit_mode', 'all_or_nothing') === 'all_or_nothing')><span>All or nothing (recommended)<small>If any row has a problem, nothing is imported. Fix the file and upload it again.</small></span></label>
                    <label class="check"><input type="radio" name="commit_mode" value="valid_only" @checked(old('commit_mode') === 'valid_only')><span>Import only the valid rows<small>Rows with problems are skipped and listed in the problem list.</small></span></label>
                </fieldset>
                <div class="row"><button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Starting...' : 'Import now'">Import now</span></button></div>
            </form>
        @elseif ($batch->status === 'validated')
            <div class="alert alert--warn"><div>There are no valid rows to import. Fix the problems and upload the file again.</div></div>
        @endif

        @if (in_array($batch->status, ['uploaded', 'validated'], true))
            <form method="POST" action="{{ route('imports.cancel', $batch) }}" x-data @submit="if (! confirm('Cancel this import and remove the uploaded file?')) $event.preventDefault()">
                @csrf @method('DELETE')<button type="submit" class="btn btn-danger">Cancel this import</button>
            </form>
        @endif
    </div>
@endsection
