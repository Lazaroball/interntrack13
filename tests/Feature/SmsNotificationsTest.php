<?php

namespace Tests\Feature;

use App\Models\ObservationSchedule;
use App\Models\RequirementDefinition;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\TermWindow;
use App\Models\User;
use App\Services\SmsGate;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** TextBee texts: which events send one, and the rules that protect the quota. */
class SmsNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private int $gatewayStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'sms.driver'           => 'textbee',
            'sms.textbee.api_key'  => 'secret-key',
            'sms.textbee.device_id' => 'dev-1',
            'sms.send_after_response' => false, // tests call sms:flush themselves
        ]);

        // 10:00 in Manila: inside the sending hours.
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 10, 0, 0, 'Asia/Manila'));

        Http::fake(fn () => Http::response(['data' => ['success' => true]], $this->gatewayStatus));

        SmsSetting::current()->update(['enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, array $extra = []): User
    {
        return User::find(DB::table('users')->insertGetId($extra + [
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(string $number = '2021-0001', ?string $mobile = '09171234567', array $extra = []): Student
    {
        return Student::create($extra + [
            'user_id' => $this->user('student')->id, 'student_number' => $number, 'reference_number' => $number,
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
            'mobile_number' => $mobile,
        ]);
    }

    private function accept(Student $s): void
    {
        $s->update(['field_study_status' => 'accepted']);
    }

    private function later(int $minutes = 4): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
    }

    /* ------------------------------------------------------------- queueing */

    public function test_nothing_is_queued_while_sms_is_off(): void
    {
        SmsSetting::current()->update(['enabled' => false]);

        $this->accept($this->student());

        $this->assertSame(0, SmsLog::count());
    }

    public function test_an_important_event_queues_a_text_that_is_due_at_once(): void
    {
        $s = $this->student();
        $this->accept($s);

        $row = SmsLog::sole();
        $this->assertSame('stage.accepted', $row->event);
        $this->assertSame('+639171234567', $row->to);
        $this->assertSame('pending', $row->status);
        $this->assertTrue($row->send_after->lte(now()), 'no waiting time: due right away');

        // The in-app notice exists as always.
        $this->assertSame(1, $s->user->notifications()->count());
    }

    public function test_students_without_a_valid_number_get_no_text_but_still_the_app_notice(): void
    {
        $none = $this->student('2021-0002', null);
        $bad  = $this->student('2021-0003', '12345');
        $this->accept($none);
        $this->accept($bad);

        $this->assertSame(0, SmsLog::count());
        $this->assertSame(1, $none->user->notifications()->count());
    }

    public function test_the_number_of_the_user_account_is_used_when_the_student_row_has_none(): void
    {
        $s = $this->student('2021-0004', null);
        $s->user->forceFill(['mobile_number' => '+63 917 555 0000'])->save();
        $this->accept($s);

        $this->assertSame('+639175550000', SmsLog::sole()->to);
    }

    public function test_an_event_the_admin_switched_off_sends_no_text(): void
    {
        SmsSetting::current()->update(['events' => ['deployment.approved']]);

        $this->accept($this->student());

        $this->assertSame(0, SmsLog::count());
    }

    public function test_events_that_are_not_on_the_list_never_send_a_text(): void
    {
        $s = $this->student();
        \App\Support\Notices::student($s, 'student.block_changed', ['block' => '2', 'code_text' => '']);
        \App\Models\Student::find($s->id)->forceFill(['field_study_completed_at' => now()])->save();

        $this->assertSame(0, SmsLog::count());
    }

    public function test_the_same_text_is_not_queued_twice(): void
    {
        $s = $this->student();
        \App\Notifications\StudentNotice::send($s, 'Accepted for Field Study', 'You are in.', null, 'stage.accepted');
        \App\Notifications\StudentNotice::send($s, 'Accepted for Field Study', 'You are in.', null, 'stage.accepted');

        $this->assertSame(1, SmsLog::count());
    }

    /* -------------------------------------------------------------- sending */

    public function test_flush_sends_through_textbee_and_marks_it_sent(): void
    {
        $this->accept($this->student());

        // No waiting time: due at once.
        Artisan::call('sms:flush');

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.textbee.dev/api/v1/gateway/send-sms'
            && $r->hasHeader('x-api-key', 'secret-key')
            && $r['recipients'] === ['+639171234567']
            && $r['deviceId'] === 'dev-1'
            && str_starts_with($r['message'], 'InternTrack: ')
            && mb_strlen($r['message']) <= 160);

        $row = SmsLog::sole();
        $this->assertSame('sent', $row->status);
        $this->assertNotNull($row->sent_at);
        $this->assertSame(1, SmsGate::sentToday());
        $this->assertSame(1, SmsGate::sentThisMonth());
    }

    public function test_no_text_is_sent_when_the_student_already_read_the_notice(): void
    {
        $s = $this->student();
        $this->accept($s);
        $s->user->notifications()->update(['read_at' => now()]);

        $this->later();
        Artisan::call('sms:flush');

        Http::assertNothingSent();
        $this->assertSame('skipped', SmsLog::sole()->status);
        $this->assertSame('Already read in the app', SmsLog::sole()->reason);
    }

    public function test_notices_waiting_together_become_one_text(): void
    {
        $s = $this->student();
        $this->accept($s);
        \App\Notifications\StudentNotice::send($s, 'Requirement needs correction', 'Fix it.', null, 'requirement.rejected');

        $this->later();
        Artisan::call('sms:flush');

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['message'], '2 updates'));
        $this->assertSame(1, SmsLog::where('status', 'sent')->count());
        $this->assertSame(1, SmsLog::where('status', 'merged')->count());
        $this->assertSame(1, SmsGate::sentThisMonth(), 'a merged text counts once');
    }

    public function test_texts_made_at_night_wait_for_the_morning(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 21, 30, 0, 'Asia/Manila'));
        $s = $this->student();
        $this->accept($s);

        $row = SmsLog::sole();
        $this->assertSame('2026-10-02 08:00', $row->send_after->timezone('Asia/Manila')->format('Y-m-d H:i'));

        Carbon::setTestNow(Carbon::create(2026, 10, 1, 22, 0, 0, 'Asia/Manila'));
        Artisan::call('sms:flush');
        Http::assertNothingSent();

        Carbon::setTestNow(Carbon::create(2026, 10, 2, 8, 1, 0, 'Asia/Manila'));
        Artisan::call('sms:flush');
        Http::assertSentCount(1);
    }

    public function test_the_monthly_limit_stops_sending(): void
    {
        SmsSetting::current()->update(['monthly_limit' => 1]);
        SmsLog::create(['event' => 'test', 'message' => 'x', 'status' => 'sent', 'sent_at' => now()->subHours(2)]);

        $this->accept($this->student());
        $this->later();
        Artisan::call('sms:flush');

        Http::assertNothingSent();
        $this->assertSame('Monthly limit reached', SmsLog::where('event', 'stage.accepted')->sole()->reason);
    }

    public function test_the_daily_limit_moves_the_text_to_tomorrow(): void
    {
        SmsSetting::current()->update(['daily_limit' => 1]);
        SmsLog::create(['event' => 'test', 'message' => 'x', 'status' => 'sent', 'sent_at' => now()->subMinutes(30)]);

        $this->accept($this->student());
        $this->later();
        Artisan::call('sms:flush');

        Http::assertNothingSent();
        $row = SmsLog::where('event', 'stage.accepted')->sole();
        $this->assertSame('pending', $row->status);
        $this->assertSame('2026-10-02 08:00', $row->send_after->timezone('Asia/Manila')->format('Y-m-d H:i'));
    }

    public function test_one_student_gets_at_most_the_daily_cap(): void
    {
        SmsSetting::current()->update(['per_student_daily' => 1]);
        $s = $this->student();
        SmsLog::create(['user_id' => $s->user_id, 'student_id' => $s->id, 'event' => 'x', 'message' => 'x', 'status' => 'sent', 'sent_at' => now()->subHour()]);

        $this->accept($s);
        $this->later();
        Artisan::call('sms:flush');

        Http::assertNothingSent();
        $this->assertSame('Daily limit per student reached', SmsLog::where('event', 'stage.accepted')->sole()->reason);
    }

    public function test_a_gateway_error_is_retried_and_then_marked_failed(): void
    {
        $this->gatewayStatus = 500;

        $this->accept($this->student());

        for ($i = 0; $i < 3; $i++) {
            $this->later(11);
            Artisan::call('sms:flush');
        }

        $row = SmsLog::sole();
        $this->assertSame('failed', $row->status);
        $this->assertSame(3, $row->attempts);
        $this->assertNotEmpty($row->reason);
    }

    public function test_long_messages_are_cut_to_one_text_and_use_plain_characters(): void
    {
        $text = SmsGate::fit('Your requirement “Résumé” needs correction. Reason: ' . str_repeat('very long reason ', 20));

        $this->assertLessThanOrEqual(160, mb_strlen($text));
        $this->assertStringEndsWith('...', $text);
        $this->assertSame($text, \Illuminate\Support\Str::ascii($text));
    }

    public function test_mobile_numbers_are_normalised(): void
    {
        $this->assertSame('+639171234567', SmsService::international('09171234567'));
        $this->assertSame('+639171234567', SmsService::international('9171234567'));
        $this->assertSame('+639171234567', SmsService::international('+63 917 123 4567'));
        $this->assertNull(SmsService::international('0212345678'));
        $this->assertNull(SmsService::international(null));
    }

    /* ----------------------------------------------------------- the events */

    public function test_a_scheduled_visit_notifies_the_student_and_queues_a_text(): void
    {
        $s = $this->student();
        $supervisor = Supervisor::create([
            'user_id' => $this->user('supervisor')->id, 'employee_number' => 'E-1',
            'first_name' => 'Sam', 'last_name' => 'Visor', 'status' => true,
        ]);

        ObservationSchedule::create([
            'student_id' => $s->id, 'supervisor_id' => $supervisor->id, 'program' => 'Internship',
            'observation_date' => '2026-10-20', 'observation_time' => '09:30', 'venue' => 'Sample High School',
            'status' => 'scheduled',
        ]);

        $notice = $s->user->notifications()->first();
        $this->assertSame('Visit scheduled', $notice->data['title']);
        $this->assertStringContainsString('Oct 20, 2026', $notice->data['message']);
        $this->assertStringContainsString('9:30 AM', $notice->data['message']);
        $this->assertStringContainsString('Sample High School', $notice->data['message']);

        $this->assertSame('schedule.set', SmsLog::sole()->event);
    }

    private function windows(): void
    {
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Field Study', 'start_date' => '2026-09-01', 'end_date' => '2026-11-16']);
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Internship', 'start_date' => '2027-01-11', 'end_date' => '2027-05-29']);
    }

    public function test_the_seven_day_reminder_texts_only_students_who_still_miss_requirements(): void
    {
        $this->windows();
        $behind = $this->student('2021-0010');
        $done   = $this->student('2021-0011');

        $def = RequirementDefinition::create([
            'name' => 'Resume', 'stage' => 'Field Study', 'phase' => 'initial', 'is_required' => true, 'is_active' => true,
        ]);
        DB::table('requirements')->insert([
            'student_id' => $done->id, 'requirement_definition_id' => $def->id, 'status' => 'approved', 'file_path' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 11, 10, 8, 0, 0, 'Asia/Manila'));
        Artisan::call('terms:remind');

        // Both are told in the app, only the one who is behind gets a text.
        $this->assertSame(1, $behind->user->notifications()->count());
        $this->assertSame(1, $done->user->notifications()->count());

        $row = SmsLog::sole();
        $this->assertSame('student.stage_ending', $row->event);
        $this->assertSame($behind->id, $row->student_id);
    }

    public function test_the_last_day_of_the_closing_week_notifies_unfinished_students_once(): void
    {
        $this->windows();
        $open = $this->student('2021-0020');
        $fin  = $this->student('2021-0021', '09170000001', ['field_study_completed_at' => '2026-11-01 10:00:00']);

        // End date Nov 16 + 7 days = Nov 23.
        Carbon::setTestNow(Carbon::create(2026, 11, 23, 8, 0, 0, 'Asia/Manila'));
        Artisan::call('terms:remind');
        Artisan::call('terms:remind');

        $this->assertSame(1, $open->user->notifications()->where('data->title', 'like', 'Last day of the Field Study%')->count());
        $this->assertSame(0, $fin->user->notifications()->count());

        $this->assertSame('student.stage_grace', SmsLog::sole()->event);
        $this->assertNotNull(TermWindow::where('stage', 'Field Study')->first()->notified_grace_at);
    }

    /* ---------------------------------------------------------- admin page */

    public function test_only_the_admin_opens_the_sms_page(): void
    {
        $this->actingAs($this->user('coordinator'))->get(route('admin.sms.edit'))->assertForbidden();

        $this->actingAs($this->user('admin'))->get(route('admin.sms.edit'))
            ->assertOk()->assertSee('Send text messages')->assertSee('Accepted for Field Study or Internship');
    }

    public function test_the_admin_saves_the_settings(): void
    {
        $this->actingAs($this->user('admin'))->put(route('admin.sms.update'), [
            'enabled'           => '1',
            'events'            => ['stage.accepted', 'schedule.set'],
            'per_student_daily' => 1,
            'daily_limit'       => 40,
            'monthly_limit'     => 250,
            'quiet_start'       => '09:00',
            'quiet_end'         => '18:00',
        ])->assertSessionHasNoErrors();

        $s = SmsSetting::current();
        $this->assertTrue($s->enabled);
        $this->assertSame(['stage.accepted', 'schedule.set'], $s->events);
        $this->assertSame(250, $s->monthly_limit);
        $this->assertSame('18:00', $s->quiet_end);
        $this->assertFalse($s->allows('deployment.approved'));
    }

    public function test_switching_every_event_off_really_turns_them_all_off(): void
    {
        $this->actingAs($this->user('admin'))->put(route('admin.sms.update'), [
            'enabled' => '1', 'per_student_daily' => 2, 'daily_limit' => 45, 'monthly_limit' => 300,
            'quiet_start' => '08:00', 'quiet_end' => '20:00',
        ])->assertSessionHasNoErrors();

        $this->accept($this->student());

        $this->assertSame([], SmsSetting::current()->events);
        $this->assertSame(0, SmsLog::count());
    }

    public function test_the_end_time_must_be_after_the_start_time(): void
    {
        $this->actingAs($this->user('admin'))->put(route('admin.sms.update'), [
            'per_student_daily' => 2, 'daily_limit' => 45, 'monthly_limit' => 300,
            'quiet_start' => '20:00', 'quiet_end' => '08:00',
        ])->assertSessionHasErrors('quiet_end');
    }

    public function test_the_test_button_sends_one_text_and_logs_it(): void
    {
        $this->actingAs($this->user('admin'))->post(route('admin.sms.test'), ['number' => '09171234567'])
            ->assertSessionHas('success');

        Http::assertSentCount(1);
        $this->assertSame('sent', SmsLog::where('event', 'test')->sole()->status);
        $this->assertSame(1, SmsGate::sentThisMonth());
    }

    public function test_the_test_button_shows_the_error_when_the_phone_is_unreachable(): void
    {
        $this->gatewayStatus = 400;

        $this->actingAs($this->user('admin'))->post(route('admin.sms.test'), ['number' => '09171234567'])
            ->assertSessionHasErrors('number');

        $this->assertSame('failed', SmsLog::where('event', 'test')->sole()->status);
    }

    public function test_the_test_button_rejects_a_bad_number(): void
    {
        $this->actingAs($this->user('admin'))->post(route('admin.sms.test'), ['number' => '123'])
            ->assertSessionHasErrors('number');

        Http::assertNothingSent();
    }

    public function test_the_text_goes_out_right_after_the_response_without_the_scheduler(): void
    {
        config(['sms.send_after_response' => true]);

        $s = $this->student();
        $this->accept($s);
        $this->assertSame('pending', SmsLog::sole()->status, 'still waiting while the page is being answered');

        $this->app->terminate();   // the response has gone out

        $row = SmsLog::sole();
        $this->assertSame('sent', $row->status);
        Http::assertSentCount(1);
    }
}
