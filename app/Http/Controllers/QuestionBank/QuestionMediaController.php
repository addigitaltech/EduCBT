<?php

namespace App\Http\Controllers\QuestionBank;

use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Support\QuestionAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pictures are private: they are sent only to people who may see the question they belong to. */
class QuestionMediaController extends Controller
{
    public function __invoke(Request $request, QuestionMedia $media, QuestionAccess $access): BinaryFileResponse
    {
        $question = $media->version->question;

        abort_unless($access->canView($request->user(), $question), 403);
        abort_unless(Storage::disk($media->disk)->exists($media->path), 404);

        return response()->file(Storage::disk($media->disk)->path($media->path), [
            'Content-Type' => $media->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => 'inline',
        ]);
    }
}
