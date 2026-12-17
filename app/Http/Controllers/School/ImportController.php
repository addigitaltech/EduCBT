<?php

namespace App\Http\Controllers\School;

use App\Domain\School\Imports\ImportRegistry;
use App\Domain\School\Imports\ImportService;
use App\Domain\School\Models\ImportBatch;
use App\Domain\School\Models\ImportRow;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\ImportCommitRequest;
use App\Http\Requests\School\ImportMappingRequest;
use App\Http\Requests\School\ImportUploadRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function __construct(private ImportService $imports) {}

    public function create(Request $request, string $kind): View
    {
        $definition = $this->definition($request, $kind);

        return view('school.imports.create', [
            'kind' => $kind,
            'label' => $definition->label(),
            'columns' => $definition->columns(),
            'recent' => ImportBatch::query()->where('kind', $kind)->latest('id')->limit(5)->get(),
        ]);
    }

    public function template(Request $request, string $kind): StreamedResponse
    {
        $this->definition($request, $kind);

        return Response::streamDownload(function () use ($kind): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $this->imports->templateHeaders($kind), ',', '"', '\\');
            fputcsv($out, $this->imports->templateExample($kind), ',', '"', '\\');
            fclose($out);
        }, $kind.'-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(ImportUploadRequest $request, string $kind): RedirectResponse
    {
        $batch = $this->imports->start($kind, $request->file('file'), $request->user());

        return redirect()->route('imports.show', $batch)->with('status', 'File uploaded. Check that each column is matched correctly.');
    }

    public function show(Request $request, ImportBatch $batch): View
    {
        $definition = $this->definition($request, $batch->kind);

        return view('school.imports.show', [
            'batch' => $batch,
            'definition' => $definition,
            'columns' => $definition->columns(),
            'headers' => $batch->mapping_json['headers'] ?? [],
            'mapping' => $batch->mapping_json['mapping'] ?? [],
            'problems' => $batch->rows()->whereIn('status', [ImportRow::ERROR, ImportRow::DUPLICATE])->limit(50)->get(),
            'previewRows' => $batch->rows()->where('status', ImportRow::VALID)->limit(5)->get(),
        ]);
    }

    public function mapping(ImportMappingRequest $request, ImportBatch $batch): RedirectResponse
    {
        $this->imports->mapAndValidate($batch, (array) $request->input('mapping', []), $request->user());

        return redirect()->route('imports.show', $batch)->with('status', 'Your file was checked. Review the result below.');
    }

    public function commit(ImportCommitRequest $request, ImportBatch $batch): RedirectResponse
    {
        $this->imports->queueCommit($batch, $request->validated('commit_mode'), $request->user());

        return redirect()->route('imports.show', $batch)->with('status', 'Import started. This page shows the result when it finishes.');
    }

    public function errors(Request $request, ImportBatch $batch): StreamedResponse
    {
        $this->definition($request, $batch->kind);
        $lines = $this->imports->errorReport($batch);

        return Response::streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '\\');
            }
            fclose($out);
        }, 'import-problems.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function cancel(Request $request, ImportBatch $batch): RedirectResponse
    {
        $this->definition($request, $batch->kind);

        $this->imports->cancel($batch, $request->user());

        return redirect()->route('imports.create', $batch->kind)->with('status', 'Import cancelled and the uploaded file removed.');
    }

    private function definition(Request $request, string $kind): \App\Domain\School\Imports\ImportDefinition
    {
        $definition = ImportRegistry::make($kind);

        abort_unless($request->user()->can($definition->permission()), 403);

        return $definition;
    }
}
