<?php

namespace Tests\Feature;

use App\Models\CooperatingTeacher;
use App\Models\Coordinator;
use App\Models\CtEvaluation;
use App\Models\CtFormVersion;
use App\Models\Deployment;
use App\Models\FieldStudyFormSchedule;
use App\Models\FieldStudySchoolGrade;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Cooperating Teacher evaluation form: made by the Coordinator, filled and signed on screen. */
class CtEvaluationFormTest extends TestCase
{
    use RefreshDatabase;

    private const YEAR = '2026-2027';

    private Student $student;
    private User $teacherUser;
    private User $coordinatorUser;
    private User $supervisorUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $school = PartnerSchool::create([
            'school_name' => 'North High School', 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'Pablo Principal',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);

        $this->student = Student::create([
            'user_id' => $this->user('student')->id, 'student_number' => '2021-0001', 'reference_number' => '2021-0001',
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'X',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);

        $this->supervisorUser = $this->user('supervisor');
        $sup = Supervisor::create(['user_id' => $this->supervisorUser->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);

        Deployment::create([
            'student_id' => $this->student->id, 'partner_school_id' => $school->id, 'supervisor_id' => $sup->id,
            'program' => 'Field Study', 'school_year' => self::YEAR, 'semester' => '1st Semester',
            'deployment_date' => '2026-09-01', 'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
        ]);

        FieldStudyFormSchedule::create(['partner_school_id' => $school->id, 'opens_on' => '2020-01-01', 'supervisor_id' => $sup->id]);

        $this->teacherUser = $this->user('cooperating_teacher');
        CooperatingTeacher::create(['user_id' => $this->teacherUser->id, 'partner_school_id' => $school->id, 'first_name' => 'Tina', 'last_name' => 'Teacher', 'status' => true]);

        $this->coordinatorUser = $this->user('coordinator');
        Coordinator::create(['user_id' => $this->coordinatorUser->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function signature(): string
    {
        $img = imagecreatetruecolor(200, 80);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 5, 70, 190, 10, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    private function photo(): string
    {
        $img = imagecreatetruecolor(300, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 240, 240, 240));
        ob_start();
        imagejpeg($img);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }

    /** Full marks on every criterion, or the given points. */
    private function payload(?float $each = null, array $override = []): array
    {
        $version = CtFormVersion::currentOrDefault();
        $scores  = [];
        foreach ($version->criteria as $c) {
            $scores[$c->id] = $each ?? $c->points;
        }

        return array_replace([
            'evaluated_on' => '2026-11-20', 'grade_level_observed' => 'Grade 7', 'subject_code' => 'FS 101',
            'scores' => $scores, 'comment' => 'Good job.',
            'teacher_signature' => $this->signature(), 'principal_signature' => $this->signature(), 'confirm' => 1,
        ], $override);
    }

    public function test_the_default_form_is_the_paper_form_and_adds_up_to_100(): void
    {
        $v = CtFormVersion::currentOrDefault();

        $this->assertSame(100, $v->totalPoints());
        $this->assertCount(7, $v->criteria);
        $this->assertSame('FIELD STUDY PROGRAM', $v->subtitle);
        $this->assertSame(2, $v->blocks()->count());
    }

    public function test_the_teacher_submits_signs_and_the_total_becomes_the_school_grade(): void
    {
        $url = route('teacher.field-study.save', $this->student);

        $this->actingAs($this->teacherUser)->get(route('teacher.field-study.form', $this->student))
            ->assertOk()->assertSee('Attendance/Punctuality')->assertSee('Cooperating Principal');

        $this->actingAs($this->teacherUser)->post($url, $this->payload(null, ['comment' => 'Great.']))->assertSessionHasNoErrors();

        $form = FieldStudySchoolGrade::where('student_id', $this->student->id)->first();
        $this->assertEquals(100, (float) $form->school_grade);
        $this->assertNull($form->form_photo_path);
        $this->assertTrue($form->isComplete());

        $ev = CtEvaluation::where('student_id', $this->student->id)->first();
        $this->assertSame('Pablo Principal', $ev->principal_name);
        $this->assertNotNull($ev->principal_signature_path);
        $this->assertNotNull($ev->teacher_signature_path);
        $this->assertCount(7, $ev->scores);

        // After submitting, the teacher sees the signed sheet and the edit form.
        $this->actingAs($this->teacherUser)->get(route('teacher.field-study.form', $this->student))
            ->assertOk()->assertSee('Print form')->assertSee('Office of the Field Study and Internship');
    }

    public function test_one_missing_signature_is_refused_without_a_photo(): void
    {
        $this->actingAs($this->teacherUser)
            ->post(route('teacher.field-study.save', $this->student), $this->payload(null, ['principal_signature' => '']))
            ->assertSessionHasErrors('photo_data');

        $this->assertSame(0, CtEvaluation::count());
    }

    public function test_the_subject_code_comes_from_the_student_record_not_the_teacher(): void
    {
        \App\Models\ProgramBlock::create(['program' => 'BPED', 'name' => '1']);

        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload(null, ['subject_code' => 'HACKED']));

        $this->assertSame($this->student->fresh()->block_course_code, CtEvaluation::first()->subject_code);
        $this->assertNotSame('HACKED', CtEvaluation::first()->subject_code);
    }

    public function test_without_signatures_a_photo_is_required_and_with_a_photo_it_is_accepted(): void
    {
        $url = route('teacher.field-study.save', $this->student);
        $none = ['teacher_signature' => '', 'principal_signature' => ''];

        $this->actingAs($this->teacherUser)->post($url, $this->payload(null, $none))->assertSessionHasErrors('photo_data');
        // only one signature is not enough either
        $this->actingAs($this->teacherUser)->post($url, $this->payload(null, ['principal_signature' => '']))->assertSessionHasErrors('photo_data');
        $this->assertSame(0, CtEvaluation::count());

        $this->actingAs($this->teacherUser)->post($url, $this->payload(null, $none + ['photo_data' => $this->photo()]))->assertSessionHasNoErrors();

        $form = FieldStudySchoolGrade::first();
        $this->assertNotNull($form->form_photo_path);
        $this->assertTrue($form->isComplete());
        $this->assertNull(CtEvaluation::first()->teacher_signature_path);
    }

    public function test_a_photo_is_optional_when_both_signatures_are_given(): void
    {
        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload(null, ['photo_data' => $this->photo()]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(FieldStudySchoolGrade::first()->form_photo_path);
        $this->assertNotNull(CtEvaluation::first()->principal_signature_path);
    }

    public function test_points_cannot_go_over_a_criterions_maximum(): void
    {
        $payload = $this->payload(5);
        $first   = array_key_first($payload['scores']);
        $payload['scores'][$first] = 41;

        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $payload)
            ->assertSessionHasErrors("scores.$first");
    }

    public function test_the_teacher_can_edit_until_confirmed_and_the_grade_follows(): void
    {
        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload(5));
        $this->assertEquals(35, (float) FieldStudySchoolGrade::first()->school_grade);   // 5 x 7

        $this->actingAs($this->teacherUser)
            ->put(route('teacher.field-study.update', $this->student), $this->payload(10, ['teacher_signature' => '', 'principal_signature' => '']))
            ->assertSessionHasNoErrors();

        $this->assertEquals(70, (float) FieldStudySchoolGrade::first()->school_grade);

        FieldStudySchoolGrade::first()->forceFill(['confirmed_at' => now()])->save();

        $this->actingAs($this->teacherUser)
            ->put(route('teacher.field-study.update', $this->student), $this->payload(1, ['teacher_signature' => '', 'principal_signature' => '']))
            ->assertSessionHas('error');
        $this->assertEquals(70, (float) FieldStudySchoolGrade::first()->school_grade);
    }

    public function test_the_coordinator_sees_the_signed_sheet_and_it_can_be_printed(): void
    {
        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload());

        $this->actingAs($this->coordinatorUser)->get(route('coordinator.field-study-forms.show', $this->student))
            ->assertOk()->assertSee('Signed evaluation form')->assertSee('Print form')
            ->assertSee('data:image/png;base64', false)->assertSee('FS Subject code', false);
    }

    /** The form in the editor, as a request body. */
    private function draftBody(array $over = [], ?callable $rows = null): array
    {
        $draft = CtFormVersion::draft();
        $list  = $draft->criteria->map->only(['section', 'name', 'description', 'points'])->all();
        if ($rows) { $list = $rows($list); }

        return array_replace([
            'action' => 'save', 'stamp' => (string) $draft->updated_at->timestamp, 'name' => $draft->name,
            'title' => $draft->title, 'subtitle' => $draft->subtitle, 'direction' => $draft->direction,
            'principal_heading' => $draft->principal_heading, 'teacher_signature_label' => $draft->teacher_signature_label,
            'principal_signature_label' => $draft->principal_signature_label, 'criteria' => $list,
        ], $over);
    }

    private function startDraft(): void
    {
        $this->actingAs($this->supervisorUser)->post(route('supervisor.field-study-forms.template.draft.start'))
            ->assertRedirect(route('supervisor.field-study-forms.template.draft'));
    }

    public function test_the_page_shows_the_form_in_use_and_starts_with_the_paper_form(): void
    {
        $this->actingAs($this->supervisorUser)->get(route('supervisor.field-study-forms.template'))
            ->assertOk()->assertSee('In use')->assertSee('Attendance/Punctuality')->assertSee('Edit form');

        $this->assertSame(1, CtFormVersion::published()->count());
    }

    public function test_editing_happens_on_a_draft_and_the_form_in_use_does_not_change_until_published(): void
    {
        $this->startDraft();
        $this->assertSame(1, CtFormVersion::where('status', 'draft')->count());

        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'),
            $this->draftBody(['title' => 'CHANGED TITLE']))->assertSessionHasNoErrors();

        $this->assertSame('CHANGED TITLE', CtFormVersion::draft()->title);
        $this->assertSame('EVALUATION FORM', CtFormVersion::current()->title);
    }

    public function test_a_draft_can_be_saved_unfinished_but_cannot_be_published_unless_it_adds_up_to_100(): void
    {
        $this->startDraft();
        $over = $this->draftBody([], function ($rows) { $rows[0]['points'] = 50; return $rows; });

        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'), $over)->assertSessionHasNoErrors();
        $this->assertSame(110, CtFormVersion::draft()->totalPoints());

        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'), $this->draftBody(['action' => 'publish']))
            ->assertSessionHasErrors('criteria');
        $this->assertSame(1, CtFormVersion::published()->count());
    }

    public function test_publishing_updates_the_form_in_place_when_no_teacher_used_it_yet(): void
    {
        $this->startDraft();
        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'),
            $this->draftBody(['action' => 'publish', 'title' => 'EVALUATION FORM 2']))->assertSessionHasNoErrors();

        $this->assertSame(1, CtFormVersion::published()->count());
        $this->assertNull(CtFormVersion::draft());
        $this->assertSame('EVALUATION FORM 2', CtFormVersion::current()->title);
    }

