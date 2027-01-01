<?php

use App\Domain\School\Actions\ManageStaff;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    skipUnlessSchool();
});

/** One class, one subject, two students and a teacher assigned to them. */
function resultSetup(): array
{
    $session = activeSession();
    $class = makeClass('JSS 1', ['A']);
    $subject = makeSubject();
    $students = collect([makeStudent(), makeStudent()]);
    $enrolments = $students->map(fn ($s) => enrolStudent($s, $class->arms->first())->id)->all();
    $teacher = userWith(['results.view', 'results.enter']);
    app(ManageStaff::class)->assign($teacher, ['class_id' => $class->id, 'arm_id' => null, 'subject_id' => $subject->id, 'kind' => 'subject_teacher'], adminUser());

    $component = DB::table('assessment_components')->insertGetId(['code' => 'exam', 'name' => 'Exam', 'max_mark' => 100]);
    $term = DB::table('terms')->where('session_id', $session->id)->value('id');
    $sheet = DB::table('score_sheets')->insertGetId(['term_id' => $term, 'class_id' => $class->id, 'subject_id' => $subject->id, 'component_id' => $component]);

    return compact('class', 'term', 'sheet', 'enrolments', 'teacher');
}

it('takes scores from entry to report cards and audits each step', function (): void {
    ['class' => $class, 'term' => $term, 'sheet' => $sheet, 'enrolments' => [$one, $two], 'teacher' => $teacher] = resultSetup();
    $rows = [$one => ['score' => 80, 'status' => 'entered'], $two => ['score' => null, 'status' => 'absent']];

    $this->actingAs($teacher)->get(route('results.sheets.show', $sheet))->assertOk();
    $this->put(route('results.sheets.update', $sheet), ['rows' => $rows, 'submit' => 1])->assertSessionHasNoErrors();
    expect(DB::table('score_sheets')->where('id', $sheet)->value('status'))->toBe('submitted');

    $this->actingAs(adminUser())->post(route('results.sheets.review', $sheet), ['decision' => 'approve'])->assertSessionHasNoErrors();
    $this->post(route('results.compute'), ['term_id' => $term, 'class_id' => $class->id])->assertSessionHasNoErrors();
    $version = DB::table('result_versions')->first();
    $computed = json_decode($version->rows, true);
    expect($computed[$one]['position'])->toBe(1)->and($computed[$two]['average'])->toBeNull();

    $this->put(route('results.remarks.save', $version->id), ['rows' => [$one => ['teacher_remark' => 'Well done', 'ratings' => ['conduct' => 4]]]])->assertSessionHasNoErrors();
    $this->post(route('results.approve', $version->id))->assertSessionHasNoErrors();
    $this->get(route('results.cards', $version->id))->assertOk()->assertSee('Well done');
    $this->get(route('results.remarks', $version->id))->assertStatus(409);

    foreach (['results.scores_saved', 'results.sheet_submitted', 'results.sheet_approved', 'results.computed', 'results.remarks_saved', 'results.approved'] as $action) {
        $this->assertDatabaseHas('audit_logs', ['action' => $action]);
    }
});

it('hides a sheet from a teacher who is not assigned to it', function (): void {
    ['sheet' => $sheet] = resultSetup();

    $this->actingAs(userWith(['results.view', 'results.enter']))->get(route('results.sheets.show', $sheet))->assertNotFound();
});

it('rejects a score above the component maximum', function (): void {
    ['sheet' => $sheet, 'enrolments' => [$one], 'teacher' => $teacher] = resultSetup();

    $this->actingAs($teacher)->put(route('results.sheets.update', $sheet), ['rows' => [$one => ['score' => 101, 'status' => 'entered']]])->assertSessionHasErrors('rows');
    expect(DB::table('score_entries')->count())->toBe(0);
});
