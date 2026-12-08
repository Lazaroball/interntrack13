<?php

namespace Tests\Feature;

use App\Models\ActivityPeriod;
use App\Models\Student;
use App\Models\StagePeriod;
use App\Models\TermSetting;
use App\Models\TermWindow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin Field Study / Internship dates: current stage, coordinator limits, closing week and archive. */
class AdminStageDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $coord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 9));

        $this->admin = $this->user('admin');
        $this->coord = $this->user('coordinator');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function windows(): void
    {
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Field Study', 'start_date' => '2026-09-01', 'end_date' => '2026-11-16']);
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Internship', 'start_date' => '2027-01-11', 'end_date' => '2027-05-29']);
    }

    private function save(array $fs, array $in = [])
    {
        return $this->actingAs($this->admin)->put(route('admin.term.update'), ['dates' => [
            'Field Study' => ['start_date' => $fs[0] ?? null, 'end_date' => $fs[1] ?? null],
            'Internship'  => ['start_date' => $in[0] ?? null, 'end_date' => $in[1] ?? null],
        ]]);
    }

    public function test_the_admin_saves_both_stage_dates(): void
    {
        $this->save(['2026-09-01', '2026-11-16'], ['2027-01-11', '2027-05-29'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(2, TermWindow::count());
        $this->assertSame(2, \App\Models\ActivityLog::where('module', 'Stage Dates')->count());
        $this->assertSame('Field Study', TermSetting::stage());
        $this->actingAs($this->admin)->get(route('admin.term.edit'))->assertOk()->assertSee('Stage Dates')->assertSee('Running');
    }

    public function test_dates_are_checked(): void
    {
        $this->save(['2026-09-01', null])->assertSessionHasErrors('dates.Field Study.end_date');
        $this->save(['2026-11-16', '2026-09-01'])->assertSessionHasErrors('dates.Field Study.end_date');
        $this->save(['2026-09-01', '2026-11-16'], ['2026-11-10', '2027-05-29'])->assertSessionHasErrors('dates.Internship.start_date');
        $this->save(['2025-09-01', '2025-11-16'])->assertSessionHasErrors('dates.Field Study.start_date');
        $this->assertSame(0, TermWindow::count());
    }

    public function test_the_current_stage_follows_the_dates(): void
    {
        $this->windows();

        $this->assertSame('Field Study', TermSetting::stage());
        $this->assertSame(TermSetting::FIRST, TermSetting::semester());

        // Between the stages: the next one that starts.
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        $this->assertSame('Internship', TermSetting::stage());

        Carbon::setTestNow(Carbon::create(2027, 3, 1));
        $this->assertSame('Internship', TermSetting::stage());
        $this->assertSame(TermSetting::SECOND, TermSetting::semester());

        // After the last stage: the latest one.
        Carbon::setTestNow(Carbon::create(2027, 5, 31));
        $this->assertSame('Internship', TermSetting::stage());

        // A new school year with no dates yet: the calendar is used until the admin sets them.
        Carbon::setTestNow(Carbon::create(2027, 6, 15));
        $this->assertSame('Field Study', TermSetting::stage());
    }

    public function test_coordinator_dates_must_be_inside_the_admin_dates(): void
    {
        $this->windows();
        $put = fn (array $fs1) => $this->actingAs($this->coord)->put(route('coordinator.requirements.periods.update'), [
            'school_year' => '2026-2027',
            'periods'     => ['field_study_1' => ['start_date' => $fs1[0], 'end_date' => $fs1[1]]],
        ]);

        $put(['2026-08-01', '2026-10-01'])->assertSessionHasErrors('periods.field_study_1.start_date');
        $put(['2026-09-10', '2026-12-01'])->assertSessionHasErrors('periods.field_study_1.start_date');
        $this->assertSame(0, StagePeriod::count());

        $put(['2026-09-07', '2026-11-13'])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-07', StagePeriod::first()->start_date->format('Y-m-d'));
    }

    public function test_activity_dates_follow_the_same_rule_and_need_admin_dates_first(): void
    {
        $put = fn () => $this->actingAs($this->coord)->put(route('coordinator.activities.periods.update'), [
            'school_year' => '2026-2027',
            'periods'     => ['internship' => ['start_date' => '2027-02-01', 'end_date' => '2027-05-01']],
        ]);

        $put()->assertSessionHasErrors('periods.internship.start_date');   // admin has set nothing yet
        $this->assertSame(0, ActivityPeriod::count());

        $this->windows();
        $put()->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityPeriod::count());
    }

    public function test_old_coordinator_dates_outside_the_window_are_flagged_not_rejected(): void
    {
        $this->windows();
        StagePeriod::create(['school_year' => '2026-2027', 'stage_key' => 'field_study_1', 'start_date' => '2026-08-15', 'end_date' => '2026-11-30']);

        $this->actingAs($this->coord)->get(route('coordinator.requirements.definitions.index', ['school_year' => '2026-2027']))
            ->assertOk()->assertSee('outside the admin');

        // Saving the same old dates again is not blocked.
        $this->actingAs($this->coord)->put(route('coordinator.requirements.periods.update'), [
            'school_year' => '2026-2027',
            'periods'     => ['field_study_1' => ['start_date' => '2026-08-15', 'end_date' => '2026-11-30']],
        ])->assertSessionHasNoErrors();
    }

    public function test_a_reopening_can_last_only_until_the_closing_week_ends(): void
    {
        $this->windows();
        StagePeriod::create(['school_year' => '2026-2027', 'stage_key' => 'field_study_1', 'start_date' => '2026-09-07', 'end_date' => '2026-11-13']);
        Carbon::setTestNow(Carbon::create(2026, 11, 18));

        $reopen = fn (string $until) => $this->actingAs($this->coord)->patch(route('coordinator.requirements.periods.reopen'), [
            'school_year' => '2026-2027', 'stage_key' => 'field_study_1', 'reopened_until' => $until,
        ]);

        $reopen('2026-11-30')->assertSessionHas('error');                 // grace ends Nov 23
        $this->assertNull(StagePeriod::first()->reopened_until);

        $reopen('2026-11-23')->assertSessionHas('success');
        $this->assertSame('2026-11-23', StagePeriod::first()->reopened_until->format('Y-m-d'));
    }

    private function student(string $number, array $extra = []): Student
    {
        $user = $this->user('student');

        return Student::create($extra + [
            'user_id' => $user->id, 'student_number' => $number, 'reference_number' => $number,
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
    }

    public function test_a_week_after_the_end_date_the_stage_closes_and_only_finished_students_are_archived(): void
    {
        $this->windows();
        $done = $this->student('20231301', ['field_study_completed_at' => Carbon::create(2026, 11, 14)]);
        $open = $this->student('20231302');

        // End date Nov 16, grace ends Nov 23: nothing happens yet.
        Carbon::setTestNow(Carbon::create(2026, 11, 23, 2));
        Artisan::call('terms:close-ended');
        $this->assertNull($done->fresh()->archived_at);
        $this->assertNull(TermWindow::where('stage', 'Field Study')->first()->closed_at);

        // The day after the closing week.
        Carbon::setTestNow(Carbon::create(2026, 11, 24, 2));
        Artisan::call('terms:close-ended');

        $this->assertNotNull($done->fresh()->archived_at, 'finished students are archived');
        $this->assertNull($open->fresh()->archived_at, 'unfinished students stay active');
        $this->assertNotNull(TermWindow::where('stage', 'Field Study')->first()->closed_at);
        $this->assertNull(TermWindow::where('stage', 'Internship')->first()->closed_at);

        // Running it again changes nothing.
        $this->assertSame(0, Artisan::call('terms:close-ended'));
    }

    public function test_extending_the_end_date_gives_the_stage_its_closing_week_again(): void
    {
        $this->windows();
        Carbon::setTestNow(Carbon::create(2026, 11, 24, 2));
        Artisan::call('terms:close-ended');
        $this->assertNotNull(TermWindow::where('stage', 'Field Study')->first()->closed_at);

        // The admin extends Field Study to Dec 11 (still inside the school year).
        $this->save(['2026-09-01', '2026-12-11'], ['2027-01-11', '2027-05-29'])->assertSessionHasNoErrors();

        $this->assertNull(TermWindow::where('stage', 'Field Study')->first()->closed_at);
    }

    public function test_only_the_admin_sets_the_dates(): void
    {
        $this->actingAs($this->coord)->put(route('admin.term.update'), ['dates' => []])->assertStatus(403);
    }

    public function test_dates_that_are_already_over_never_archive_anyone_by_surprise(): void
    {
        $done = $this->student('20231310', ['field_study_completed_at' => Carbon::create(2026, 11, 1)]);

        // Today is Oct 1 in these tests, so use a Field Study that ended in the past.
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 9));
        $this->save(['2026-09-01', '2026-11-16'], ['2027-01-11', '2027-05-29'])->assertSessionHas('success');

        $this->assertNotNull(TermWindow::where('stage', 'Field Study')->first()->closed_at);

        Artisan::call('terms:close-ended');
        $this->assertNull($done->fresh()->archived_at);
    }
}
