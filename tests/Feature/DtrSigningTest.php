<?php

namespace Tests\Feature;

use App\Models\CooperatingTeacher;
use App\Models\Coordinator;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use App\Models\DtrSubmission;
use App\Models\ProgramHead;
use App\Models\SupervisingTeacher;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Cooperating Teacher signs the DTR, the stage's reviewer checks it, and a confirmed DTR validates the hours. */
class DtrSigningTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private User $studentUser;
    private User $teacherUser;
    private Deployment $fs;
    private Deployment $intern;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $school = PartnerSchool::create([
            'school_name' => 'North High School', 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'P',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);

        $this->studentUser = $this->user('student');
        $this->student = Student::create([
            'user_id' => $this->studentUser->id, 'student_number' => '2021-0001', 'reference_number' => '2021-0001',
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'X',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);

        $sup = Supervisor::create(['user_id' => $this->user('supervisor')->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);

        $this->teacherUser = $this->user('cooperating_teacher');
        CooperatingTeacher::create(['user_id' => $this->teacherUser->id, 'partner_school_id' => $school->id, 'first_name' => 'Tina', 'last_name' => 'Teacher', 'status' => true]);

        foreach (['Field Study' => 'fs', 'Internship' => 'intern'] as $program => $prop) {
            $this->$prop = Deployment::create([
                'student_id' => $this->student->id, 'partner_school_id' => $school->id, 'supervisor_id' => $sup->id, 'program' => $program,
                'school_year' => '2026-2027', 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
                'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
            ]);
        }

        foreach (['Field Study', 'Internship'] as $stage) {
            DB::table('dtr_schedules')->insert(['partner_school_id' => $school->id, 'stage' => $stage, 'opens_on' => now()->subDay()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->log($this->fs, '2026-09-08', 'completed', 8);
        $this->log($this->fs, '2026-09-09', 'completed', 7.5);
        $this->log($this->fs, '2026-09-10', 'cancelled', 8);
        $this->log($this->intern, '2026-10-01', 'completed', 8);
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function log(Deployment $d, string $date, string $status, float $hours): void
    {
        DailyLog::create([
            'student_id' => $this->student->id, 'deployment_id' => $d->id, 'date' => $date,
            'time_in' => '08:00:00', 'time_out' => '16:00:00', 'hours_rendered' => $hours, 'status' => $status,
        ]);
    }

    // A tiny valid PNG, big enough for the signature check (60x30).
    private function png(): string
    {
        $im = imagecreatetruecolor(60, 30);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imageline($im, 2, 2, 50, 25, imagecolorallocate($im, 0, 0, 0));
        ob_start(); imagepng($im); $b = ob_get_clean();

        return 'data:image/png;base64,' . base64_encode($b);
    }

    private function st(): User
    {
        $u = $this->user('supervising_teacher');
        $st = SupervisingTeacher::create(['user_id' => $u->id, 'first_name' => 'Sue', 'last_name' => 'Teacher', 'status' => true]);
        DB::table('supervising_teacher_programs')->insert(['supervising_teacher_id' => $st->id, 'program' => 'BPED', 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function coordinator(): User
    {
        $c = $this->user('coordinator');
        Coordinator::create(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);

        return $c;
    }

    private function sign(string $stage = 'Field Study', array $extra = [])
    {
        return $this->actingAs($this->teacherUser)->post(route('teacher.dtr.submit', $this->student), ['stage' => $stage, 'confirm' => 1] + $extra);
    }

    public function test_the_teacher_signs_and_submits_and_the_reviewer_is_told(): void
    {
        Storage::fake('local');

        $this->actingAs($this->teacherUser)->get(route('teacher.dtr.form', ['student' => $this->student, 'stage' => 'Field Study']))
            ->assertOk()->assertSee('Sign and submit DTR')->assertSee('Undo');

        $st = $this->st();
        $this->sign('Field Study', ['teacher_signature' => $this->png()])->assertSessionHasNoErrors()->assertSessionHas('success');

        $d = DtrSubmission::forStudent($this->student, 'Field Study');
        $this->assertEquals(15.5, (float) $d->total_hours);
        $this->assertSame(2, $d->days);
        $this->assertSame('Tina Teacher', $d->cooperating_teacher_name);
        Storage::disk('local')->assertExists($d->teacher_signature_path);
        $this->assertSame('pending', $d->status);

        $this->assertTrue(DB::table('notifications')->where('notifiable_id', $st->id)->where('data', 'like', '%DTR to check%')->exists(), 'the Supervising Teacher is told');
    }

    public function test_a_signature_or_a_photo_is_needed_and_a_stage_without_attendance_is_refused(): void
    {
        Storage::fake('local');

        $this->sign('Field Study')->assertSessionHasErrors('photo_data');
        $this->assertNull(DtrSubmission::forStudent($this->student, 'Field Study'));

        $this->sign('Field Study', ['teacher_signature' => 'not-a-png'])->assertSessionHasErrors('teacher_signature');

        $this->actingAs($this->teacherUser)->post(route('teacher.dtr.submit', $this->student), ['stage' => 'Field Study', 'teacher_signature' => $this->png()])
            ->assertSessionHasErrors('confirm');

        DailyLog::where('deployment_id', $this->intern->id)->delete();
        $this->sign('Internship', ['teacher_signature' => $this->png()])->assertSessionHas('error');
    }

    public function test_only_a_teacher_of_the_students_school_can_sign(): void
    {
        $other = PartnerSchool::create([
            'school_name' => 'South Academy', 'school_type' => 'Public', 'address' => '2 St', 'principal_name' => 'P',
            'contact_number' => '09170000002', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);
        $u = $this->user('cooperating_teacher');
        CooperatingTeacher::create(['user_id' => $u->id, 'partner_school_id' => $other->id, 'first_name' => 'Olga', 'last_name' => 'Other', 'status' => true]);

        $this->actingAs($u)->get(route('teacher.dtr.form', $this->student))->assertForbidden();
        $this->actingAs($u)->post(route('teacher.dtr.submit', $this->student), ['stage' => 'Field Study', 'teacher_signature' => $this->png(), 'confirm' => 1])->assertForbidden();
    }

    public function test_field_study_is_checked_by_the_supervising_teacher_and_the_coordinator_only_views(): void
    {
        Storage::fake('local');
        $st = $this->st();
        $co = $this->coordinator();
        $this->sign('Field Study', ['teacher_signature' => $this->png()]);
        $q = ['student' => $this->student, 'stage' => 'Field Study'];

        // Coordinator: sees it, cannot confirm.
        $this->actingAs($co)->get(route('coordinator.dtr.index'))->assertOk()->assertSee('Ana Reyes');
        $this->actingAs($co)->get(route('coordinator.dtr.show', $q))->assertOk()->assertSee('View only');
        $this->actingAs($co)->post(route('coordinator.dtr.confirm', $this->student), ['stage' => 'Field Study'])->assertSessionHas('error');
        $this->assertFalse(DtrSubmission::forStudent($this->student, 'Field Study')->isConfirmed());

        // Supervising Teacher: checks it.
        $this->actingAs($st)->get(route('supervising-teacher.dtr.show', $q))->assertOk()->assertSee('Confirm and validate hours');
        $this->actingAs($st)->post(route('supervising-teacher.dtr.confirm', $this->student), ['stage' => 'Field Study'])->assertSessionHas('success');

        $d = DtrSubmission::forStudent($this->student, 'Field Study');
        $this->assertTrue($d->isConfirmed());
        $this->assertEquals(15.5, (float) $d->validated_hours);
        $this->assertStringContainsString('Supervising Teacher', $d->confirmed_by_name);
        $this->assertTrue(DB::table('notifications')->where('notifiable_id', $this->studentUser->id)->where('data', 'like', '%hours were validated%')->exists());

        // Final: the teacher can no longer change it, and the PDF carries the validation.
        $this->sign('Field Study', ['teacher_signature' => $this->png()])->assertSessionHas('error');
        $html = view('dtr.pdf', \App\Services\DtrReport::build($this->student, 'Field Study'))->render();
        $this->assertStringContainsString('Hours validated', $html);
        $this->assertStringContainsString('data:image/png;base64', $html);

        $this->actingAs($this->studentUser)->withoutMiddleware([\App\Http\Middleware\EnsureStudentEmailVerified::class, \App\Http\Middleware\EnsureStudentOnboarded::class, \App\Http\Middleware\EnsureStudentProfileComplete::class])
            ->get(route('student.teaching-hours'))->assertOk()->assertSee('hours validated');
    }

    public function test_internship_is_checked_by_the_coordinator_and_the_supervising_teacher_only_views(): void
    {
        Storage::fake('local');
        $st = $this->st();
        $co = $this->coordinator();
        $this->sign('Internship', ['teacher_signature' => $this->png()]);
        $q = ['student' => $this->student, 'stage' => 'Internship'];

        $this->actingAs($st)->get(route('supervising-teacher.dtr.show', $q))->assertOk()->assertSee('View only');
        $this->actingAs($st)->post(route('supervising-teacher.dtr.confirm', $this->student), ['stage' => 'Internship'])->assertSessionHas('error');

        $this->actingAs($co)->post(route('coordinator.dtr.confirm', $this->student), ['stage' => 'Internship'])->assertSessionHas('success');
        $this->assertTrue(DtrSubmission::forStudent($this->student, 'Internship')->isConfirmed());
    }

    public function test_changed_hours_block_the_check_and_a_return_lets_the_teacher_sign_again(): void
    {
        Storage::fake('local');
        $st = $this->st();
        $this->sign('Field Study', ['teacher_signature' => $this->png()]);

        $this->log($this->fs, '2026-09-11', 'completed', 8);   // hours change after signing

        $this->assertTrue(DtrSubmission::forStudent($this->student, 'Field Study')->isOutdated());
        $this->actingAs($st)->post(route('supervising-teacher.dtr.confirm', $this->student), ['stage' => 'Field Study'])->assertSessionHas('error');

        $this->actingAs($st)->post(route('supervising-teacher.dtr.return', $this->student), ['stage' => 'Field Study'])->assertSessionHasErrors('reason');
        $this->actingAs($st)->post(route('supervising-teacher.dtr.return', $this->student), ['stage' => 'Field Study', 'reason' => 'Sign again please'])->assertSessionHas('success');
        $this->assertTrue(DtrSubmission::forStudent($this->student, 'Field Study')->isReturned());
        $this->assertTrue(DB::table('notifications')->where('notifiable_id', $this->teacherUser->id)->where('data', 'like', '%DTR returned%')->exists());

        $this->sign('Field Study', ['teacher_signature' => $this->png()])->assertSessionHas('success');
        $d = DtrSubmission::forStudent($this->student, 'Field Study');
        $this->assertFalse($d->isReturned());
        $this->assertFalse($d->isOutdated());
        $this->assertEquals(23.5, (float) $d->total_hours);
    }

    public function test_a_supervising_teacher_cannot_open_another_programs_dtr(): void
    {
        Storage::fake('local');
        $this->sign('Field Study', ['teacher_signature' => $this->png()]);

        $u = $this->user('supervising_teacher');
        $o = SupervisingTeacher::create(['user_id' => $u->id, 'first_name' => 'Ola', 'last_name' => 'Other', 'status' => true]);
        DB::table('supervising_teacher_programs')->insert(['supervising_teacher_id' => $o->id, 'program' => 'BECED', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($u)->get(route('supervising-teacher.dtr.show', ['student' => $this->student, 'stage' => 'Field Study']))->assertNotFound();
    }

    public function test_the_teacher_can_only_sign_after_the_supervisors_date(): void
    {
        Storage::fake('local');
        $q = ['student' => $this->student, 'stage' => 'Field Study'];

        DB::table('dtr_schedules')->where('stage', 'Field Study')->update(['opens_on' => now()->addDays(3)->toDateString()]);
        $this->actingAs($this->teacherUser)->get(route('teacher.dtr.form', $q))->assertOk()->assertSee('The DTR opens on')->assertDontSee('Sign and submit DTR');
        $this->sign('Field Study', ['teacher_signature' => $this->png()])->assertSessionHas('error');
        $this->assertNull(DtrSubmission::forStudent($this->student, 'Field Study'));

        DB::table('dtr_schedules')->where('stage', 'Field Study')->delete();
        $this->actingAs($this->teacherUser)->get(route('teacher.dtr.form', $q))->assertOk()->assertSee('has not set the opening date');
        $this->sign('Field Study', ['teacher_signature' => $this->png()])->assertSessionHas('error');

        // Each stage has its own date: Internship is still open.
        $this->sign('Internship', ['teacher_signature' => $this->png()])->assertSessionHas('success');
    }

    public function test_the_supervisor_sets_the_dtr_dates_of_his_schools_per_stage(): void
    {
        DB::table('dtr_schedules')->delete();
        $su = $this->user('supervisor');
        $sup = Supervisor::where('id', $this->fs->supervisor_id)->first();
        $sup->update(['user_id' => $su->id]);

        $this->actingAs($su)->get(route('supervisor.dtr-dates.index'))->assertOk()->assertSee('North High School')->assertSee('Field Study')->assertSee('Internship');

        $date = now()->addDays(5)->toDateString();
        $this->actingAs($su)->put(route('supervisor.dtr-dates.save'), ['partner_school_id' => $this->fs->partner_school_id, 'stage' => 'Field Study', 'opens_on' => $date])
            ->assertSessionHas('success');
        $this->assertSame($date, DB::table('dtr_schedules')->where('stage', 'Field Study')->value('opens_on'));
        $this->assertSame(0, DB::table('dtr_schedules')->where('stage', 'Internship')->count());

        $this->actingAs($su)->put(route('supervisor.dtr-dates.save'), ['partner_school_id' => $this->fs->partner_school_id, 'stage' => 'Field Study', 'opens_on' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('opens_on');

        // Another supervisor's school: refused.
        $other = $this->user('supervisor');
        Supervisor::create(['user_id' => $other->id, 'employee_number' => 'E-9', 'first_name' => 'Oth', 'last_name' => 'Er', 'status' => true]);
        $this->actingAs($other)->put(route('supervisor.dtr-dates.save'), ['partner_school_id' => $this->fs->partner_school_id, 'stage' => 'Field Study', 'opens_on' => $date])->assertForbidden();

        // Once a DTR was submitted the date is locked.
        DB::table('dtr_schedules')->update(['opens_on' => now()->subDay()->toDateString()]);
        Storage::fake('local');
        $this->sign('Field Study', ['teacher_signature' => $this->png()]);
        $this->actingAs($su)->put(route('supervisor.dtr-dates.save'), ['partner_school_id' => $this->fs->partner_school_id, 'stage' => 'Field Study', 'opens_on' => $date])
            ->assertSessionHas('error');
    }

    public function test_one_signature_signs_all_the_chosen_students_and_skips_the_ones_that_cannot_be_signed(): void
    {
        Storage::fake('local');
        $st = $this->st();

        // A second student with counted hours, a third with none.
        $mk = function (string $no, bool $hours) {
            $u = $this->user('student');
            $s = Student::create([
                'user_id' => $u->id, 'student_number' => $no, 'reference_number' => $no, 'first_name' => 'Ben', 'last_name' => 'Cruz' . $no,
                'program' => 'BPED', 'course_code' => 'X', 'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
                'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false, 'internship_status' => 'locked',
                'status' => 'active', 'registration_status' => 'accepted',
            ]);
            $d = Deployment::create([
                'student_id' => $s->id, 'partner_school_id' => $this->fs->partner_school_id, 'supervisor_id' => $this->fs->supervisor_id, 'program' => 'Field Study',
                'school_year' => '2026-2027', 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
                'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
            ]);
            if ($hours) {
                DailyLog::create(['student_id' => $s->id, 'deployment_id' => $d->id, 'date' => '2026-09-08', 'time_in' => '08:00:00', 'time_out' => '16:00:00', 'hours_rendered' => 8, 'status' => 'completed']);
            }

            return $s;
        };
        $ben = $mk('2021-0002', true);
        $none = $mk('2021-0003', false);

        $this->actingAs($this->teacherUser)->get(route('teacher.dtr.index'))->assertOk()->assertSee('Ana Reyes')->assertSee('Cruz2021-0002')->assertSee('No confirmed attendance yet');

        $items = [$this->student->id . '|Field Study', $ben->id . '|Field Study', $none->id . '|Field Study'];

        // Needs a signature, the confirmation and at least one student.
        $this->actingAs($this->teacherUser)->post(route('teacher.dtr.bulk'), ['items' => $items, 'confirm' => 1])->assertSessionHasErrors('teacher_signature');
        $this->actingAs($this->teacherUser)->post(route('teacher.dtr.bulk'), ['teacher_signature' => $this->png(), 'confirm' => 1])->assertSessionHasErrors('items');
        $this->assertSame(0, DtrSubmission::count());

        $this->actingAs($this->teacherUser)->post(route('teacher.dtr.bulk'), ['items' => $items, 'teacher_signature' => $this->png(), 'confirm' => 1])
            ->assertSessionHas('success')->assertSessionHas('error');

        $this->assertSame(2, DtrSubmission::count());
        $a = DtrSubmission::forStudent($this->student, 'Field Study');
        $b = DtrSubmission::forStudent($ben, 'Field Study');
        $this->assertEquals(15.5, (float) $a->total_hours);
        $this->assertEquals(8, (float) $b->total_hours);
        $this->assertNotSame($a->teacher_signature_path, $b->teacher_signature_path, 'each DTR keeps its own copy');
        Storage::disk('local')->assertExists($a->teacher_signature_path);
        $this->assertNull(DtrSubmission::forStudent($none, 'Field Study'));

        // Another school's student cannot be slipped in.
        $other = PartnerSchool::create([
            'school_name' => 'South Academy', 'school_type' => 'Public', 'address' => '2 St', 'principal_name' => 'P',
            'contact_number' => '09170000002', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);
        $u = $this->user('cooperating_teacher');
        CooperatingTeacher::create(['user_id' => $u->id, 'partner_school_id' => $other->id, 'first_name' => 'Olga', 'last_name' => 'Other', 'status' => true]);
        $this->actingAs($u)->post(route('teacher.dtr.bulk'), ['items' => [$ben->id . '|Field Study'], 'teacher_signature' => $this->png(), 'confirm' => 1])->assertSessionHas('error');
        $this->assertSame(2, DtrSubmission::count());

        // The checker gets them and can confirm one by one.
        $this->actingAs($st)->post(route('supervising-teacher.dtr.confirm', $ben), ['stage' => 'Field Study'])->assertSessionHas('success');
    }
}
