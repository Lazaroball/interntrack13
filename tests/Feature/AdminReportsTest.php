<?php

namespace Tests\Feature;

use App\Models\Coordinator;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\DtrSubmission;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Coordinator's Student Reports show the DTR, and the Admin has the same reports. */
class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $school = PartnerSchool::create([
            'school_name' => 'North High School', 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'P',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);
        $this->student = Student::create([
            'user_id' => $this->user('student')->id, 'student_number' => '2021-0001', 'reference_number' => '2021-0001',
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'X',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1', 'field_study_hours' => 0, 'internship_hours' => 0,
            'is_eligible' => false, 'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
        $sup = Supervisor::create(['user_id' => $this->user('supervisor')->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);
        $d = Deployment::create([
            'student_id' => $this->student->id, 'partner_school_id' => $school->id, 'supervisor_id' => $sup->id, 'program' => 'Field Study',
            'school_year' => '2026-2027', 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
            'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
        ]);
        DailyLog::create(['student_id' => $this->student->id, 'deployment_id' => $d->id, 'date' => '2026-09-08', 'time_in' => '08:00:00', 'time_out' => '16:00:00', 'hours_rendered' => 8, 'status' => 'completed']);
        DtrSubmission::create([
            'student_id' => $this->student->id, 'stage' => 'Field Study', 'partner_school_id' => $school->id, 'cooperating_teacher_name' => 'Tina Teacher',
            'total_hours' => 8, 'days' => 1, 'submitted_at' => now(), 'confirmed_at' => now(), 'confirmed_by_name' => 'Sue Teacher (Supervising Teacher)',
            'validated_hours' => 8, 'teacher_signature_path' => 'x.png',
        ]);
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_the_coordinators_student_report_shows_the_dtr_status(): void
    {
        $c = $this->user('coordinator');
        Coordinator::create(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);

        $this->actingAs($c)->get(route('coordinator.student-reports.show', $this->student))
            ->assertOk()->assertSee('Daily Time Records')->assertSee('Hours validated')->assertSee('Tina Teacher')
            ->assertDontSee('Not signed by the Cooperating Teacher yet')->assertSee('Student profile')
            ->assertSee(route('coordinator.dtr.show', ['student' => $this->student, 'stage' => 'Field Study']), false);

        $this->actingAs($c)->get(route('coordinator.student-reports.index'))->assertOk()->assertSee('Coordinator');
    }

    public function test_the_admin_has_the_same_reports_with_the_admin_menu(): void
    {
        $a = $this->user('admin');

        $this->actingAs($a)->get(route('admin.student-reports.index'))->assertOk()->assertSee('Student Reports')->assertSee('2021-0001')
            ->assertSee('Manage Users')->assertSee('Super Admin');

        $this->actingAs($a)->get(route('admin.student-reports.show', $this->student))
            ->assertOk()->assertSee('Daily Time Records')->assertSee('Hours validated')->assertSee('DTR (PDF)')
            ->assertDontSee('Student profile')->assertDontSee(route('coordinator.dtr.show', ['student' => $this->student, 'stage' => 'Field Study']), false);

        $this->actingAs($a)->get(route('admin.student-reports.pdf', $this->student))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($a)->get(route('admin.student-reports.dtr', ['student' => $this->student, 'stage' => 'Field Study']))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($a)->get(route('admin.intern-reports.index'))->assertOk()->assertSee('InternTrack Reports')->assertSee(route('admin.student-reports.index'), false);
        foreach (['hte-interns', 'hte-moa', 'coordinators', 'annex-c', 'annex-d'] as $r) {
            $this->actingAs($a)->get(route('admin.intern-reports.' . $r))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_only_the_admin_opens_the_admin_reports(): void
    {
        $c = $this->user('coordinator');
        Coordinator::create(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);

        $this->actingAs($c)->get(route('admin.student-reports.index'))->assertForbidden();
        $this->actingAs($c)->get(route('admin.intern-reports.index'))->assertForbidden();
        $this->actingAs($this->user('student'))->get(route('admin.student-reports.show', $this->student))->assertForbidden();
    }

    public function test_the_report_shows_only_the_dtr_of_the_stage_the_student_is_in(): void
    {
        $a = $this->user('admin');
        $fsLink = route('admin.student-reports.dtr', ['student' => $this->student, 'stage' => 'Field Study']);
        $inLink = route('admin.student-reports.dtr', ['student' => $this->student, 'stage' => 'Internship']);

        $this->actingAs($a)->get(route('admin.student-reports.show', $this->student))
            ->assertOk()->assertSee($fsLink, false)->assertDontSee($inLink, false);

        // The student moves on to Internship: now only the Internship DTR is shown.
        $this->student->forceFill(['program_type' => 'Internship', 'internship_status' => 'accepted', 'field_study_completed_at' => now()])->save();
        $this->assertSame('Internship', $this->student->fresh()->active_stage);

        $this->actingAs($a)->get(route('admin.student-reports.show', $this->student))
            ->assertOk()->assertSee($inLink, false)->assertDontSee($fsLink, false)->assertSee('Not signed by the Cooperating Teacher yet');
    }
}
