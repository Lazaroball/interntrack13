<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Only the Admin can reset a student's password. */
class AdminStudentPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role, array $extra = []): User
    {
        return User::find(DB::table('users')->insertGetId($extra + [
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('old-password'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(array $userExtra = []): Student
    {
        $user = $this->user('student', $userExtra + ['email' => 'ana@gmail.com', 'email_verified_at' => now(), 'must_change_password' => false]);

        $student = Student::create([
            'user_id' => $user->id, 'student_number' => '2021-0001', 'reference_number' => '2021-0001',
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
        $student->forceFill(['profile_completed_at' => now()])->save();

        return $student;
    }

    public function test_the_admin_resets_a_student_password_and_sees_the_new_one_once(): void
    {
        $student = $this->student();
        $admin   = $this->user('admin');

        $response = $this->actingAs($admin)->post(route('admin.student-records.reset-password', $student))
            ->assertRedirect()->assertSessionHas('password_reset');

        $reset = session('password_reset');
        $this->assertSame('2021-0001', $reset['username']);
        $this->assertMatchesRegularExpression('/^Intern@[0-9A-F]{6}$/', $reset['password']);

        $user = $student->user->fresh();
        $this->assertTrue(Hash::check($reset['password'], $user->password));
        $this->assertFalse(Hash::check('old-password', $user->password));
        $this->assertTrue($user->must_change_password);

        // The new password and the Student ID are shown on the page once.
        $this->actingAs($admin)->withSession(['password_reset' => $reset])
            ->get(route('admin.student-records.index'))
            ->assertOk()->assertSee($reset['password'])->assertSee('Reset password');
    }

    public function test_the_student_must_choose_a_new_password_and_keeps_the_verified_email(): void
    {
        $student = $this->student();
        $this->actingAs($this->user('admin'))->post(route('admin.student-records.reset-password', $student));

        $fresh = $student->fresh();
        $this->assertNull($fresh->profile_completed_at);

        // The student is sent to "Complete your profile", which asks for the new password.
        $this->actingAs($fresh->user)->get(route('student.dashboard'))->assertRedirect(route('student.profile.complete'));
        $this->actingAs($fresh->user)->get(route('student.profile.complete'))->assertOk()->assertSee('New Password');

        $this->actingAs($fresh->user)->post(route('student.profile.complete.store'), [
            'email' => 'ana@gmail.com', 'terms' => '1', 'password' => 'My-new-pass-123', 'password_confirmation' => 'My-new-pass-123',
        ])->assertRedirect(route('student.dashboard'));

        $user = $fresh->user->fresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->email_verified_at, 'the email stays verified');
        $this->assertTrue(Hash::check('My-new-pass-123', $user->password));
    }

    public function test_the_student_is_signed_out_of_other_devices(): void
    {
        $student = $this->student();
        DB::table('sessions')->insert([
            'id' => 'abc', 'user_id' => $student->user_id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x',
            'payload' => 'x', 'last_activity' => now()->timestamp,
        ]);
        DB::table('sessions')->insert([
            'id' => 'def', 'user_id' => $this->user('admin')->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x',
            'payload' => 'x', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($this->user('admin'))->post(route('admin.student-records.reset-password', $student));

        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
        $this->assertDatabaseHas('sessions', ['id' => 'def']);
    }

    public function test_the_reset_is_logged_without_the_password(): void
    {
        $student = $this->student();
        $this->actingAs($this->user('admin'))->post(route('admin.student-records.reset-password', $student));

        $log = ActivityLog::where('action', 'Reset password')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('2021-0001', $log->description);
        $this->assertStringNotContainsString('Intern@', $log->description);
    }

    public function test_nobody_but_the_admin_can_reset_a_student_password(): void
    {
        $student = $this->student();

        foreach (['coordinator', 'program_head', 'supervising_teacher', 'supervisor', 'student'] as $role) {
            $this->actingAs($this->user($role))->post(route('admin.student-records.reset-password', $student))->assertForbidden();
        }

        $this->assertTrue(Hash::check('old-password', $student->user->fresh()->password));
    }

    public function test_an_archived_student_cannot_be_reset(): void
    {
        $student = $this->student();
        $student->forceFill(['archived_at' => now(), 'archive_reason' => 'passed'])->save();

        $this->actingAs($this->user('admin'))->post(route('admin.student-records.reset-password', $student->id))->assertNotFound();
        $this->assertTrue(Hash::check('old-password', $student->user->fresh()->password));
    }
}
