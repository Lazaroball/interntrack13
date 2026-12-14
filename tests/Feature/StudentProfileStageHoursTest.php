<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The student's own profile shows the hours of the CURRENT stage only. */
class StudentProfileStageHoursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function student(string $type): Student
    {
        $user = User::find(DB::table('users')->insertGetId([
            'name' => 'Stu', 'email' => 'stu' . uniqid() . '@gmail.com', 'password' => bcrypt('x'), 'role' => 'student',
            'status' => 1, 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        $s = Student::create([
            'user_id' => $user->id, 'student_number' => 'S' . uniqid(), 'reference_number' => 'R' . uniqid(),
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => $type, 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 10, 'internship_hours' => 20, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
        $s->forceFill(['profile_completed_at' => now()])->save();

        return $s;
    }

    public function test_field_study_student_sees_only_field_study_hours(): void
    {
        $s = $this->student('Field Study');
        $this->actingAs($s->user)->get(route('student.profile'))
            ->assertOk()->assertSee('Field Study Hours')->assertSee('Field Study Status')
            ->assertDontSee('Internship Hours');
    }

    public function test_internship_student_sees_only_internship_hours(): void
    {
        $s = $this->student('Internship');
        $this->actingAs($s->user)->get(route('student.profile'))
            ->assertOk()->assertSee('Internship Hours')->assertSee('Internship Status')
            ->assertDontSee('Field Study Hours');
    }

    public function test_login_box_says_username(): void
    {
        $this->get('/login')->assertOk()->assertSee('placeholder="Username"', false)->assertDontSee('placeholder="Student ID"', false);
    }
}
