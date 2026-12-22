<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores images that belong to a question version on the private disk. Files are served only
 * through a permission-checked route, never from a public address. Pictures only (PNG, JPEG,
 * WebP): SVG is refused because it can carry scripts.
 */
final class QuestionMediaStore
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_STEM_IMAGES = 3;

    /** @var array<string, string> mime => extension */
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /** @param 'stem'|'option' $role */
    public function store(QuestionVersion $version, string $role, ?QuestionOption $option, UploadedFile $file, ?string $alt = null): QuestionMedia
    {
        if (! in_array($role, ['stem', 'option'], true) || ($role === 'option' && $option === null)) {
            throw new QuestionRuleViolation('That picture cannot be attached there.');
        }

        $mime = (string) $file->getMimeType();

        if (! isset(self::TYPES[$mime]) || @getimagesize($file->getRealPath()) === false) {
            throw new QuestionRuleViolation('Pictures must be PNG, JPEG or WebP images.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw new QuestionRuleViolation('Each picture must be smaller than 2 MB.');
        }

        $existing = QuestionMedia::query()->where('version_id', $version->id)->where('role', $role)
            ->when($role === 'option', fn ($q) => $q->where('option_id', $option->id))->count();

        if ($role === 'stem' && $existing >= self::MAX_STEM_IMAGES) {
            throw new QuestionRuleViolation('A question can have up to '.self::MAX_STEM_IMAGES.' pictures.');
        }

        if ($role === 'option' && $existing >= 1) {
            throw new QuestionRuleViolation('An option can have one picture. Remove the current one first.');
        }

        $uuid = (string) Str::uuid();
        $path = 'question-media/'.$uuid.'.'.self::TYPES[$mime];
        Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

        return QuestionMedia::query()->create([
            'uuid' => $uuid,
            'version_id' => $version->id,
            'option_id' => $role === 'option' ? $option->id : null,
            'role' => $role,
            'kind' => 'image',
            'path' => $path,
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'alt_text' => $alt !== null && trim($alt) !== '' ? mb_substr(trim($alt), 0, 255) : null,
            'position' => $existing,
        ]);
    }

    /** Points a new version at the same stored file as an earlier version. */
    public function copy(QuestionMedia $media, QuestionVersion $to, ?int $optionId): QuestionMedia
    {
        return QuestionMedia::query()->create([
            'uuid' => (string) Str::uuid(),
            'version_id' => $to->id,
            'option_id' => $optionId,
            'role' => $media->role,
            'kind' => $media->kind,
            'path' => $media->path,
            'mime_type' => $media->mime_type,
            'size_bytes' => $media->size_bytes,
            'sha256' => $media->sha256,
            'alt_text' => $media->alt_text,
            'position' => $media->position,
        ]);
    }

    /** Removes the record, and the file only when no other version still uses it. */
    public function remove(QuestionMedia $media): void
    {
        $path = $media->path;
        $media->delete();

        if (! QuestionMedia::query()->where('path', $path)->exists()) {
            Storage::disk('local')->delete($path);
        }
    }
}
