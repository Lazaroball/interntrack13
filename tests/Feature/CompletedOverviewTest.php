<?php

namespace Tests\Feature;

use App\Models\Coordinator;
use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The student lists show who finished Field Study and Internship, and can filter by it. */
class CompletedOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Student $fsDone;
    private Student $internDone;
    private Student $notYet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        ProgramBlock::create(['program' => 'BPED', 'name' => '1']);

        $this->fsDone     = $this->student('Fiona', 'Studydone', '2021-0001', ['field_study_completed_at' => now()->subDays(3)]);
        $this->internDone = $this->student('Ivan', 'Interndone', '2021-0002', ['field_study_completed_at' => now()->subDays(40), 'internship_completed_at' => now()->subDay()]);
        $this->notYet     = $this->student('Nora', 'Notyet', '2021-0003');
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(string $first, string $last, string $no, array $extra = []): Student
    {
        return Student::create($extra + [
            'user_id' => $this->user('student')->id, 'student_number' => $no, 'reference_number' => $no,
            'first_name' => $first, 'last_name' => $last, 'program' => 'BPED', 'course_code' => 'X',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
    }

    public function test_the_coordinator_list_shows_the_badges_and_filters(): void
    {
        $u = $this->user('coordinator');
        Coordinator::create(['user_id' => $u->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);

        $this->actingAs($u)->get(route('coordinator.students.index'))
            ->assertOk()->assertSee('Field Study completed')->assertSee('Internship completed');

        $this->actingAs($u)->get(route('coordinator.students.index', ['completion' => 'internship']))
            ->assertSee('Interndone')->assertDontSee('Studydone')->assertDontSee('Notyet');

        $this->actingAs($u)->get(route('coordinator.students.index', ['completion' => 'field_study']))
            ->assertSee('Studydone')->assertSee('Interndone')->assertDontSee('Notyet');

        $this->actingAs($u)->get(route('coordinator.students.index', ['completion' => 'none']))
            ->assertSee('Notyet')->assertDontSee('Studydone')->assertDontSee('Interndone');
    }

    public function test_the_program_head_list_shows_and_filters(): void
    {
        $u = $this->user('program_head');
        ProgramHead::create(['user_id' => $u->id, 'first_name' => 'Pat', 'last_name' => 'Head'])->syncPrograms(['BPED']);

        $this->actingAs($u)->get(route('program-head.students.index'))->assertOk()->assertSee('Field Study completed');

        $this->actingAs($u)->get(route('program-head.students.index', ['completion' => 'none']))
            ->assertSee('Notyet')->assertDontSee('Studydone');
        $this->actingAs($u)->get(route('program-head.students.index', ['completion' => 'internship']))
            ->assertSee('Interndone')->assertDontSee('Notyet');
    }

    public function test_the_admin_records_filter_by_field_study(): void
    {
        $u = $this->user('admin');

        $this->actingAs($u)->get(route('admin.student-records.index'))->assertOk()->assertSee('Field Study');

        $this->actingAs($u)->get(route('admin.student-records.index', ['field_study' => 'completed']))
            ->assertSee('Studydone')->assertSee('Interndone')->assertDontSee('Notyet');
        $this->actingAs($u)->get(route('admin.student-records.index', ['field_study' => 'incomplete']))
            ->assertSee('Notyet')->assertDontSee('Studydone');
    }

    public function test_the_supervisor_list_shows_the_badge_and_has_the_filter(): void
    {
        $u = $this->user('supervisor');
        $sup = Supervisor::create(['user_id' => $u->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);
        $school = PartnerSchool::create([
            'school_name' => 'North High', 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'P',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);

        foreach ([$this->fsDone, $this->notYet] as $s) {
            Deployment::create([
                'student_id' => $s->id, 'partner_school_id' => $school->id, 'supervisor_id' => $sup->id, 'program' => 'Field Study',
                'school_year' => '2026-2027', 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
                'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
            ]);
        }

        $this->actingAs($u)->get(route('supervisor.students.index'))
            ->assertOk()->assertSee('completionFilter', false)->assertSee('Field Study completed')
            ->assertSee('data-completion="Field Study completed"', false)->assertSee('data-completion="Not completed yet"', false);
    }
}
