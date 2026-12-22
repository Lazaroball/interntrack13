<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\FieldStudyGrade;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Supervisor's Students list shows Passed / Failed (no Status column). */
class SupervisorStudentResultTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(string $first, string $no): Student
    {
        return Student::create([
            'user_id' => $this->user('student')->id, 'student_number' => $no, 'reference_number' => $no,
            'first_name' => $first, 'last_name' => 'Tester', 'program' => 'BPED', 'course_code' => 'X',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
    }

    public function test_the_list_has_a_result_column_and_no_status_column(): void
    {
        $this->withoutVite();
        $u   = $this->user('supervisor');
        $sup = Supervisor::create(['user_id' => $u->id, 'employee_number' => 'E-1', 'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true]);
        $school = PartnerSchool::create([
            'school_name' => 'North High', 'school_type' => 'Public', 'address' => '1 St', 'principal_name' => 'P',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 5, 'moa_status' => 'active',
        ]);

        $passed  = $this->student('Pia', '2021-1');
        $failed  = $this->student('Fay', '2021-2');
        $pending = $this->student('Pen', '2021-3');

        foreach ([$passed, $failed, $pending] as $s) {
            Deployment::create([
                'student_id' => $s->id, 'partner_school_id' => $school->id, 'supervisor_id' => $sup->id, 'program' => 'Field Study',
                'school_year' => '2026-2027', 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
                'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => 'deployed',
            ]);
        }

        FieldStudyGrade::create(['student_id' => $passed->id, 'level' => 1, 'grade' => 90, 'final_grade' => 90, 'passing_grade' => 75, 'result' => 'passed']);
        FieldStudyGrade::create(['student_id' => $failed->id, 'level' => 1, 'grade' => 60, 'final_grade' => 60, 'passing_grade' => 75, 'result' => 'failed']);

        $html = $this->actingAs($u)->get(route('supervisor.students.index'))->assertOk()->getContent();

        $this->assertStringContainsString('>Result</th>', $html);
        $this->assertStringNotContainsString('>Status</th>', $html);
        $this->assertStringNotContainsString('Deployed', $html);
        $this->assertStringContainsString('Passed', $html);
        $this->assertStringContainsString('Failed', $html);
    }
}
