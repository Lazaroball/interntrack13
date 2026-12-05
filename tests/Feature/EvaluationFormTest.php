<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationFormVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Supervisor-editable Internship evaluation form.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class EvaluationFormTest extends TestCase
{
    use RefreshDatabase;

    private User $supUser;
    private int $supervisorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->supUser    = $this->user('supervisor');
        $this->supervisorId = DB::table('supervisors')->insertGetId([
            'user_id' => $this->supUser->id, 'first_name' => 'Sam', 'last_name' => 'Sup',
            'created_at' => now(), 'updated_at' => now(),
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

    /** A student with an open Internship deployment and a completed observation. Returns [studentId, observationId]. */
    private function internshipStudent(): array
    {
        $u = $this->user('student');
        $n = uniqid();

        $studentId = DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n",
            'first_name' => 'Ina', 'last_name' => 'Intern', 'program' => 'BSEd', 'program_type' => 'Internship',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $schoolId = DB::table('partner_schools')->insertGetId([
            'school_name' => 'Test School', 'address' => 'Somewhere', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deployments')->insert([
            'student_id' => $studentId, 'partner_school_id' => $schoolId, 'supervisor_id' => $this->supervisorId,
            'program' => 'Internship', 'status' => 'deployed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $obsId = DB::table('observation_schedules')->insertGetId([
            'student_id' => $studentId, 'supervisor_id' => $this->supervisorId, 'observation_date' => now()->toDateString(),
            'venue' => 'Room 1', 'program' => 'Internship', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$studentId, $obsId];
    }

    private function editorPayload(EvaluationFormVersion $v, callable $change): string
    {
        $data = $v->toEditorArray();
        $data = $change($data);

        return json_encode($data);
    }

    private function scoreAll(EvaluationFormVersion $form, callable $score): array
    {
        $scores = [];
        foreach ($form->loadedAreas() as $a) {
            foreach ($a->criteria as $c) {
                $scores[$c->id] = $score((float) $a->max_score);
            }
        }

        return $scores;
    }

    public function test_migration_creates_version_one_with_27_questions(): void
    {
        $v = EvaluationFormVersion::current();

        $this->assertNotNull($v);
        $this->assertSame(27, $v->allCriteria()->count());
        $this->assertEquals(100, $v->totalPoints());
        $this->assertFalse($v->isScaled());
    }

    public function test_only_supervisors_can_open_or_change_the_form(): void
    {
        $coord = $this->user('coordinator');

        $this->actingAs($coord)->get(route('supervisor.evaluation-form.index'))->assertForbidden();
        $this->actingAs($coord)->post(route('supervisor.evaluation-form.draft.start'))->assertForbidden();
        $this->actingAs($coord)->patch(route('supervisor.evaluation-form.versions.rename', EvaluationFormVersion::current()), ['name' => 'x'])->assertForbidden();

        $this->actingAs($this->supUser)->get(route('supervisor.evaluation-form.index'))
            ->assertOk()->assertSee('Teaching Skills and Competencies of a Student Teacher');
    }

    public function test_full_flow_draft_publish_and_old_evaluations_keep_their_form(): void
    {
        $v1 = EvaluationFormVersion::current()->load('areas.criteria');
        [$studentId, $obsId] = $this->internshipStudent();

        // 1. An evaluation started on v1 (in progress, not confirmed).
        $this->actingAs($this->supUser)
            ->get(route('supervisor.evaluations.create', [$obsId, $studentId]))
            ->assertOk()->assertSee('Area I: Communication Skills');

        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id'    => $obsId,
            'student_id'                 => $studentId,
            'evaluation_form_version_id' => $v1->id,
            'evaluation_date'            => now()->toDateString(),
            'scores'                     => $this->scoreAll($v1, fn ($max) => $max), // perfect
        ])->assertRedirect()->assertSessionHasNoErrors();

        $old = Evaluation::latest('id')->first();
        $this->assertEquals($v1->id, $old->evaluation_form_version_id);
        $this->assertEquals(100, (float) $old->supervisor_total_score);
        $this->assertTrue($old->isComplete());

        // 2. Start a draft, rename it, add a question (total 105), save.
        $this->actingAs($this->supUser)->post(route('supervisor.evaluation-form.draft.start'))
            ->assertRedirect(route('supervisor.evaluation-form.draft'));
        $draft = EvaluationFormVersion::draft();
        $this->assertNotNull($draft);
        $this->actingAs($this->supUser)->get(route('supervisor.evaluation-form.draft'))->assertOk()->assertSee('Edit Evaluation Form');

        $payload = $this->editorPayload($draft, function ($d) {
            $d['name'] = 'Revised Curriculum 2027';
            $d['areas'][0]['criteria'][] = ['text' => 'Uses technology appropriately.'];
            return $d;
        });

        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $payload, 'stamp' => (string) $draft->updated_at->timestamp, 'action' => 'save',
        ])->assertRedirect(route('supervisor.evaluation-form.draft'))->assertSessionHasNoErrors();

        $draft->refresh();
        $this->assertSame('Revised Curriculum 2027', $draft->name);
        $this->assertTrue($draft->isDraft());
        $this->assertEquals($v1->id, EvaluationFormVersion::current()->id, 'draft must not be used yet');

        // 3a. Publishing above 100 points (now 105) is refused.
        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $this->editorPayload($draft->fresh()->load('areas.criteria'), fn ($d) => $d),
            'stamp' => (string) $draft->updated_at->timestamp, 'action' => 'publish',
        ])->assertSessionHasErrors('areas');
        $this->assertTrue($draft->fresh()->isDraft());
        $this->assertEquals($v1->id, EvaluationFormVersion::current()->id);

        // 3b. Publishing with an empty question is refused.
        $bad = $this->editorPayload($draft->fresh(), function ($d) { $d['areas'][1]['criteria'][] = ['text' => '']; return $d; });
        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $bad, 'stamp' => (string) $draft->updated_at->timestamp, 'action' => 'publish',
        ])->assertSessionHasErrors();
        $this->assertTrue($draft->fresh()->isDraft());

        // 4. Lower Area III to 2 per question (-10) -> 95 points, then publish.
        //    v1 is already used by an evaluation, so a NEW version is created.
        $draft->refresh();
        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $this->editorPayload($draft->load('areas.criteria'), function ($d) { $d['areas'][2]['max_score'] = 2; return $d; }),
            'stamp' => (string) $draft->updated_at->timestamp, 'action' => 'publish',
        ])->assertRedirect(route('supervisor.evaluation-form.index'))->assertSessionHasNoErrors();

        $v2 = EvaluationFormVersion::current()->load('areas.criteria');
        $this->assertSame('Revised Curriculum 2027', $v2->name);
        $this->assertNotEquals($v1->id, $v2->id);
        $this->assertSame(28, $v2->allCriteria()->count());
        $this->assertEquals(95, $v2->totalPoints());
        $this->assertNull(EvaluationFormVersion::draft());
        $this->assertTrue($v2->isScaled());

        // 5. The in-progress evaluation still uses v1 (edit page + update).
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.edit', $old))
            ->assertOk()->assertSee('Teaching Skills and Competencies of a Student Teacher')->assertDontSee('Uses technology appropriately.');

        $this->actingAs($this->supUser)->put(route('supervisor.evaluations.update', $old), [
            'evaluation_date' => now()->toDateString(),
            'scores'          => $this->scoreAll($v1, fn ($max) => $max - 1),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $old->refresh();
        $this->assertEquals($v1->id, $old->evaluation_form_version_id);
        $this->assertEquals(73, (float) $old->supervisor_total_score); // 100 - 27

        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.show', $old))->assertOk()->assertSee('Area V: Lesson Planning');

        // 6. A new evaluation uses v2 and the total is scaled to 100.
        [$s2, $o2] = $this->internshipStudent();
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.create', [$o2, $s2]))
            ->assertOk()->assertSee('Uses technology appropriately.')->assertSee('scaled to 100');

        // Old form id in the page -> refused (form changed while filling in).
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $o2, 'student_id' => $s2, 'evaluation_form_version_id' => $v1->id,
            'evaluation_date' => now()->toDateString(), 'scores' => $this->scoreAll($v2, fn ($m) => $m),
        ])->assertSessionHasErrors('evaluation_form_version_id');

        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $o2, 'student_id' => $s2, 'evaluation_form_version_id' => $v2->id,
            'evaluation_date' => now()->toDateString(), 'scores' => $this->scoreAll($v2, fn ($m) => $m / 2),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $new = Evaluation::latest('id')->first();
        $this->assertEquals($v2->id, $new->evaluation_form_version_id);
        $this->assertEquals(50, (float) $new->supervisor_total_score); // 47.5 / 95 * 100

        // Review + confirm on the new form, then the coordinator sees the area scores.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluations.review', [$new, 'acknowledged' => 1]))
            ->assertOk()->assertSee('Revised Curriculum 2027')->assertSee('scaled to 100');
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.confirm', $new), ['acknowledge_no_others' => 1])
            ->assertRedirect(route('supervisor.evaluations.show', $new));
        $this->assertNotNull($new->fresh()->confirmed_at);
        $this->assertEquals(50, (float) $new->fresh()->supervisor_total_score);

        $coord = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $coord->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($coord)->get(route('coordinator.grades.internship.show', $s2))
            ->assertOk()->assertSee('Revised Curriculum 2027')->assertSee('Area I: Communication Skills');

        // A score above the max is rejected.
        [$s3, $o3] = $this->internshipStudent();
        $tooHigh = $this->scoreAll($v2, fn ($m) => $m);
        $tooHigh[array_key_first($tooHigh)] = 99;
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $o3, 'student_id' => $s3, 'evaluation_form_version_id' => $v2->id,
            'evaluation_date' => now()->toDateString(), 'scores' => $tooHigh,
        ])->assertSessionHasErrors();

        // 7. "Use this version": v1 becomes the form in use again, without a copy.
        $count = EvaluationFormVersion::count();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluation-form.versions.activate', $v1))
            ->assertRedirect(route('supervisor.evaluation-form.index'));
        $this->assertEquals($v1->id, EvaluationFormVersion::current()->id);
        $this->assertSame($count, EvaluationFormVersion::count());
        $this->assertEquals($v2->id, $new->fresh()->evaluation_form_version_id, 'evaluations keep their form');

        // 8. Version pages and rename.
        $this->actingAs($this->supUser)->get(route('supervisor.evaluation-form.versions.show', $v2))->assertOk()->assertSee('Older version')->assertSee('Use this version');
        $this->actingAs($this->supUser)->patch(route('supervisor.evaluation-form.versions.rename', $v1), ['name' => 'Old Curriculum'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Old Curriculum', $v1->fresh()->name);
        $this->assertSame(27, $v1->fresh()->allCriteria()->count(), 'published questions never change');
    }

    public function test_unused_current_form_is_updated_in_place_instead_of_a_new_version(): void
    {
        $v1 = EvaluationFormVersion::current();
        $this->assertSame(0, $v1->evaluations()->count());

        $this->actingAs($this->supUser)->post(route('supervisor.evaluation-form.draft.start'));
        $draft = EvaluationFormVersion::draft();
        $this->actingAs($this->supUser)->get(route('supervisor.evaluation-form.draft'))->assertOk()->assertSee('publishing will update it');

        // Rename + replace Area V's last question; still 100 points.
        $payload = $this->editorPayload($draft->load('areas.criteria'), function ($d) {
            $d['name'] = 'BSEd Curriculum 2027';
            $d['areas'][4]['criteria'][2] = ['text' => 'Lesson plan follows the new curriculum guide.'];
            return $d;
        });

        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $payload, 'stamp' => (string) $draft->updated_at->timestamp, 'action' => 'publish',
        ])->assertRedirect(route('supervisor.evaluation-form.index'))->assertSessionHasNoErrors();

        $this->assertSame(1, EvaluationFormVersion::count(), 'no new version, draft removed');
        $current = EvaluationFormVersion::current()->load('areas.criteria');
        $this->assertSame($v1->id, $current->id);
        $this->assertSame('BSEd Curriculum 2027', $current->name);
        $this->assertSame('Lesson plan follows the new curriculum guide.', $current->allCriteria()->last()->text);
        $this->assertEquals(100, $current->totalPoints());

        // A page opened before the update sends old question ids -> clear message, nothing saved.
        [$s, $o] = $this->internshipStudent();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $o, 'student_id' => $s, 'evaluation_form_version_id' => $current->id,
            'evaluation_date' => now()->toDateString(), 'scores' => [999999 => 5],
        ])->assertSessionHasErrors('evaluation_form_version_id');
        $this->assertSame(0, Evaluation::count());
    }

    public function test_stale_draft_save_is_rejected_and_discard_works(): void
    {
        $this->actingAs($this->supUser)->post(route('supervisor.evaluation-form.draft.start'));
        $draft = EvaluationFormVersion::draft();

        $this->actingAs($this->supUser)->put(route('supervisor.evaluation-form.draft.save'), [
            'payload' => $this->editorPayload($draft, fn ($d) => $d), 'stamp' => '12345', 'action' => 'save',
        ])->assertSessionHas('error');

        $this->actingAs($this->supUser)->delete(route('supervisor.evaluation-form.draft.discard'))
            ->assertRedirect(route('supervisor.evaluation-form.index'));
        $this->assertNull(EvaluationFormVersion::draft());
        $this->assertNotNull(EvaluationFormVersion::current());
    }
}
