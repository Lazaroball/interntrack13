<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slots: a deployed student takes one, a school can never go over, and lowering the slots below
 * the number of deployed students sends the coordinator to move the extra students.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class DeploymentSlotsTest extends TestCase
{
    use RefreshDatabase;

    private User $coord;
    private int $supervisorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->coord = $this->user('coordinator');
        DB::table('coordinators')->insert(['user_id' => $this->coord->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);

        $this->supervisorId = DB::table('supervisors')->insertGetId([
            'user_id' => $this->user('supervisor')->id, 'first_name' => 'Sam', 'last_name' => 'Sup', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function school(string $name, int $slots): PartnerSchool
    {
        $id = DB::table('partner_schools')->insertGetId([
            'school_name' => $name, 'address' => 'Somewhere', 'available_slots' => $slots, 'school_type' => 'Private School',
            'moa_status' => 'active', 'moa_started_at' => now()->subYear(), 'moa_expires_at' => now()->addYear(),
            'moa_file' => 'moa_files/x.pdf', 'moa_division' => 'Div', 'principal_name' => 'P', 'latitude' => 16.0, 'longitude' => 120.0,
            'radius_meters' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return PartnerSchool::find($id);
    }

    private function deployment(PartnerSchool $school, string $status, ?string $date = null): int
    {
        $u = $this->user('student');
        $n = uniqid();

        $sid = DB::table('students')->insertGetId([
            'user_id' => $u->id, 'student_number' => "S$n", 'reference_number' => "R$n", 'first_name' => 'Ana', 'last_name' => "L$n",
            'program' => 'BPED', 'block' => '1', 'program_type' => 'Field Study', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('deployments')->insertGetId([
            'student_id' => $sid, 'partner_school_id' => $school->id, 'program' => 'Field Study', 'status' => $status,
            'supervisor_id' => $status === 'deployed' ? $this->supervisorId : null,
            'deployment_date' => $status === 'deployed' ? ($date ?? now()) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function statusOf(int $id): string
    {
        return DB::table('deployments')->where('id', $id)->value('status');
    }

    /* ------------------------------------------------------------ approving */

    public function test_approving_stops_at_the_free_slots_and_says_who_stays_waiting(): void
    {
        $school = $this->school('Full Soon', 2);
        $this->deployment($school, 'deployed');
        $a = $this->deployment($school, 'pending');
        $b = $this->deployment($school, 'pending');

        $this->actingAs($this->coord)->post(route('coordinator.deployments.approve-selected'), [
            'deployment_ids' => [$a, $b], 'supervisor_id' => $this->supervisorId,
        ])->assertSessionHas('success')->assertSessionHas('error');

        $this->assertSame(2, $school->fresh()->deployedCount(), 'the school never goes over its 2 slots');
        $this->assertSame(['deployed', 'pending'], [$this->statusOf($a), $this->statusOf($b)]);
    }

    public function test_changing_the_supervisor_of_a_deployed_student_needs_no_slot(): void
    {
        $school = $this->school('Exactly Full', 1);
        $d      = $this->deployment($school, 'deployed');
        $other  = DB::table('supervisors')->insertGetId([
            'user_id' => $this->user('supervisor')->id, 'first_name' => 'Ned', 'last_name' => 'Sup2', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->coord)->patch(route('coordinator.deployments.update-supervisor', $d), ['supervisor_id' => $other])
            ->assertSessionHas('success');

        $this->assertSame($other, (int) DB::table('deployments')->where('id', $d)->value('supervisor_id'));
    }

    /* ------------------------------------------------------------ editing a deployment */

    public function test_a_deployment_cannot_be_moved_into_a_full_school(): void
    {
        $full  = $this->school('Full', 1);
        $other = $this->school('Other', 5);
        $this->deployment($full, 'deployed');
        $d = $this->deployment($other, 'deployed');

        $this->actingAs($this->coord)->put(route('coordinator.deployments.update', $d), [
            'partner_school_id' => $full->id, 'supervisor_id' => $this->supervisorId, 'program' => 'Field Study',
        ])->assertSessionHasErrors('partner_school_id');

        $this->assertSame($other->id, (int) DB::table('deployments')->where('id', $d)->value('partner_school_id'));
    }

    public function test_saving_a_deployed_student_in_the_same_full_school_is_allowed(): void
    {
        $full = $this->school('Full', 1);
        $d    = $this->deployment($full, 'deployed');

        $this->actingAs($this->coord)->put(route('coordinator.deployments.update', $d), [
            'partner_school_id' => $full->id, 'supervisor_id' => $this->supervisorId, 'program' => 'Field Study', 'remarks' => 'ok',
        ])->assertSessionHasNoErrors();
    }

    public function test_a_waiting_student_cannot_be_deployed_into_a_full_school_by_editing(): void
    {
        $full = $this->school('Full', 1);
        $this->deployment($full, 'deployed');
        $d = $this->deployment($full, 'pending');

        $this->actingAs($this->coord)->put(route('coordinator.deployments.update', $d), [
            'partner_school_id' => $full->id, 'supervisor_id' => $this->supervisorId, 'program' => 'Field Study',
        ])->assertSessionHasErrors('partner_school_id');

        $this->assertSame('pending', $this->statusOf($d));
    }

    /* ------------------------------------------------------------ lowering the slots */

    private function schoolForm(PartnerSchool $school, int $slots): array
    {
        return [
            'school_name' => $school->school_name, 'school_type' => 'Private School', 'address' => 'Somewhere',
            'latitude' => 16.0, 'longitude' => 120.0, 'radius_meters' => 100, 'principal_name' => 'Prin',
            'available_slots' => $slots, 'moa_started_at' => now()->subYear()->toDateString(),
            'moa_expires_at' => now()->addYear()->toDateString(), 'moa_division' => 'Div',
        ];
    }

    public function test_lowering_slots_below_the_deployed_students_keeps_the_old_number_and_opens_the_transfer_page(): void
    {
        $school = $this->school('Shrinking', 5);
        foreach ([1, 2, 3] as $i) {
            $this->deployment($school, 'deployed', now()->subDays(10 - $i));
        }

        $this->actingAs($this->coord)->put(route('coordinator.partner-schools.update', $school), $this->schoolForm($school, 2))
            ->assertRedirect(route('coordinator.partner-schools.transfer', ['partnerSchool' => $school, 'reduce_to' => 2]))
            ->assertSessionHas('error');

        $this->assertSame(5, (int) $school->fresh()->available_slots, 'not lowered while students would not fit');
    }

    public function test_lowering_slots_that_still_fit_is_saved(): void
    {
        $school = $this->school('Roomy', 5);
        $this->deployment($school, 'deployed');

        $this->actingAs($this->coord)->put(route('coordinator.partner-schools.update', $school), $this->schoolForm($school, 2))
            ->assertRedirect(route('coordinator.partner-schools.index'));

        $this->assertSame(2, (int) $school->fresh()->available_slots);
    }

    public function test_the_most_recently_deployed_students_are_the_affected_ones(): void
    {
        $school = $this->school('Shrinking', 5);
        $old    = $this->deployment($school, 'deployed', now()->subDays(30));
        $mid    = $this->deployment($school, 'deployed', now()->subDays(10));
        $new    = $this->deployment($school, 'deployed', now()->subDays(1));
        $this->deployment($school, 'pending');

        $this->assertEqualsCanonicalizing([$new, $mid], $school->affectedDeployments(1)->pluck('id')->all());
        $this->assertSame([$new], $school->affectedDeployments(2)->pluck('id')->all());
        $this->assertCount(0, $school->affectedDeployments(3));

        $this->actingAs($this->coord)->get(route('coordinator.partner-schools.transfer', ['partnerSchool' => $school, 'reduce_to' => 2]))
            ->assertOk()->assertSee('going down to 2 slots')->assertSee('name="reduce_to" value="2"', false);
    }

    public function test_transferring_the_extra_students_then_lowers_the_slots(): void
    {
        $school = $this->school('Shrinking', 5);
        $target = $this->school('Target', 5);
        $this->deployment($school, 'deployed', now()->subDays(10));
        $b = $this->deployment($school, 'deployed', now()->subDays(1));

        // First transfer is not enough: 2 deployed, going to 0 slots.
        $this->actingAs($this->coord)->post(route('coordinator.partner-schools.transfer.store', $school), [
            'target_school_id' => $target->id, 'deployment_ids' => [$b], 'reduce_to' => 0,
        ])->assertSessionHas('success');

        $this->assertSame(5, (int) $school->fresh()->available_slots, 'still one student, so not lowered yet');

        // Going to 1 slot: one student left fits.
        $this->actingAs($this->coord)->post(route('coordinator.partner-schools.transfer.store', $school), [
            'target_school_id' => $target->id, 'deployment_ids' => [DB::table('deployments')->where('partner_school_id', $school->id)->value('id')], 'reduce_to' => 0,
        ])->assertSessionHas('success');

        $this->assertSame(0, (int) $school->fresh()->available_slots);
        $this->assertSame(2, $target->fresh()->deployedCount());
    }

    public function test_a_transfer_cannot_overfill_the_target(): void
    {
        $school = $this->school('From', 5);
        $target = $this->school('Small', 1);
        $this->deployment($target, 'deployed');
        $a = $this->deployment($school, 'deployed');

        $this->actingAs($this->coord)->post(route('coordinator.partner-schools.transfer.store', $school), [
            'target_school_id' => $target->id, 'deployment_ids' => [$a],
        ])->assertSessionHas('error');

        $this->assertSame(1, $target->fresh()->deployedCount());
    }
}
