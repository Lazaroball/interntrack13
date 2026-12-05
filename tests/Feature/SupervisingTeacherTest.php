<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityPeriod;
use App\Models\ActivityScore;
use App\Models\FieldStudySchoolGrade;
use App\Models\StagePeriod;
use App\Models\SupervisingTeacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Supervising Teacher: one per program, own programs only.
 *  - Field Study: grades activities and confirms / returns the Cooperating Teacher form.
 *  - Internship: view only. The coordinator only views Field Study.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class SupervisingTeacherTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $coord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');

        $this->admin = $this->user('admin');
        $this->coord = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $this->coord->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $role, string $name = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name ?? ucfirst($role) . ' User', 'email' => $role . uniqid() . '@test.local',
            'password' => bcrypt('x'), 'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function program(): string
    {
        return \App\Models\ProgramHead::allPrograms()[0];
    }

    private function otherProgram(): string
    {
        return \App\Models\ProgramHead::allPrograms()[1];
    }

    /** Create a Supervising Teacher through the admin form. */
    private function makeSt(array $programs, string $first = 'Sita')
    {
        return $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'first_name' => $first, 'last_name' => 'Teacher', 'email' => strtolower($first) . uniqid() . '@test.local',
            'role' => 'supervising_teacher', 'programs' => $programs,
            'password' => 'password123', 'password_confirmation' => 'password123',
        ]);
    }

    private function student(string $program, string $type = 'Field Study', string $name = 'Ana'): int
    {
        $u = $this->user('student');
        $n = uniqid();

        return DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n",
            'first_name' => $name, 'last_name' => 'Student', 'program' => $program, 'block' => 'A',
            'program_type' => $type, 'field_study_status' => 'accepted', 'internship_status' => 'accepted',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A Field Study 1 activity, week 1 (whole week), already open. */
    private function activity(string $stage = 'Field Study', ?int $level = 1): Activity
    {
        ActivityPeriod::create([
            'school_year' => StagePeriod::currentSchoolYear(),
            'stage_key'   => StagePeriod::keyFor($stage, $level),
            'start_date'  => today()->subDays(10)->startOfWeek(),
        ]);

        $a = Activity::create([
            'stage' => $stage, 'level' => $level, 'name' => 'Lesson Plan', 'max_points' => 10, 'passing_points' => 8,
            'submission_mode' => 'per_week', 'is_required' => true, 'is_active' => true,
        ]);
        $a->schedules()->create(['week_number' => 1, 'day_of_week' => 'any']);

        return $a;
    }

    private function grade(User $as, string $prefix, int $studentId, Activity $a, string $stage = 'Field Study', ?int $level = 1, int $points = 9)
    {
        return $this->actingAs($as)->post(route("{$prefix}.score", $studentId), array_filter([
            'stage' => $stage, 'level' => $level, 'activity_id' => $a->id,
            'week_number' => 1, 'day_of_week' => 'any', 'points' => $points,
        ], fn ($v) => $v !== null));
    }

    public function test_admin_creates_one_supervising_teacher_per_program(): void
    {
        $this->makeSt([$this->program()])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();

        $st = SupervisingTeacher::first();
        $this->assertSame([$this->program()], $st->programList());
        $this->assertSame('supervising_teacher', $st->user->role);

        // The same program cannot get a second Supervising Teacher.
        $this->makeSt([$this->program()], 'Other')->assertSessionHasErrors('programs');
        $this->assertSame(1, SupervisingTeacher::count());

        // Login lands on their Students page; the admin list shows the role.
        $this->actingAs($st->user)->get('/dashboard')->assertRedirect(route('supervising-teacher.students.index'));
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertSee('Supervising Teacher');
    }

    public function test_sees_only_own_program_students_and_roles_are_separate(): void
    {
        $this->makeSt([$this->program()]);
        $st = SupervisingTeacher::first()->user;

        $mine  = $this->student($this->program(), 'Field Study', 'Mina');
        $other = $this->student($this->otherProgram(), 'Field Study', 'Otto');

        $this->actingAs($st)->get(route('supervising-teacher.students.index'))
            ->assertOk()->assertSee('Mina')->assertDontSee('Otto');
        $this->actingAs($st)->get(route('supervising-teacher.students.show', $mine))->assertOk();
        $this->actingAs($st)->get(route('supervising-teacher.students.show', $other))->assertNotFound();

        $this->actingAs($st)->get(route('supervising-teacher.activities.students', ['stage' => 'Field Study', 'level' => 1]))
            ->assertOk()->assertSee('Mina')->assertDontSee('Otto');
        $this->actingAs($st)->get(route('supervising-teacher.activities.student', ['student' => $other, 'stage' => 'Field Study', 'level' => 1]))
            ->assertNotFound();

        // Separate roles.
        $this->actingAs($st)->get(route('coordinator.activities.students'))->assertForbidden();
        $this->actingAs($this->coord)->get(route('supervising-teacher.students.index'))->assertForbidden();
    }

    public function test_field_study_grading_moves_to_the_supervising_teacher(): void
    {
        $this->makeSt([$this->program()]);
        $st = SupervisingTeacher::first();
        $s  = $this->student($this->program());
        $a  = $this->activity('Field Study', 1);

        // The coordinator can only view Field Study now.
        $this->actingAs($this->coord)->get(route('coordinator.activities.student', ['student' => $s, 'stage' => 'Field Study', 'level' => 1]))
            ->assertOk()->assertSee('View only')->assertSee($st->full_name)->assertDontSee('Save grade');
        $this->grade($this->coord, 'coordinator.activities', $s, $a)->assertSessionHas('error');
        $this->assertSame(0, ActivityScore::count());

        // The Supervising Teacher grades it.
        $this->actingAs($st->user)->get(route('supervising-teacher.activities.student', ['student' => $s, 'stage' => 'Field Study', 'level' => 1]))
            ->assertOk()->assertSee('Save grade')->assertDontSee('Add an activity for this student only');
        $this->grade($st->user, 'supervising-teacher.activities', $s, $a)->assertSessionHas('success');

        $score = ActivityScore::first();
        $this->assertEquals(9, $score->earned_points);
        $this->assertSame($st->id, (int) $score->checked_by_supervising_teacher_id);
        $this->assertNull($score->checked_by);

        // The Supervising Teacher cannot add activities.
        $this->actingAs($st->user)->post(route('coordinator.activities.extra', $s), [])->assertForbidden();
    }

    public function test_internship_is_view_only_for_the_supervising_teacher(): void
    {
        $this->makeSt([$this->program()]);
        $st = SupervisingTeacher::first()->user;
        $s  = $this->student($this->program(), 'Internship', 'Ivy');
        $a  = $this->activity('Internship', null);

        $this->actingAs($st)->get(route('supervising-teacher.activities.student', ['student' => $s, 'stage' => 'Internship']))
            ->assertOk()->assertSee('View only. Internship activities are graded by the coordinator.')->assertDontSee('Save grade');
        $this->grade($st, 'supervising-teacher.activities', $s, $a, 'Internship', null)->assertSessionHas('error');

        // The coordinator still grades Internship.
        $this->grade($this->coord, 'coordinator.activities', $s, $a, 'Internship', null)->assertSessionHas('success');
        $this->assertNotNull(ActivityScore::first()->checked_by);
    }

    public function test_supervising_teacher_confirms_and_returns_the_cooperating_teacher_form(): void
    {
        $this->makeSt([$this->program()]);
        $st = SupervisingTeacher::first();
        $s  = $this->student($this->program());
        $o  = $this->student($this->otherProgram(), 'Field Study', 'Otto');

        Storage::disk('local')->put('forms/a.jpg', 'x');
        foreach ([$s, $o] as $id) {
            FieldStudySchoolGrade::create([
                'student_id' => $id, 'school_grade' => 88, 'form_photo_path' => 'forms/a.jpg',
                'cooperating_teacher_name' => 'Mrs. CT', 'submitted_at' => now(),
            ]);
        }

        // Coordinator: view only.
        $this->actingAs($this->coord)->get(route('coordinator.field-study-forms.show', $s))
            ->assertOk()->assertSee('View only')->assertDontSee('Confirm (grade is correct)');
        $this->actingAs($this->coord)->post(route('coordinator.field-study-forms.confirm', $s))->assertSessionHas('error');
        $this->assertNull(FieldStudySchoolGrade::where('student_id', $s)->first()->confirmed_at);

        // Supervising Teacher: own program only.
        $this->actingAs($st->user)->get(route('supervising-teacher.field-study-forms.index'))
            ->assertOk()->assertSee('Ana')->assertDontSee('Otto');
        $this->actingAs($st->user)->get(route('supervising-teacher.field-study-forms.show', $o))->assertNotFound();

        // Return, then (after the teacher resubmits) confirm.
        $this->actingAs($st->user)->post(route('supervising-teacher.field-study-forms.return', $s), ['reason' => 'Total points do not match.'])
            ->assertSessionHas('success');
        $form = FieldStudySchoolGrade::where('student_id', $s)->first();
        $this->assertSame($st->id, (int) $form->returned_by_supervising_teacher_id);

        $form->forceFill(['returned_at' => null, 'return_reason' => null])->save();

        $this->actingAs($st->user)->get(route('supervising-teacher.field-study-forms.show', $s))->assertSee('Confirm (grade is correct)');
        $this->actingAs($st->user)->post(route('supervising-teacher.field-study-forms.confirm', $s))->assertSessionHas('success');

        $form->refresh();
        $this->assertNotNull($form->confirmed_at);
        $this->assertSame($st->id, (int) $form->confirmed_by_supervising_teacher_id);
        $this->assertSame($st->full_name, $form->confirmer_name);

        // The coordinator sees who confirmed it.
        $this->actingAs($this->coord)->get(route('coordinator.field-study-forms.show', $s))->assertSee('Confirmed by ' . $st->full_name);
    }
}
