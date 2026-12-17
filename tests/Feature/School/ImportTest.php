<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\School\Imports\ImportService;
use App\Domain\School\Models\Guardian;
use App\Domain\School\Models\ImportBatch;
use App\Domain\School\Models\ImportRow;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use App\Domain\Settings\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    skipUnlessSchool();
    Storage::fake('local');
});

const STUDENT_HEADER = "Admission number,First name,Last name,Class,Arm,Guardian name,Guardian phone\n";

function csvFile(string $content, string $name = 'students.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

/** Uploads a student file and maps it with the automatic mapping. */
function uploadAndCheck(string $csv, string $kind = 'students'): ImportBatch
{
    test()->post("/imports/{$kind}", ['file' => csvFile($csv)])->assertRedirect();
    $batch = ImportBatch::query()->latest('id')->firstOrFail();

    $mapping = array_map(fn ($v) => $v === null ? '' : $v, $batch->mapping_json['mapping']);
    test()->post(route('imports.mapping', $batch), ['mapping' => $mapping])->assertRedirect();

    return $batch->fresh();
}

function importSetup(): void
{
    activeSession();
    makeClass('JSS 1', ['A', 'B']);
}

it('matches the columns of an uploaded file automatically', function (): void {
    $this->actingAs(adminUser());
    $this->post('/imports/students', ['file' => csvFile("Surname;Given name;Reg No\nBello;Amina;X1\n")])->assertRedirect();

    $batch = ImportBatch::query()->firstOrFail();
    $mapping = $batch->mapping_json['mapping'];

    expect($batch->total_rows)->toBe(1)->and($batch->status)->toBe('uploaded')
        ->and($mapping['last_name'])->toBe(0)->and($mapping['first_name'])->toBe(1)->and($mapping['admission_no'])->toBe(2);
});

it('requires the required columns to be matched', function (): void {
    $this->actingAs(adminUser());
    $this->post('/imports/students', ['file' => csvFile("Name\nAmina\n")])->assertRedirect();
    $batch = ImportBatch::query()->firstOrFail();

    $this->post(route('imports.mapping', $batch), ['mapping' => ['first_name' => 0]])->assertSessionHasErrors();
    expect($batch->fresh()->status)->toBe('uploaded');
});

it('checks every row and reports problems in plain language', function (): void {
    importSetup();
    makeStudent(['admission_no' => 'EXIST/1']);
    $this->actingAs(adminUser());

    $csv = STUDENT_HEADER
        ."GOOD/1,Amina,Bello,JSS 1,A,Mrs Bello,08011111111\n"
        .",Nobody,NoNumber,JSS 1,A,,\n"
        ."BAD/2,Ada,,JSS 1,A,,\n"
        ."BAD/3,Ben,Eze,Nowhere,A,,\n"
        ."BAD/4,Cy,Obi,JSS 1,Z,,\n"
        ."GOOD/1,Dup,InFile,JSS 1,A,,\n"
        ."EXIST/1,Already,There,JSS 1,A,,\n";

    $batch = uploadAndCheck($csv);

    expect($batch->status)->toBe('validated')
        ->and($batch->total_rows)->toBe(7)
        ->and($batch->valid_rows)->toBe(1)
        ->and($batch->error_rows)->toBe(5)
        ->and($batch->duplicate_rows)->toBe(1);

    $messages = ImportRow::query()->where('status', 'error')->get()->map(fn ($r) => implode(' ', $r->errors_json))->join(' | ');
    expect($messages)->toContain('Admission number is required')
        ->toContain('Last name is required')
        ->toContain('does not exist')
        ->toContain('Arm "Z" does not exist')
        ->toContain('more than once');

    expect(Student::query()->where('admission_no', 'GOOD/1')->exists())->toBeFalse(); // nothing saved by the check
});

it('imports everything or nothing by default', function (): void {
    importSetup();
    $this->actingAs(adminUser());

    $batch = uploadAndCheck(STUDENT_HEADER."OK/1,Amina,Bello,JSS 1,A,,\nBAD/1,,Eze,JSS 1,A,,\n");

    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    $batch->refresh();
    expect($batch->status)->toBe('failed')->and($batch->failure_reason)->toContain('nothing was imported')
        ->and(Student::query()->count())->toBe(0)
        ->and(User::query()->where('login_id', 'ok/1')->exists())->toBeFalse();
});

it('can import only the valid rows when asked, and reports the rest', function (): void {
    importSetup();
    makeStudent(['admission_no' => 'EXIST/1']);
    $this->actingAs(adminUser());

    $batch = uploadAndCheck(STUDENT_HEADER."OK/1,Amina,Bello,JSS 1,A,,\nBAD/1,,Eze,JSS 1,A,,\nEXIST/1,Old,Record,JSS 1,A,,\n");
    $before = Student::query()->count();

    $this->post(route('imports.commit', $batch), ['commit_mode' => 'valid_only'])->assertRedirect();

    $batch->refresh();
    expect($batch->status)->toBe('committed')->and($batch->committed_rows)->toBe(1)->and($batch->error_rows)->toBe(1)->and($batch->duplicate_rows)->toBe(1)
        ->and(Student::query()->count())->toBe($before + 1)
        ->and(Student::query()->where('admission_no', 'EXIST/1')->first()->first_name)->not->toBe('Old');
});

it('creates pending accounts, enrolments and shared guardians from an import', function (): void {
    importSetup();
    $this->actingAs(adminUser());

    $batch = uploadAndCheck(STUDENT_HEADER
        ."S/1,Amina,Bello,JSS 1,A,Mrs Bello,08011111111\n"
        ."S/2,Bayo,Bello,JSS 1,B,Mrs Bello,08011111111\n"
        ."S/3,Chika,Eze,,,,\n");

    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    expect(Student::query()->count())->toBe(3)
        ->and(User::query()->where('login_id', 's/1')->first()->status->value)->toBe('pending')
        ->and(StudentEnrollment::query()->where('status', 'current')->count())->toBe(2)
        ->and(Guardian::query()->count())->toBe(1)
        ->and(Student::query()->where('admission_no', 'S/3')->first()->enrollments()->count())->toBe(0);

    expect(ImportRow::query()->where('status', 'committed')->whereNotNull('entity_uuid')->count())->toBe(3);
    expect(AuditLog::query()->where('action', 'import.committed')->count())->toBe(1);
});

it('does nothing when a finished import is committed again', function (): void {
    importSetup();
    $admin = adminUser();
    $this->actingAs($admin);

    $batch = uploadAndCheck(STUDENT_HEADER."ONCE/1,Amina,Bello,JSS 1,A,,\n");
    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    app(ImportService::class)->commit($batch->fresh(), $admin);
    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertSessionHasErrors('batch');

    expect(Student::query()->where('admission_no', 'ONCE/1')->count())->toBe(1);
});

it('rolls everything back if saving fails part-way in all-or-nothing mode', function (): void {
    importSetup();
    $this->actingAs(adminUser());
    $batch = uploadAndCheck(STUDENT_HEADER."R/1,Amina,Bello,JSS 1,A,,\nR/2,Bayo,Bello,JSS 1,A,,\n");

    // A student with this login appears after the check and before the commit.
    makeStudent(['admission_no' => 'R/2']);

    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    expect($batch->fresh()->status)->toBe('failed')->and(Student::query()->where('admission_no', 'R/1')->exists())->toBeFalse();
});

it('gives a download of the rows that were not imported, safe to open in a spreadsheet', function (): void {
    importSetup();
    $this->actingAs(adminUser());
    $batch = uploadAndCheck(STUDENT_HEADER."OK/1,Amina,Bello,JSS 1,A,,\n=CMD(),Evil,,JSS 1,A,,\n");

    $csv = $this->get(route('imports.errors', $batch))->assertOk()->streamedContent();

    expect($csv)->toContain('Not imported')->toContain('Last name is required')->toContain("'=CMD()")->not->toContain('OK/1');
});

it('offers a template and refuses files that are too big, empty or the wrong type', function (): void {
    $this->actingAs(adminUser());

    $template = $this->get('/imports/students/template')->assertOk()->streamedContent();
    expect($template)->toContain('Admission number')->toContain('First name');

    app(SettingsService::class)->set('imports', 'max_rows', 2);
    $this->post('/imports/students', ['file' => csvFile("Admission number,First name,Last name\n1,a,b\n2,c,d\n3,e,f\n")])->assertSessionHasErrors('file');
    $this->post('/imports/students', ['file' => csvFile("Admission number,First name,Last name\n")])->assertSessionHasErrors('file');
    $this->post('/imports/students', ['file' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('file');
    $this->post('/imports/students', [])->assertSessionHasErrors('file');

    expect(ImportBatch::query()->count())->toBe(0);
});

it('needs the right permission for each kind of import', function (): void {
    $studentsOnly = userWith(['students.import']);

    $this->actingAs($studentsOnly)->get('/imports/students/create')->assertOk();
    $this->get('/imports/staff/create')->assertForbidden();
    $this->post('/imports/staff', ['file' => csvFile("name,login id\nA,a.a\n")])->assertForbidden();
    $this->actingAs(userWith(['students.view']))->get('/imports/students/create')->assertForbidden();
    $this->get('/imports/other/create')->assertNotFound();
});

it('stops one person from opening or changing another kind of import', function (): void {
    $this->actingAs(adminUser());
    $this->post('/imports/staff', ['file' => csvFile("Full name,Sign-in ID\nA B,a.b\n")])->assertRedirect();
    $batch = ImportBatch::query()->firstOrFail();

    $this->actingAs(userWith(['students.import']))->get(route('imports.show', $batch))->assertForbidden();
    $this->post(route('imports.commit', $batch), ['commit_mode' => 'valid_only'])->assertForbidden();
    $this->delete(route('imports.cancel', $batch))->assertForbidden();
});

it('cancels an import and removes the uploaded file', function (): void {
    $this->actingAs(adminUser());
    $this->post('/imports/students', ['file' => csvFile(STUDENT_HEADER."C/1,A,B,,,,\n")])->assertRedirect();
    $batch = ImportBatch::query()->firstOrFail();
    Storage::disk('local')->assertExists($batch->stored_path);

    $path = $batch->stored_path;
    $this->delete(route('imports.cancel', $batch))->assertRedirect();

    Storage::disk('local')->assertMissing($path);
    expect($batch->fresh()->status)->toBe('cancelled')->and($batch->fresh()->stored_path)->toBeNull();
});

it('removes old files and personal row data after the retention period', function (): void {
    importSetup();
    $this->actingAs(adminUser());
    $batch = uploadAndCheck(STUDENT_HEADER."P/1,Amina,Bello,JSS 1,A,,\n");
    $path = $batch->stored_path;

    $this->artisan('imports:prune')->assertSuccessful();
    Storage::disk('local')->assertExists($path); // too recent

    ImportBatch::query()->update(['updated_at' => now()->subDays(40)]);
    $this->artisan('imports:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing($path);
    expect(ImportRow::query()->whereNotNull('raw_json')->count())->toBe(0);
});

it('imports staff as waiting accounts and issues their sign-in details in one go', function (): void {
    $admin = adminUser();
    $this->actingAs($admin);

    $this->post('/imports/staff', ['file' => csvFile("Full name,Sign-in ID,Email,Staff number\nAde Okafor,a.okafor,a@example.test,T-1\nBisi Lawal,b.lawal,,T-2\n")])->assertRedirect();
    $batch = ImportBatch::query()->firstOrFail();
    $mapping = array_map(fn ($v) => $v === null ? '' : $v, $batch->mapping_json['mapping']);
    $this->post(route('imports.mapping', $batch), ['mapping' => $mapping])->assertRedirect();
    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    $user = User::query()->where('login_id', 'a.okafor')->firstOrFail();
    expect($user->status->value)->toBe('pending')->and($user->roles()->count())->toBe(0)
        ->and(\App\Domain\School\Models\StaffProfile::query()->where('staff_no', 'T-1')->exists())->toBeTrue();

    $response = $this->post('/staff/credentials')->assertOk()->assertSee('a.okafor')->assertSee('b.lawal');
    preg_match_all('/<td class="pw">([^<]+)<\/td>/', $response->getContent(), $m);
    expect($m[1])->toHaveCount(2);

    expect($user->fresh()->status->value)->toBe('active')->and($user->fresh()->must_change_password)->toBeTrue();
    $this->post('/staff/credentials')->assertRedirect(route('staff.index'));
});
