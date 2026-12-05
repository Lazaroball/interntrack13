<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationFormVersion;
use App\Models\ObservationSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Observation page = visits only (Field Study / Internship), History, and the
 * Internship Final Observation & Evaluation flow on the Evaluation page.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class ObservationAndFinalEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $supUser;
    private int $supervisorId;
    private int $schoolId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->supUser = $this->user('supervisor');
        $this->supervisorId = DB::table('supervisors')->insertGetId([
            'user_id' => $this->supUser->id, 'first_name' => 'Sam', 'last_name' => 'Sup',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->schoolId = DB::table('partner_schools')->insertGetId([
            'school_name' => 'Test School', 'address' => 'Somewhere', 'created_at' => now(), 'updated_at' => now(),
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

    /** A student deployed to this supervisor for a stage (Field Study | Internship). */
    private function student(string $stage, string $name = 'Ina'): int
    {
        $u = $this->user('student');
        $n = uniqid();

        $id = DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n",
            'first_name' => $name, 'last_name' => 'Student', 'program' => 'BSEd', 'block' => 'A',
            'program_type' => $stage, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deployments')->insert([
            'student_id' => $id, 'partner_school_id' => $this->schoolId, 'supervisor_id' => $this->supervisorId,
            'program' => $stage, 'status' => 'deployed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function pick(array $ids, array $extra = []): array
    {
        return array_merge([
            'partner_school_id' => $this->schoolId, 'major' => '__all__', 'block' => '__all__',
            'student_ids' => $ids, 'observation_date' => today()->toDateString(),
            'university_evaluators' => 1, 'school_evaluators' => 3,
        ], $extra);
    }

    private function scores(): array
    {
        $form = EvaluationFormVersion::current()->load('areas.criteria');
        $out  = [];
        foreach ($form->loadedAreas() as $a) {
            foreach ($a->criteria as $c) {
                $out[$c->id] = (float) $a->max_score;
            }
        }

        return [$form->id, $out];
    }

    public function test_observation_page_is_visits_only_and_closed_visits_go_to_history(): void
    {
        $fs  = $this->student('Field Study', 'Fiona');
        $int = $this->student('Internship', 'Ivan');

        // Create page offers Field Study (Visit) and Internship (Visit), no final observation.
        $this->actingAs($this->supUser)->get(route('supervisor.observations.create'))
            ->assertOk()->assertSee('Internship (Visit)')->assertDontSee('Final observation');

        $this->actingAs($this->supUser)->post(route('supervisor.observations.store'), $this->pick([$fs], ['stage' => 'Field Study']))
            ->assertRedirect(route('supervisor.observations.index'))->assertSessionHasNoErrors();
        // Supervisor can schedule an Internship visit without a coordinator request; time optional.
        $this->actingAs($this->supUser)->post(route('supervisor.observations.store'), $this->pick([$int], ['stage' => 'Internship']))
            ->assertSessionHasNoErrors();

        $intVisit = ObservationSchedule::where('student_id', $int)->first();
        $this->assertTrue((bool) $intVisit->is_surprise, 'internship visit, never the graded final');
        $this->assertFalse($intVisit->is_internship);

        // A final observation must NOT show on the Observation page.
        $int2 = $this->student('Internship', 'Iris');
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'), $this->pick([$int2], ['observation_time' => '09:00']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->supUser)->get(route('supervisor.observations.index'))
            ->assertOk()->assertSee('Fiona')->assertSee('Ivan')->assertDontSee('Iris')
            ->assertSee('Field Study (Visit)')->assertSee('Internship (Visit)')
            ->assertDontSee('not graded');
        $this->actingAs($this->supUser)->get(route('supervisor.observations.index', ['program' => 'Internship']))
            ->assertSee('Ivan')->assertDontSee('Fiona');

        // Complete one, cancel the other: both leave the main list and appear in History.
        $fsVisit = ObservationSchedule::where('student_id', $fs)->first();
        $this->actingAs($this->supUser)->patch(route('supervisor.observations.complete', $fsVisit), ['note' => 'Good class'])
            ->assertRedirect(route('supervisor.observations.index'));
        $this->actingAs($this->supUser)->patch(route('supervisor.observations.cancel', $intVisit))
            ->assertRedirect(route('supervisor.observations.index'));

        $this->actingAs($this->supUser)->get(route('supervisor.observations.index'))
            ->assertDontSee('Fiona')->assertDontSee('Ivan');

        $this->actingAs($this->supUser)->get(route('supervisor.observations.history'))
            ->assertOk()->assertSee('Fiona')->assertSee('Ivan')->assertSee('Good class')
            ->assertSee('Cancelled')->assertSee('Newest first')->assertSee('Oldest first')
            ->assertSee('data-stage="Internship"', false)->assertSee('data-stage="Field Study"', false)
            ->assertDontSee('Visits are not graded')->assertDontSee('Iris');

        // The final observation cannot be opened from the Observation pages.
        $final = ObservationSchedule::where('student_id', $int2)->first();
        $this->actingAs($this->supUser)->get(route('supervisor.observations.show', $final))
            ->assertRedirect(route('supervisor.evaluations.index'));
        $this->actingAs($this->supUser)->patch(route('supervisor.observations.complete', $final))
            ->assertRedirect(route('supervisor.evaluations.index'));
        $this->assertSame('scheduled', $final->fresh()->status);
    }

    public function test_coordinator_visit_request_still_works(): void
    {
        $int = $this->student('Internship');
        $reqId = DB::table('surprise_visit_requests')->insertGetId([
            'partner_school_id' => $this->schoolId, 'supervisor_id' => $this->supervisorId,
            'note' => 'Please visit', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->supUser)->get(route('supervisor.observations.create', ['surprise' => $reqId]))
            ->assertOk()->assertSee('Visit requested by the coordinator')->assertDontSee('not graded');

        $this->actingAs($this->supUser)->post(route('supervisor.observations.store'),
            $this->pick([$int], ['stage' => 'Internship', 'surprise_visit_request_id' => $reqId]))
            ->assertSessionHasNoErrors();

        $o = ObservationSchedule::where('student_id', $int)->first();
        $this->assertSame($reqId, (int) $o->surprise_visit_request_id);
        $this->assertTrue((bool) $o->is_surprise);
    }

    public function test_final_observation_and_evaluation_flow(): void
    {
        $s = $this->student('Internship', 'Ivy');

        // 1. Not scheduled.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))
            ->assertOk()->assertSee('Ivy')->assertSee('Not scheduled')->assertSee('Schedule Final Observation & Evaluation', false);

        // 2. Schedule for tomorrow (time required). A second schedule is skipped.
        $this->actingAs($this->supUser)->get(route('supervisor.final-observations.create'))->assertOk()->assertSee('Internship (Final Observation & Evaluation)', false);
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'), $this->pick([$s], ['observation_date' => today()->addDay()->toDateString()]))
            ->assertSessionHasErrors('observation_time');
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'),
            $this->pick([$s], ['observation_date' => today()->addDay()->toDateString(), 'observation_time' => '09:30']))
            ->assertRedirect(route('supervisor.evaluations.index'))->assertSessionHasNoErrors();
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'),
            $this->pick([$s], ['observation_date' => today()->addDay()->toDateString(), 'observation_time' => '10:00']))
            ->assertSessionHasErrors('student_ids');
        $this->assertSame(1, ObservationSchedule::internship()->count());

        $final = ObservationSchedule::internship()->first();

        // 3. Scheduled: no Evaluate button yet, and the evaluation page is closed.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))
            ->assertSee('Scheduled')->assertSee('Reschedule')->assertDontSee('>Evaluate<', false);
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.create', [$final, $s]))->assertStatus(422);

        // Reschedule (still tomorrow, new time).
        $this->actingAs($this->supUser)->get(route('supervisor.final-observations.edit', $final))->assertOk()->assertSee('Reschedule Final Observation');
        $this->actingAs($this->supUser)->put(route('supervisor.final-observations.update', $final), [
            'observation_date' => today()->addDay()->toDateString(), 'observation_time' => '13:00',
        ])->assertRedirect(route('supervisor.evaluations.index'))->assertSessionHasNoErrors();
        $this->assertSame('13:00', substr((string) $final->fresh()->observation_time, 0, 5));

        // 4. On the date: Evaluate is available directly. No "complete" step.
        $this->travel(1)->days();
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))->assertSee('>Evaluate<', false);
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.create', [$final, $s]))->assertOk();

        [$formId, $scores] = $this->scores();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $final->id, 'student_id' => $s, 'evaluation_form_version_id' => $formId,
            'evaluation_date' => today()->toDateString(), 'scores' => $scores,
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Saving the evaluation completed the final observation.
        $this->assertSame('completed', $final->fresh()->status);
        $this->assertNotNull($final->fresh()->completed_at);

        // 5. Saved: still on the main list; reschedule/cancel no longer allowed.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))
            ->assertSee('Ivy')->assertSee('Saved')->assertDontSee('Reschedule');
        $this->actingAs($this->supUser)->patch(route('supervisor.final-observations.cancel', $final))
            ->assertRedirect(route('supervisor.evaluations.index'))->assertSessionHas('error');
        $this->assertSame('completed', $final->fresh()->status);

        // 6. Confirmed: moves to Evaluation History.
        $evaluation = Evaluation::first();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.confirm', $evaluation), ['acknowledge_no_others' => 1])
            ->assertRedirect(route('supervisor.evaluations.show', $evaluation));

        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))->assertDontSee('Ivy');
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.history'))
            ->assertOk()->assertSee('Ivy')->assertSee('Confirmed');

        // Dashboard renders with the new counters.
        $this->actingAs($this->supUser)->get(route('supervisor.dashboard'))->assertOk();
    }

    public function test_cancel_puts_the_student_back_to_not_scheduled(): void
    {
        $s = $this->student('Internship', 'Cara');
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'), $this->pick([$s], ['observation_time' => '08:00']));
        $final = ObservationSchedule::internship()->first();

        // Due today: Evaluate shows.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))->assertSee('>Evaluate<', false);

        $this->actingAs($this->supUser)->patch(route('supervisor.final-observations.cancel', $final))
            ->assertSessionHas('success');
        $this->assertSame('cancelled', $final->fresh()->status);

        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.index'))->assertSee('Not scheduled');

        // Can be scheduled again.
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'), $this->pick([$s], ['observation_time' => '08:00']))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ObservationSchedule::internship()->notCancelled()->count());
    }
}
