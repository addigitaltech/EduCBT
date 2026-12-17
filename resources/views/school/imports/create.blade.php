@extends('layouts.app')

@section('title', 'Import '.strtolower($label))

@section('content')
    <div class="page-header">
        <div><h1>Import {{ strtolower($label) }}</h1><p>{{ $kind === 'questions' ? 'Add many questions at once from a CSV file.' : 'Add many people at once from a CSV file.' }}</p></div>
        <a class="btn btn-secondary" href="{{ match ($kind) { 'students' => route('students.index'), 'questions' => route('questions.index'), default => route('staff.index') } }}">Back</a>
    </div>

    <div class="stack-lg" style="max-width: 44rem">
        <section class="card stack">
            <h2>1. Get the template</h2>
            <p>Fill in the template in a spreadsheet program, then save it as <strong>CSV</strong>. Columns marked required must be filled in for every row.</p>
            <ul style="margin: 0; padding-left: 1.25rem">
                @foreach ($columns as $column)<li>{{ $column['label'] }}@if ($column['required']) <strong>(required)</strong>@endif</li>@endforeach
            </ul>
            <p><a class="btn btn-secondary" href="{{ route('imports.template', $kind) }}"><i data-lucide="download" class="icon" aria-hidden="true"></i><span>Download template</span></a></p>
        </section>

        <form method="POST" action="{{ route('imports.store', $kind) }}" enctype="multipart/form-data" class="card stack" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <h2>2. Upload your file</h2>
            <div class="field">
                <label for="file">CSV file</label>
                <input id="file" type="file" name="file" accept=".csv,text/csv,text/plain" required>
                <p class="hint">Up to 2 MB. You will check the result before anything is saved.</p>
                @error('file')<p class="error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="row"><button type="submit" class="btn btn-primary" :disabled="busy"><span x-text="busy ? 'Uploading...' : 'Upload and check'">Upload and check</span></button></div>
        </form>

        @if ($recent->isNotEmpty())
            <section class="card card--flush">
                <div class="list-card"><h2>Recent imports</h2></div>
                @foreach ($recent as $batch)
                    <div class="list-card">
                        <div><strong>{{ $batch->file_name }}</strong><p class="muted">{{ $batch->created_at->timezone(config('profile.display_timezone'))->format('d M Y, H:i') }} &middot; {{ ucfirst($batch->status) }}</p></div>
                        <a href="{{ route('imports.show', $batch) }}">Open</a>
                    </div>
                @endforeach
            </section>
        @endif
    </div>
@endsection
