<?php

namespace Tests\Feature;

use App\Models\Coordinator;
use App\Models\CooperatingTeacher;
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

/** Every role opens the same student page; only the coordinator gets the action buttons. */
class SharedStudentProfileTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private PartnerSchool $north;
    private PartnerSchool $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->north = $this->school('North High School');
        $this->south = $this->school('South Academy');

        $this->student = Student::create([
            'user_id' => $this->user('student')->id, 'student_number' => '2021-0001', 'reference_number' => '2021-0001',
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'OLD-CODE',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
        $this->student->user->forceFill(['profile_photo' => 'profile-photos/ana.jpg'])->save();
        $this->student = $this->student->fresh();
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function school(string $name): PartnerSchool
    {
        return PartnerSchool::create([
            'school_name' => $name, 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'P',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);
    }

    private function deploy(PartnerSchool $school, ?int $supervisorId = null): Deployment
    {
        return Deployment::create([
            'student_id' => $this->student->id, 'partner_school_id' => $school->id, 'supervisor_id' => $supervisorId,
            'program' => 'Field Study', 'school_year' => '2026-2027', 'semester' => '1st Semester',
            'deployment_date' => '2026-09-01', 'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
        ]);
    }

    public function test_the_coordinator_still_sees_the_actions(): void
    {
        $u = $this->user('coordinator');
        Coordinator::create(['user_id' => $u->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'status' => true]);

        $this->actingAs($u)->get(route('coordinator.students.show', $this->student))
            ->assertOk()->assertSee('Ana')->assertSee('Field Study Grades')->assertSee('/storage/profile-photos/ana.jpg', false);
    }

    public function test_the_admin_opens_the_read_only_page_and_it_has_no_actions(): void
    {
        $this->actingAs($this->user('admin'))->get(route('admin.student-records.show', $this->student))
            ->assertOk()->assertSee('Ana')->assertSee('Reyes')->assertSee('Email not verified')
            ->assertDontSee('Field Study Grades')->assertDontSee('Pass Student')->assertDontSee('Deploy This Student');
    }

    public function test_the_cooperating_teacher_sees_only_students_at_their_own_school(): void
    {
        $u = $this->user('cooperating_teacher');
        CooperatingTeacher::create([
            'user_id' => $u->id, 'partner_school_id' => $this->north->id, 'first_name' => 'Tina', 'last_name' => 'Teacher', 'status' => true,
        ]);

        $this->actingAs($u)->get(route('teacher.students.show', $this->student))->assertNotFound();

        $sup = Supervisor::create(['user_id' => $this->user('supervisor')->id, 'employee_number' => 'E-9', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);
        $this->deploy($this->north, $sup->id);
        $this->deploy($this->south, $sup->id);

        $this->actingAs($u)->get(route('teacher.students.show', $this->student))
            ->assertOk()->assertSee('Ana')->assertSee('North High School')
            ->assertDontSee('South Academy')->assertDontSee('Pass Student');
    }

    public function test_the_program_head_page_keeps_the_block_change_and_has_no_pass_buttons(): void
    {
        ProgramBlock::create(['program' => 'BPED', 'name' => '1']);
        ProgramBlock::create(['program' => 'BPED', 'name' => '2']);
        $u = $this->user('program_head');
        ProgramHead::create(['user_id' => $u->id, 'first_name' => 'Pat', 'last_name' => 'Head'])->syncPrograms(['BPED']);

        $this->actingAs($u)->get(route('program-head.students.show', $this->student))
            ->assertOk()->assertSee('Ana')->assertSee('Change block')->assertDontSee('Pass Student');
    }

    public function test_the_supervisor_only_opens_assigned_students(): void
    {
        $u = $this->user('supervisor');
        $sup = Supervisor::create(['user_id' => $u->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);

        $this->actingAs($u)->get(route('supervisor.students.show', $this->student->id))->assertNotFound();

        $this->deploy($this->north, $sup->id);

        $this->actingAs($u)->get(route('supervisor.students.show', $this->student->id))
            ->assertOk()->assertSee('Ana')->assertDontSee('Deploy This Student');
    }
}
