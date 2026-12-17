<?php

namespace App\Domain\School\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\SchoolProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class SaveSchoolProfile
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?UploadedFile $logo, bool $removeLogo, User $actor): SchoolProfile
    {
        $profile = SchoolProfile::currentOrNew();
        $before = $profile->only(['name', 'short_name', 'address', 'phone', 'email', 'time_zone']);

        $profile->fill([
            'name' => $data['name'],
            'short_name' => $data['short_name'] ?? null,
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'time_zone' => $data['time_zone'] ?? 'Africa/Lagos',
        ]);

        if ($removeLogo && $profile->logo_path !== null) {
            Storage::disk('public')->delete($profile->logo_path);
            $profile->logo_path = null;
        }

        if ($logo !== null) {
            if ($profile->logo_path !== null) {
                Storage::disk('public')->delete($profile->logo_path);
            }

            // The stored name is chosen by the server, never taken from the upload.
            $profile->logo_path = $logo->storeAs('branding', 'logo-'.bin2hex(random_bytes(6)).'.'.$logo->extension(), 'public');
        }

        $profile->save();

        $this->audit->record('school.profile_saved', 'school_profile', null, $before, $profile->only(['name', 'short_name', 'address', 'phone', 'email', 'time_zone']), $actor);

        return $profile;
    }
}
