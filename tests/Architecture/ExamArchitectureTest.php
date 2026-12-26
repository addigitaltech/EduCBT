<?php

use Illuminate\Support\Facades\File;

/*
 * The answer key must stay out of everything a candidate touches while an exam is taken.
 * These checks read the source, so adding a reader of the key to the wrong place fails the build.
 */

function sourcesMentioning(string $needle): array
{
    return collect(File::allFiles(app_path()))
        ->filter(fn ($file) => str_contains($file->getContents(), $needle))
        ->map(fn ($file) => str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()))
        ->map(fn ($path) => str_replace('\\', '/', $path))
        ->sort()->values()->all();
}

it('lets only marking, snapshotting and the post-exam feedback page read the answer key', function (): void {
    expect(sourcesMentioning('ExamAttemptKey'))->toBe([
        'app/Domain/Exams/Actions/FeedbackBuilder.php',
        'app/Domain/Exams/Actions/ObjectiveMarker.php',
        'app/Domain/Exams/Actions/SnapshotBuilder.php',
        'app/Domain/Exams/Models/ExamAttemptKey.php',
    ]);

    expect(sourcesMentioning('exam_attempt_keys'))->toBe(['app/Domain/Exams/Models/ExamAttemptKey.php']);
});

it('keeps the live exam controller and the attempt runner free of any reference to keys or feedback', function (): void {
    foreach (['app/Http/Controllers/Student/AttemptController.php', 'app/Domain/Exams/Actions/AttemptRunner.php', 'app/Http/Controllers/Student/ExamController.php'] as $file) {
        $source = file_get_contents(base_path($file));

        foreach (['ExamAttemptKey', 'FeedbackBuilder', 'correct_option', 'expected_answer', 'rubric', 'explanation_snapshot', 'attemptKey'] as $forbidden) {
            expect($source)->not->toContain($forbidden, "{$file} must not mention {$forbidden}");
        }
    }
});

it('reads the key for a candidate only in the completion page, after hand-in', function (): void {
    expect(sourcesMentioning('FeedbackBuilder'))->toBe([
        'app/Domain/Exams/Actions/FeedbackBuilder.php',
        'app/Http/Controllers/Student/CompletionController.php',
    ]);
});

it('keeps database access out of the examination controllers', function (): void {
    foreach (['app/Http/Controllers/School/ExamController.php', 'app/Http/Controllers/Student/AttemptController.php', 'app/Http/Controllers/Student/ExamController.php', 'app/Http/Controllers/Student/CompletionController.php'] as $file) {
        expect(file_get_contents(base_path($file)))->not->toContain('Facades\\DB')->not->toContain('DB::');
    }
});