    public function test_publishing_after_use_makes_a_new_version_and_filled_forms_keep_theirs(): void
    {
        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload());
        $oldId = CtEvaluation::first()->ct_form_version_id;

        $this->startDraft();
        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'),
            $this->draftBody(['action' => 'publish', 'name' => 'Version two'], function ($rows) { $rows[0]['name'] = 'I. Attendance (new wording)'; return $rows; }))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, CtFormVersion::published()->count());
        $this->assertSame('Version two', CtFormVersion::current()->name);
        $this->assertSame($oldId, CtEvaluation::first()->ct_form_version_id);
        $this->assertNotSame($oldId, CtFormVersion::current()->id);
    }

    public function test_an_older_version_can_be_used_again_and_renamed(): void
    {
        $this->actingAs($this->teacherUser)->post(route('teacher.field-study.save', $this->student), $this->payload());
        $first = CtFormVersion::current();

        $this->startDraft();
        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'),
            $this->draftBody(['action' => 'publish', 'name' => 'Newer']));
        $this->assertSame('Newer', CtFormVersion::current()->name);

        $this->actingAs($this->supervisorUser)->get(route('supervisor.field-study-forms.template.versions.show', $first))->assertOk()->assertSee('Use this version');
        $this->actingAs($this->supervisorUser)->post(route('supervisor.field-study-forms.template.versions.activate', $first))->assertSessionHas('success');
        $this->assertSame($first->id, CtFormVersion::current()->id);

        $this->actingAs($this->supervisorUser)->patch(route('supervisor.field-study-forms.template.versions.rename', $first), ['name' => 'School year 2026'])
            ->assertSessionHasNoErrors();
        $this->assertSame('School year 2026', $first->fresh()->name);
    }

    public function test_a_draft_can_be_discarded_without_touching_the_form_in_use(): void
    {
        $this->startDraft();
        $this->actingAs($this->supervisorUser)->delete(route('supervisor.field-study-forms.template.draft.discard'))->assertSessionHas('success');

        $this->assertNull(CtFormVersion::draft());
        $this->assertSame(1, CtFormVersion::published()->count());
    }

    public function test_a_stale_draft_is_refused(): void
    {
        $this->startDraft();
        $body = $this->draftBody(['stamp' => '1']);

        $this->actingAs($this->supervisorUser)->put(route('supervisor.field-study-forms.template.draft.save'), $body)->assertSessionHas('error');
    }

    public function test_only_the_supervisor_can_open_the_editor(): void
    {
        $this->actingAs($this->teacherUser)->get(route('supervisor.field-study-forms.template'))->assertForbidden();
        $this->actingAs($this->coordinatorUser)->get(route('supervisor.field-study-forms.template'))->assertForbidden();
        $this->actingAs($this->supervisorUser)->get(route('supervisor.field-study-forms.template'))->assertOk();
    }
}
