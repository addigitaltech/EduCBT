<?php

namespace App\Http\Controllers\School;

use App\Domain\School\Actions\SaveSchoolProfile;
use App\Domain\School\Models\SchoolProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\SchoolProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The School profile tab of Settings. The setup wizard uses the same action. */
class SchoolProfileController extends Controller
{
    public function edit(): View
    {
        return view('school.profile', ['profile' => SchoolProfile::currentOrNew()]);
    }

    public function update(SchoolProfileRequest $request, SaveSchoolProfile $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->file('logo'), $request->boolean('remove_logo'), $request->user());

        return redirect()->route('settings.school')->with('status', 'School profile saved.');
    }
}
