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
 * Passing needs the full required hours: Field Study (level 2) and Internship.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class PassingRequiresHoursTest extends TestCase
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

    public function test_hours_blocker_for_both_stages(): void
    {
        config(['ojt.required_hours.field_study' => 480, 'ojt.required_hours.internship' => 480]);
        $s = \App\Models\Student::find($this->student('Internship'));

        $s->forceFill(['internship_hours' => 479.9833, 'field_study_hours' => 100])->save();
        $this->assertStringContainsString('479h 59m of 480', $s->hoursPassBlocker('Internship'));
        $this->assertStringContainsString('Field Study hours are not complete', $s->hoursPassBlocker('Field Study'));

        $s->forceFill(['internship_hours' => 480, 'field_study_hours' => 480.5])->save();
        $this->assertNull($s->hoursPassBlocker('Internship'));
        $this->assertNull($s->hoursPassBlocker('Field Study'));
    }

    public function test_internship_pass_needs_the_hours(): void
    {
        config(['ojt.required_hours.internship' => 480]);
        $s = $this->student('Internship', 'Ivy');
        $this->actingAs($this->supUser)->post(route('supervisor.final-observations.store'),
            $this->pick([$s], ['observation_date' => today()->addDay()->toDateString(), 'observation_time' => '09:30']))->assertSessionHasNoErrors();
        $final = ObservationSchedule::internship()->first();
        $this->travel(1)->days();
        [$formId, $scores] = $this->scores();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.store'), [
            'observation_schedule_id' => $final->id, 'student_id' => $s, 'evaluation_form_version_id' => $formId,
            'evaluation_date' => today()->toDateString(), 'scores' => $scores,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->supUser)->post(route('supervisor.evaluations.confirm', Evaluation::first()), ['acknowledge_no_others' => 1]);

        $cu = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $cu->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($cu)->post(route('coordinator.internship-evaluations.confirm', $s));

        DB::table('students')->where('id', $s)->update(['internship_status' => 'accepted', 'internship_hours' => 120]);
        $aid = DB::table('activities')->insertGetId(['stage' => 'Internship', 'name' => 'Act', 'max_points' => 10, 'passing_points' => 5, 'is_required' => 0, 'is_active' => 1, 'submission_mode' => 'none', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('activity_scores')->insert(['activity_id' => $aid, 'student_id' => $s, 'week_number' => 1, 'day_of_week' => 'any', 'earned_points' => 9, 'checked_at' => now(), 'checked_by' => DB::table('coordinators')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

        // Short of the hours: the coordinator cannot pass, no request is sent.
        $this->actingAs($cu)->patch(route('coordinator.students.pass-internship', $s))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'required Internship hours'));
        $this->assertNull(\App\Models\Student::find($s)->internship_coordinator_passed_at);

        // Hours complete: request goes to the supervisor, who gives the final pass.
        DB::table('students')->where('id', $s)->update(['internship_hours' => 480]);
        $this->actingAs($cu)->patch(route('coordinator.students.pass-internship', $s))->assertSessionHas('success');
        $this->assertNotNull(\App\Models\Student::find($s)->internship_coordinator_passed_at);
        $this->actingAs($this->supUser)->patch(route('supervisor.internship-passing-requests.pass', $s))->assertSessionHas('success');
        $this->assertNotNull(\App\Models\Student::find($s)->internship_completed_at);
    }
}
