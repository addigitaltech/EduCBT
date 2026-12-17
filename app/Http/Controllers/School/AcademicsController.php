<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Actions\ManageSessions;
use App\Domain\Academics\Actions\ManageTerms;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Term;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\SessionRequest;
use App\Http\Requests\School\TermRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Sessions and terms. Classes and subjects have their own controllers. */
class AcademicsController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('academics.sessions');
    }

    public function sessions(): View
    {
        return view('school.academics.sessions', [
            'sessions' => AcademicSession::query()->with('terms')->newestFirst()->get(),
        ]);
    }

    public function storeSession(SessionRequest $request, ManageSessions $sessions): RedirectResponse
    {
        $sessions->save(null, $request->validated(), $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Session added. Add its terms, then make it current.');
    }

    public function updateSession(SessionRequest $request, AcademicSession $academicSession, ManageSessions $sessions): RedirectResponse
    {
        $sessions->save($academicSession, $request->validated(), $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Session saved.');
    }

    public function activateSession(\Illuminate\Http\Request $request, AcademicSession $academicSession, ManageSessions $sessions): RedirectResponse
    {
        $sessions->activate($academicSession, $request->user());

        return redirect()->route('academics.sessions')->with('status', $academicSession->name.' is now the current session.');
    }

    public function closeSession(\Illuminate\Http\Request $request, AcademicSession $academicSession, ManageSessions $sessions): RedirectResponse
    {
        $sessions->close($academicSession, $request->user());

        return redirect()->route('academics.sessions')->with('status', $academicSession->name.' is closed and kept as history.');
    }

    public function destroySession(\Illuminate\Http\Request $request, AcademicSession $academicSession, ManageSessions $sessions): RedirectResponse
    {
        $sessions->delete($academicSession, $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Session deleted.');
    }

    public function storeTerm(TermRequest $request, AcademicSession $academicSession, ManageTerms $terms): RedirectResponse
    {
        $terms->create($academicSession, $request->validated(), $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Term added.');
    }

    public function updateTerm(TermRequest $request, Term $term, ManageTerms $terms): RedirectResponse
    {
        $terms->update($term, $request->validated(), $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Term saved.');
    }

    public function activateTerm(\Illuminate\Http\Request $request, Term $term, ManageTerms $terms): RedirectResponse
    {
        $terms->activate($term, $request->user());

        return redirect()->route('academics.sessions')->with('status', $term->name.' is now the current term.');
    }

    public function destroyTerm(\Illuminate\Http\Request $request, Term $term, ManageTerms $terms): RedirectResponse
    {
        $terms->delete($term, $request->user());

        return redirect()->route('academics.sessions')->with('status', 'Term deleted.');
    }
}
