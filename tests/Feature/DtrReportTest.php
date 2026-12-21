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
use App\Services\DtrReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Daily Time Record: counted days only, the stage's total, signed by the student and the Cooperating Teacher. */
class DtrReportTest extends TestCase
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

    public function test_only_counted_days_of_the_stage_are_listed_and_totalled(): void
    {
        $fs = DtrReport::build($this->student, 'Field Study');

        $this->assertCount(2, $fs['logs']);
        $this->assertEquals(15.5, $fs['total']);
        $this->assertSame('Tina Teacher', $fs['teacher']);
        $this->assertSame('North High School', $fs['school']);

        $in = DtrReport::build($this->student, 'Internship');
        $this->assertCount(1, $in['logs']);
        $this->assertEquals(8, $in['total']);
    }

    public function test_the_date_range_limits_the_days(): void
    {
        $r = DtrReport::build($this->student, 'Field Study', '2026-09-09', '2026-09-30');

        $this->assertCount(1, $r['logs']);
        $this->assertEquals(7.5, $r['total']);
    }

    public function test_the_page_renders_with_the_signatories(): void
    {
        $html = view('dtr.pdf', DtrReport::build($this->student, 'Field Study'))->render();

        $this->assertStringContainsString('DAILY TIME RECORD', $html);
        $this->assertStringContainsString('Ana Reyes', $html);
        $this->assertStringContainsString('Tina Teacher', $html);
        $this->assertStringContainsString('Cooperating Teacher', $html);
        $this->assertStringContainsString('Total hours rendered', $html);
    }

    public function test_the_teacher_the_coordinator_and_the_student_can_download_it(): void
    {
        $this->actingAs($this->teacherUser)->get(route('teacher.logs.student.dtr', ['student' => $this->student, 'stage' => 'Field Study']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $c = $this->user('coordinator');
        Coordinator::create(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);
        $this->actingAs($c)->get(route('coordinator.student-reports.dtr', ['student' => $this->student, 'stage' => 'Internship']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->withoutMiddleware([\App\Http\Middleware\EnsureStudentEmailVerified::class, \App\Http\Middleware\EnsureStudentOnboarded::class, \App\Http\Middleware\EnsureStudentProfileComplete::class])
            ->actingAs($this->studentUser)->get(route('student.teaching-hours.dtr'))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_teacher_of_another_school_cannot_download_it(): void
    {
        $other = PartnerSchool::create([
            'school_name' => 'South Academy', 'school_type' => 'Public', 'address' => '2 St', 'principal_name' => 'P',
            'contact_number' => '09170000002', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);
        $u = $this->user('cooperating_teacher');
        CooperatingTeacher::create(['user_id' => $u->id, 'partner_school_id' => $other->id, 'first_name' => 'Olga', 'last_name' => 'Other', 'status' => true]);

        $this->actingAs($u)->get(route('teacher.logs.student.dtr', $this->student))->assertForbidden();
    }
}
