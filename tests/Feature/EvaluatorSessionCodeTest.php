<?php

namespace Tests\Feature;

use App\Models\EvaluatorAccessCode;
use App\Models\EvaluatorProfile;
use App\Models\ObservationSchedule;
use App\Models\OtherEvaluatorResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Job 2: evaluator codes made with the Final Observation schedule (one per school + date),
 * University / Cooperating school evaluators with their own limits, and live progress.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class EvaluatorSessionCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $supUser;
    private int $supervisorId;
    private int $schoolId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');

        $this->supUser = $this->user('supervisor');
        $this->supervisorId = DB::table('supervisors')->insertGetId([
            'user_id' => $this->supUser->id, 'first_name' => 'Sam', 'last_name' => 'Sup',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->schoolId = DB::table('partner_schools')->insertGetId([
            'school_name' => 'Rizal High', 'address' => 'Somewhere', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => ucfirst($role) . ' User', 'email' => $role . uniqid() . '@test.local',
            'password' => bcrypt('x'), 'role' => $role, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function student(string $name, string $block = 'A'): int
    {
        $u = $this->user('student');
        $n = uniqid();

        $id = DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n",
            'first_name' => $name, 'last_name' => 'Intern', 'program' => 'BSEd', 'block' => $block,
            'program_type' => 'Internship', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deployments')->insert([
            'student_id' => $id, 'partner_school_id' => $this->schoolId, 'supervisor_id' => $this->supervisorId,
            'program' => 'Internship', 'status' => 'deployed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function schedule(array $ids, string $date, int $uni = 1, int $school = 2, string $block = '__all__')
    {
        return $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'), [
            'partner_school_id' => $this->schoolId, 'major' => '__all__', 'block' => $block,
            'student_ids' => $ids, 'observation_date' => $date, 'observation_time' => '09:00',
            'university_evaluators' => $uni, 'school_evaluators' => $school,
        ]);
    }

    private function photo(): string
    {
        $img = imagecreatetruecolor(240, 240);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /** Join as an evaluator in a fresh browser session. */
    private function join(string $plain, string $type, string $name)
    {
        $this->flushSession();
        $this->post(route('evaluator.login.store'), ['code' => $plain])->assertRedirect(route('evaluator.profile'));

        return $this->post(route('evaluator.profile.save'), [
            'evaluator_type' => $type, 'evaluator_name' => $name, 'evaluator_role' => 'Teacher', 'evaluator_school' => 'Rizal High',
        ]);
    }

    public function test_scheduling_makes_one_session_code_with_two_limits_and_qr(): void
    {
        $a = $this->student('Ana', 'A');
        $b = $this->student('Ben', 'A');
        $c = $this->student('Cid', 'B');
        $today = today()->toDateString();

        $this->schedule([$a, $b], $today, 1, 2)->assertSessionHasNoErrors();
        // Another block, same school and date: same session code; its limits are updated.
        $this->schedule([$c], $today, 2, 3)->assertSessionHasNoErrors();

        $this->assertSame(1, EvaluatorAccessCode::count());
        $code = EvaluatorAccessCode::first();
        $this->assertSame($today, $code->session_date->toDateString());
        $this->assertEqualsCanonicalizing([$a, $b, $c], $code->students()->pluck('students.id')->all());
        $this->assertSame(2, $code->max_university_evaluators);
        $this->assertSame(3, $code->max_school_evaluators);
        $this->assertSame(5, $code->max_evaluators);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code->plainCode());
        $this->assertSame($code->id, EvaluatorAccessCode::findByPlain($code->plainCode())->id);

        // Shown on the Evaluation page with a QR button.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))
            ->assertOk()->assertSee($code->plainCode())->assertSee('Show QR')->assertSee('Rizal High')
            ->assertSee('University 0 / 2')->assertSee('Coop. school 0 / 3');

        // The QR link fills the code in.
        $this->get(route('evaluator.login', ['code' => $code->plainCode()]))->assertOk()->assertSee($code->plainCode());

        // At least one evaluator is required.
        $d = $this->student('Dan');
        $this->schedule([$d], today()->addDay()->toDateString(), 0, 0)->assertSessionHasErrors('university_evaluators');

        // Limits can be changed from the Evaluation page.
        $this->actingAs($this->supUser)->patch(route('supervisor.evaluator-codes.capacity', $code), [
            'university_evaluators' => 1, 'school_evaluators' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $code->fresh()->max_evaluators);
    }

    public function test_evaluators_join_by_kind_within_limits_and_progress_is_live(): void
    {
        $a = $this->student('Ana');
        $b = $this->student('Ben');
        $this->schedule([$a, $b], today()->toDateString(), 1, 1)->assertSessionHasNoErrors();
        $plain = EvaluatorAccessCode::first()->plainCode();

        // University evaluator joins and sees both students.
        $this->join($plain, 'university', 'Dr. Uni')->assertRedirect(route('evaluator.form'));
        $this->get(route('evaluator.form'))->assertOk()->assertSee('Ana')->assertSee('Ben')->assertSee('University evaluator');

        $this->post(route('evaluator.submit', $a), ['final_grade' => 90, 'photo_data' => $this->photo()])
            ->assertRedirect(route('evaluator.form'))->assertSessionHasNoErrors();
        $this->assertSame('university', OtherEvaluatorResult::first()->evaluator_type);

        // A second University evaluator does not fit (limit 1).
        $this->join($plain, 'university', 'Prof. Two')->assertSessionHasErrors('evaluator_type');
        $this->assertSame(1, EvaluatorProfile::count());

        // A Cooperating school evaluator fits.
        $this->join($plain, 'school', 'Mrs. Coop')->assertRedirect(route('evaluator.form'));
        $this->post(route('evaluator.submit', $a), ['final_grade' => 86, 'photo_data' => $this->photo()])
            ->assertSessionHasNoErrors();

        // Supervisor sees live progress per student; Ben is still waiting.
        $this->flushSession();
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))
            ->assertSee('University 1 / 1')->assertSee('Coop. school 1 / 1')
            ->assertSee('Dr. Uni')->assertSee('Mrs. Coop')
            ->assertSee('Coop. school 0 / 1');

        // The coordinator sees it too, on the list and on the student page.
        $coord = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $coord->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($coord)->get(route('coordinator.grades.internship'))
            ->assertOk()->assertSee('University 1 / 1')->assertSee('Coop. school 0 / 1');
        $this->actingAs($coord)->get(route('coordinator.grades.internship.show', $a))
            ->assertOk()->assertSee('University 1 / 1')->assertSee('Dr. Uni');
    }

    public function test_reschedule_moves_and_cancel_removes_the_student(): void
    {
        $a = $this->student('Ana');
        $b = $this->student('Ben');
        $this->schedule([$a, $b], today()->addDay()->toDateString(), 1, 2)->assertSessionHasNoErrors();
        $first = EvaluatorAccessCode::first();

        // Reschedule Ana to another day: she moves to that day's code (same limits).
        $obs = ObservationSchedule::where('student_id', $a)->first();
        $this->actingAs($this->supUser)->put(route('supervisor.final-observations.update', $obs), [
            'observation_date' => today()->addDays(2)->toDateString(), 'observation_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->assertEquals([$b], $first->students()->pluck('students.id')->all());
        $second = EvaluatorAccessCode::whereDate('session_date', today()->addDays(2))->first();
        $this->assertNotNull($second);
        $this->assertEquals([$a], $second->students()->pluck('students.id')->all());
        $this->assertSame(2, $second->max_school_evaluators);

        // Cancel Ana: removed; her code has no students left, so it is revoked.
        $this->actingAs($this->supUser)->patch(route('supervisor.final-observations.cancel', $obs))->assertSessionHas('success');
        $this->assertNotNull($second->fresh()->revoked_at);
        $this->assertNull($first->fresh()->revoked_at);
    }

    public function test_code_does_not_open_before_the_date(): void
    {
        $a = $this->student('Ana');
        $this->schedule([$a], today()->addDay()->toDateString())->assertSessionHasNoErrors();
        $plain = EvaluatorAccessCode::first()->plainCode();

        $this->post(route('evaluator.login.store'), ['code' => $plain])->assertSessionHasErrors('code');
    }
}
