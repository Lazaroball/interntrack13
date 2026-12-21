<?php

namespace Tests\Feature;

use App\Models\GradingWeight;
use App\Models\StagePeriod;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Grading System: coordinator sets percentages per batch (school year); only new batches change.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class GradingSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $coord;
    private string $current;
    private string $next;
    private string $after;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        GradingWeight::flushCache();

        $this->coord = $this->user('program_head');
        DB::table('program_heads')->insert(['user_id' => $this->coord->id, 'first_name' => 'Pat', 'last_name' => 'Head', 'created_at' => now(), 'updated_at' => now()]);

        $this->current = StagePeriod::currentSchoolYear();
        $y = (int) substr($this->current, 0, 4);
        $this->next  = ($y + 1) . '-' . ($y + 2);
        $this->after = ($y + 2) . '-' . ($y + 3);
    }

    private function user(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => ucfirst($role) . ' User', 'email' => $role . uniqid() . '@test.local',
            'password' => bcrypt('x'), 'role' => $role, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function student(string $stage, string $schoolYear): Student
    {
        $u = $this->user('student');
        $n = uniqid();
        $id = DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n",
            'first_name' => 'Ana', 'last_name' => 'Batch', 'program' => 'BSEd', 'block' => 'A',
            'program_type' => $stage, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $school = DB::table('partner_schools')->insertGetId(['school_name' => 'S' . $n, 'address' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('deployments')->insert([
            'student_id' => $id, 'partner_school_id' => $school, 'program' => $stage, 'status' => 'deployed',
            'school_year' => $schoolYear, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Student::find($id);
    }

    private function save(string $year, array $values)
    {
        return $this->actingAs($this->coord)->put(route('program-head.grading-system.update', $year), $values);
    }

    public function test_defaults_and_only_new_batches_can_change(): void
    {
        $inProgress = $this->student('Field Study', $this->current);

        // No rows: defaults from config (FS2 50/50, Internship 40/60).
        $this->assertSame(['activities' => 0.5, 'school' => 0.5], GradingWeight::forStudent($inProgress, 'field_study_2'));
        $this->assertSame(['activities' => 1.0], GradingWeight::forStudent($inProgress, 'field_study_1'));

        $this->actingAs($this->coord)->get(route('program-head.grading-system.index'))
            ->assertOk()->assertSee('Batch ' . $this->current)->assertSee('Batch ' . $this->next)
            ->assertSee('Locked · students in progress')->assertSee('Change percentages');

        // The current batch has students: refused.
        $this->save($this->current, ['fs2_activities' => 30, 'fs2_school' => 70, 'internship_activities' => 50, 'internship_evaluation' => 50])
            ->assertSessionHas('error');
        $this->assertSame(0, GradingWeight::count());

        // Must add up to 100.
        $this->save($this->next, ['fs2_activities' => 30, 'fs2_school' => 60, 'internship_activities' => 50, 'internship_evaluation' => 50])
            ->assertSessionHasErrors('fs2_activities');

        // A new batch can be set.
        $this->save($this->next, ['fs2_activities' => 30, 'fs2_school' => 70, 'internship_activities' => 50, 'internship_evaluation' => 50])
            ->assertRedirect(route('program-head.grading-system.index'))->assertSessionHasNoErrors();

        // Students in progress keep the old percentages; the new batch and later ones use the new ones.
        GradingWeight::flushCache();
        $this->assertSame(['activities' => 0.5, 'school' => 0.5], GradingWeight::forStudent($inProgress, 'field_study_2'));

        $newBatch = $this->student('Field Study', $this->next);
        $this->assertSame(['activities' => 0.3, 'school' => 0.7], GradingWeight::forStudent($newBatch, 'field_study_2'));

        $later = $this->student('Internship', $this->after);
        $this->assertSame(['activities' => 0.5, 'evaluators' => 0.5], GradingWeight::forStudent($later, 'internship'));

        // Once the new batch has students, it is locked too.
        $this->save($this->next, ['fs2_activities' => 40, 'fs2_school' => 60, 'internship_activities' => 40, 'internship_evaluation' => 60])
            ->assertSessionHas('error');
        $this->assertEquals(30, GradingWeight::first()->fs2_activities);
    }

    public function test_pages_showing_the_percentages_open(): void
    {
        $s = $this->student('Field Study', $this->current);

        $c = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($c)->get(route('coordinator.grades.field-study'))
            ->assertOk()->assertSee('Field Study 2 is 50% activities');
        $this->actingAs($this->coord)->get(route('program-head.grading-system.index'))->assertOk();
    }

    public function test_only_the_program_head_can_open_it(): void
    {
        $sup = $this->user('supervisor');
        $this->actingAs($sup)->get(route('program-head.grading-system.index'))->assertForbidden();
        $this->actingAs($sup)->put(route('program-head.grading-system.update', $this->next), [])->assertForbidden();
    }

    public function test_internship_evaluation_uses_its_batch_percentages(): void
    {
        $this->save($this->next, ['fs2_activities' => 50, 'fs2_school' => 50, 'internship_activities' => 20, 'internship_evaluation' => 80])
            ->assertSessionHasNoErrors();
        GradingWeight::flushCache();

        $s   = $this->student('Internship', $this->next);
        $dep = DB::table('deployments')->where('student_id', $s->id)->first();
        $sup = DB::table('supervisors')->insertGetId(['user_id' => $this->user('supervisor')->id, 'first_name' => 'S', 'last_name' => 'V', 'created_at' => now(), 'updated_at' => now()]);
        $obs = DB::table('observation_schedules')->insertGetId([
            'student_id' => $s->id, 'supervisor_id' => $sup, 'observation_date' => today(), 'venue' => 'x',
            'program' => 'Internship', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $evId = DB::table('evaluations')->insertGetId([
            'observation_schedule_id' => $obs, 'student_id' => $s->id, 'supervisor_id' => $sup,
            'deployment_id' => $dep->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $b = \App\Models\Evaluation::find($evId)->computeBreakdown();
        $this->assertSame(['activities' => 0.2, 'evaluators' => 0.8], $b['weights']);
    }
}