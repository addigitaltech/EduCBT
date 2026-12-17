<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleCatalog;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\School\Actions\ManageStaff;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\TeachingAssignment;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\AssignmentRequest;
use App\Http\Requests\School\StaffRequest;
use App\Support\Profile\Profile;
use App\Support\Sql\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120']]);

        $staff = User::query()
            ->where('user_type', UserType::staffFor(Profile::current()))
            ->with('roles:id,name')
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $like = Like::contains($term);
                $query->where(fn ($q) => $q->whereRaw("name like ? escape '!'", [$like])->orWhereRaw("login_id like ? escape '!'", [$like]));
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $profiles = StaffProfile::query()->whereIn('user_id', $staff->pluck('id'))->get()->keyBy('user_id');

        return view('school.staff.index', [
            'staff' => $staff,
            'profiles' => $profiles,
            'filters' => $filters,
            'pendingCount' => User::query()->where('user_type', UserType::staffFor(Profile::current()))->where('status', UserStatus::Pending->value)->count(),
        ]);
    }

    public function create(): View
    {
        return view('school.staff.create', ['roles' => $this->assignableRoles()]);
    }

    public function store(StaffRequest $request, ManageStaff $staff): RedirectResponse
    {
        [$user, $temporary] = $staff->create($request->validated(), $request->user());

        return redirect()->route('staff.show', $user)
            ->with('status', 'Staff member added.')
            ->with('temporary_password', $temporary);
    }

    public function show(User $user): View
    {
        $this->ensureStaff($user);
        $profile = StaffProfile::forUser($user);
        $session = AcademicSession::active();

        return view('school.staff.show', [
            'member' => $user->load('roles:id,name'),
            'profile' => $profile,
            'session' => $session,
            'assignments' => $session === null ? collect() : $profile->assignments()->where('session_id', $session->id)->with(['schoolClass', 'arm', 'subject'])->get(),
            'classes' => SchoolClass::query()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function update(StaffRequest $request, User $user, ManageStaff $staff): RedirectResponse
    {
        $this->ensureStaff($user);

        $staff->updateProfile($user, $request->validated(), $request->user());

        return redirect()->route('staff.show', $user)->with('status', 'Staff member saved.');
    }

    public function assign(AssignmentRequest $request, User $user, ManageStaff $staff): RedirectResponse
    {
        $this->ensureStaff($user);

        $staff->assign($user, $request->validated(), $request->user());

        return redirect()->route('staff.show', $user)->with('status', 'Assignment added.');
    }

    public function unassign(Request $request, User $user, TeachingAssignment $assignment, ManageStaff $staff): RedirectResponse
    {
        abort_unless($request->user()->can('teaching.manage'), 403);
        $this->ensureStaff($user);

        $staff->unassign($user, $assignment, $request->user());

        return redirect()->route('staff.show', $user)->with('status', 'Assignment removed.');
    }

    private function ensureStaff(User $user): void
    {
        abort_unless($user->user_type === UserType::staffFor(Profile::current()), 404);
    }

    /** @return \Illuminate\Support\Collection<int, Role> */
    private function assignableRoles()
    {
        $profile = Profile::current();

        return Role::query()->where('scope', $profile->value)->orderBy('name')->get()
            ->filter(fn (Role $role) => RoleCatalog::isAssignable($profile, $role->slug))
            ->values();
    }
}
