<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Notifications\VerifyStudentEmail;
use App\Services\LateEnrolleeAccountService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Students must verify a real email before they can use the app; only verified emails can reset a password. */
class StudentEmailVerificationTest extends TestCase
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
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(array $userExtra = [], array $extra = []): Student
    {
        $user = $this->user('student', $userExtra);

        $completed = array_key_exists('profile_completed_at', $extra) ? $extra['profile_completed_at'] : now();
        unset($extra['profile_completed_at']);

        $student = Student::create($extra + [
            'user_id' => $user->id, 'student_number' => 'S' . uniqid(), 'reference_number' => 'R' . uniqid(),
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);

        $student->forceFill(['profile_completed_at' => $completed])->save();

        return $student;
    }

    private function verified(): Student
    {
        return $this->student(['email' => 'ana@gmail.com', 'email_verified_at' => now()]);
    }

    /* ------------------------------------------------------------------ gate */

    public function test_an_unverified_student_is_sent_to_the_verify_page(): void
    {
        $s = $this->student(['email' => 'ana@gmail.com', 'email_verified_at' => null]);

        $this->actingAs($s->user)->get(route('student.dashboard'))->assertRedirect(route('student.email.show'));
        $this->actingAs($s->user)->get(route('student.profile'))->assertRedirect(route('student.email.show'));
        $this->actingAs($s->user)->get(route('student.email.show'))->assertOk()->assertSee('Verify Your Email');
    }

    public function test_a_made_up_email_never_counts_as_verified(): void
    {
        $s = $this->student(['email' => '2021-0001' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN, 'email_verified_at' => now()]);

        $this->actingAs($s->user)->get(route('student.dashboard'))->assertRedirect(route('student.email.show'));
    }

    public function test_a_verified_student_uses_the_app_normally(): void
    {
        $s = $this->verified();

        $this->actingAs($s->user)->get(route('student.dashboard'))->assertOk();
        $this->actingAs($s->user)->get(route('student.email.show'))->assertRedirect(route('student.dashboard'));
    }

    public function test_a_student_without_a_completed_profile_goes_to_the_profile_page_first(): void
    {
        $s = $this->student(['email_verified_at' => null], ['profile_completed_at' => null]);

        $this->actingAs($s->user)->get(route('student.dashboard'))->assertRedirect(route('student.profile.complete'));
        $this->actingAs($s->user)->get(route('student.profile.complete'))->assertOk();
    }

    public function test_other_roles_are_not_affected(): void
    {
        $admin = $this->user('admin', ['email_verified_at' => null]);

        $this->actingAs($admin)->get(route('admin.sms.edit'))->assertOk();
    }

    public function test_an_unverified_student_can_log_out(): void
    {
        $s = $this->student(['email' => 'ana@gmail.com', 'email_verified_at' => null]);

        $this->actingAs($s->user)->post(route('logout'))->assertRedirect('/login');
        $this->assertGuest();
    }

    /* ------------------------------------------------------- sending + link */

    public function test_sending_a_link_saves_the_new_email_unverified(): void
    {
        Notification::fake();
        $s = $this->student(['email' => '2021-0001' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN]);

        $this->actingAs($s->user)->post(route('student.email.send'), ['email' => ' Ana@Gmail.com '])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $s->refresh();
        $this->assertSame('ana@gmail.com', $s->user->email);
        $this->assertSame('ana@gmail.com', $s->email);
        $this->assertNull($s->user->email_verified_at);
        Notification::assertSentTo($s->user, VerifyStudentEmail::class);
    }

    public function test_made_up_and_duplicate_addresses_are_refused(): void
    {
        Notification::fake();
        $this->student(['email' => 'taken@gmail.com', 'email_verified_at' => now()]);
        $s = $this->student(['email' => 'x@gmail.com']);

        $this->actingAs($s->user)->post(route('student.email.send'), ['email' => '2021-0002' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN])
            ->assertSessionHasErrors('email');
        $this->actingAs($s->user)->post(route('student.email.send'), ['email' => 'taken@gmail.com'])
            ->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_the_link_in_the_email_verifies_the_student_even_when_logged_out(): void
    {
        Notification::fake();
        $s = $this->student(['email' => 'ana@gmail.com']);
        $this->actingAs($s->user)->post(route('student.email.send'), ['email' => 'ana@gmail.com']);

        $url = (new VerifyStudentEmail)->url($s->user->fresh());
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertRedirect(route('login'));

        $this->assertNotNull($s->user->fresh()->email_verified_at);
        $this->actingAs($s->user->fresh())->get(route('student.dashboard'))->assertOk();
    }

    public function test_a_wrong_expired_or_unsigned_link_is_refused(): void
    {
        $s = $this->student(['email' => 'ana@gmail.com']);
        $good = (new VerifyStudentEmail)->url($s->user);

        // Not signed.
        $this->get(route('student.email.verify', ['id' => $s->user_id, 'hash' => sha1('ana@gmail.com')]))->assertForbidden();

        // Signed for another address (the student changed the email after the link was sent).
        $s->user->forceFill(['email' => 'new@gmail.com'])->save();
        $this->get($good)->assertForbidden();
        $this->assertNull($s->user->fresh()->email_verified_at);

        // Expired.
        $fresh = (new VerifyStudentEmail)->url($s->user->fresh());
        $this->travel(VerifyStudentEmail::VALID_HOURS + 1)->hours();
        $this->get($fresh)->assertForbidden();
    }

    public function test_the_link_works_when_the_server_sees_a_different_scheme_or_host(): void
    {
        $s = $this->student(['email' => 'ana@gmail.com']);
        $url = (new VerifyStudentEmail)->url($s->user);

        // Same path and signature, but opened as http on another host (proxy / old APP_URL).
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
        $this->get('http://other-host.example' . $path)->assertRedirect(route('login'));

        $this->assertNotNull($s->user->fresh()->email_verified_at);
    }

    public function test_a_link_for_a_made_up_address_is_refused(): void
    {
        $s = $this->student(['email' => '2021-0003' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN]);

        $this->get((new VerifyStudentEmail)->url($s->user))->assertForbidden();
        $this->assertNull($s->user->fresh()->email_verified_at);
    }

    public function test_the_email_contains_a_working_link(): void
    {
        $s = $this->student(['email' => 'ana@gmail.com']);
        $mail = (new VerifyStudentEmail)->toMail($s->user);

        $this->assertSame('Verify your InternTrack email', $mail->subject);
        $this->assertSame((new VerifyStudentEmail)->url($s->user) !== '', true);
        $this->assertStringContainsString('/student/verify-email/' . $s->user_id . '/', $mail->actionUrl);
    }

    public function test_a_mail_server_error_is_shown_to_the_student_and_does_not_crash(): void
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));
        $s = $this->student(['email' => 'x@gmail.com']);

        $this->actingAs($s->user)->post(route('student.email.send'), ['email' => 'ana@gmail.com'])
            ->assertSessionHasErrors('email');
    }

    /* ------------------------------------------------- other places the email changes */

    public function test_completing_the_profile_sends_the_link_and_keeps_the_student_on_the_verify_page(): void
    {
        Notification::fake();
        $s = $this->student(['email' => '2021-0004' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN, 'must_change_password' => false], ['profile_completed_at' => null]);

        $this->actingAs($s->user)->post(route('student.profile.complete.store'), ['email' => 'ana@gmail.com', 'terms' => '1'])
            ->assertRedirect(route('student.email.show'));

        Notification::assertSentTo($s->user, VerifyStudentEmail::class);
        $this->assertNull($s->user->fresh()->email_verified_at);
        $this->actingAs($s->user->fresh())->get(route('student.dashboard'))->assertRedirect(route('student.email.show'));
    }

    public function test_changing_the_email_in_settings_needs_a_new_verification(): void
    {
        Notification::fake();
        $s = $this->verified();

        $this->actingAs($s->user)->put(route('student.profile.settings.update'), ['email' => 'new@gmail.com', 'mobile_number' => '09171234567'])
            ->assertRedirect(route('student.email.show'));

        $this->assertNull($s->user->fresh()->email_verified_at);
        Notification::assertSentTo($s->user, VerifyStudentEmail::class);
    }

    public function test_saving_settings_without_changing_the_email_keeps_it_verified(): void
    {
        Notification::fake();
        $s = $this->verified();

        $this->actingAs($s->user)->put(route('student.profile.settings.update'), ['email' => 'ana@gmail.com', 'mobile_number' => '09171234567'])
            ->assertRedirect(route('student.profile.settings'));

        $this->assertNotNull($s->user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    /* -------------------------------------------------------- forgot password */

    public function test_only_a_verified_student_email_receives_a_reset_link(): void
    {
        Notification::fake();
        $ok       = $this->verified();
        $unver    = $this->student(['email' => 'unver@gmail.com', 'email_verified_at' => null]);
        $made     = $this->student(['email' => '2021-0005' . LateEnrolleeAccountService::PLACEHOLDER_DOMAIN]);

        $this->post(route('password.email'), ['email' => 'ana@gmail.com'])->assertSessionHasNoErrors();
        Notification::assertSentTo($ok->user, ResetPassword::class);

        foreach ([$unver, $made] as $student) {
            $this->post(route('password.email'), ['email' => $student->user->email])->assertSessionHasErrors('email');
            Notification::assertNotSentTo($student->user, ResetPassword::class);
        }
    }

    public function test_other_roles_can_still_reset_with_an_unverified_email(): void
    {
        Notification::fake();
        $admin = $this->user('admin', ['email' => 'boss@school.edu', 'email_verified_at' => null]);

        $this->post(route('password.email'), ['email' => 'boss@school.edu'])->assertSessionHasNoErrors();
        Notification::assertSentTo($admin, ResetPassword::class);
    }

    /* --------------------------------------------------------- program head */

    public function test_the_program_head_sees_whether_the_email_is_verified(): void
    {
        $head = $this->user('program_head');
        $profile = \App\Models\ProgramHead::create(['user_id' => $head->id, 'first_name' => 'Pat', 'last_name' => 'Head']);
        $profile->syncPrograms(['BPED']);

        $a = $this->verified();
        $b = $this->student(['email' => 'b@gmail.com', 'email_verified_at' => null]);

        $this->actingAs($head)->get(route('program-head.students.show', $a))->assertOk()->assertSee('Email verified');
        $this->actingAs($head)->get(route('program-head.students.show', $b))->assertOk()->assertSee('Email not verified');
    }
}
