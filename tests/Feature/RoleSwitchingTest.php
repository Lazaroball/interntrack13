<?php

namespace Tests\Feature;

use App\Models\ProgramHead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Admin lets a staff account use several roles; the account switches between only those roles.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class RoleSwitchingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = $this->user('admin', 'Ada', 'Admin');
    }

    private function user(string $role, string $first = 'Sam', string $last = 'Staff'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => "$first $last", 'first_name' => $first, 'last_name' => $last,
            'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'), 'role' => $role, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    /** A supervisor account (with its profile) */
    private function supervisor(): User
    {
        $u = $this->user('supervisor');
        DB::table('supervisors')->insert(['user_id' => $u->id, 'first_name' => 'Sam', 'last_name' => 'Staff', 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function grant(User $u, array $roles, array $extra = [])
    {
        return $this->actingAs($this->admin)->put(route('admin.role-access.update', $u), ['roles' => $roles] + $extra);
    }

    public function test_admin_gives_a_supervisor_the_coordinator_role_too(): void
    {
        $u = $this->supervisor();

        $this->grant($u, ['supervisor', 'coordinator'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $u = $u->fresh();
        $this->assertSame(['coordinator', 'supervisor'], collect($u->authorizedRoles())->sort()->values()->all());
        $this->assertTrue($u->coordinator()->exists(), 'the coordinator profile is made from the account names');
        $this->assertSame('supervisor', $u->role, 'the role in use does not change by itself');
    }

    public function test_the_account_switches_and_the_dashboard_and_access_follow(): void
    {
        $u = $this->supervisor();
        $this->grant($u, ['supervisor', 'coordinator']);

        $this->actingAs($u->fresh())->get(route('coordinator.dashboard'))->assertForbidden();

        $this->actingAs($u->fresh())->post(route('role.switch'), ['role' => 'coordinator'])->assertRedirect(route('dashboard'));
        $this->assertSame('coordinator', $u->fresh()->role);

        $this->actingAs($u->fresh())->get(route('dashboard'))->assertRedirect(route('coordinator.dashboard'));
        $this->actingAs($u->fresh())->get(route('coordinator.dashboard'))->assertOk();
        $this->actingAs($u->fresh())->get(route('supervisor.dashboard'))->assertForbidden();

        $this->actingAs($u->fresh())->post(route('role.switch'), ['role' => 'supervisor'])->assertRedirect(route('dashboard'));
        $this->assertSame('supervisor', $u->fresh()->role);
    }

    public function test_an_account_cannot_switch_to_a_role_it_was_not_given(): void
    {
        $u = $this->supervisor();
        $this->grant($u, ['supervisor', 'coordinator']);

        $this->actingAs($u->fresh())->post(route('role.switch'), ['role' => 'admin'])->assertForbidden();
        $this->actingAs($u->fresh())->post(route('role.switch'), ['role' => 'program_head'])->assertForbidden();
        $this->assertSame('supervisor', $u->fresh()->role);

        // An account with no extra roles cannot switch at all.
        $single = $this->supervisor();
        $this->actingAs($single)->post(route('role.switch'), ['role' => 'coordinator'])->assertForbidden();
    }

    public function test_students_and_cooperating_teachers_cannot_be_combined(): void
    {
        $student = $this->user('student');
        DB::table('user_roles')->insert(['user_id' => $student->id, 'role' => 'admin', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(['student'], $student->fresh()->authorizedRoles());
        $this->actingAs($student)->post(route('role.switch'), ['role' => 'admin'])->assertForbidden();

        $this->actingAs($this->admin)->put(route('admin.role-access.update', $student), ['roles' => ['coordinator']])->assertNotFound();
    }

    public function test_the_switcher_shows_only_for_accounts_with_more_than_one_role(): void
    {
        $u = $this->supervisor();

        $this->actingAs($u)->get(route('supervisor.dashboard'))->assertOk()->assertDontSee('Switch role');

        $this->grant($u, ['supervisor', 'coordinator']);

        $this->actingAs($u->fresh())->get(route('supervisor.dashboard'))->assertOk()->assertSee('Switch role')->assertSee('Coordinator');
    }

    public function test_program_head_needs_a_title_and_free_programs(): void
    {
        $u = $this->supervisor();
        $p = ProgramHead::allPrograms()[0];

        $this->grant($u, ['supervisor', 'program_head'])->assertSessionHasErrors('ph_programs');
        $this->grant($u, ['supervisor', 'program_head'], ['ph_programs' => [$p]])->assertSessionHasErrors('ph_title');
        $this->assertSame(['supervisor'], $u->fresh()->authorizedRoles(), 'nothing saved when the setup is incomplete');

        $this->grant($u, ['supervisor', 'program_head'], ['ph_programs' => [$p], 'ph_title' => 'Human Kinetics'])->assertSessionHasNoErrors();
        $this->assertTrue($u->fresh()->canSwitchTo('program_head'));
        $this->assertTrue($u->fresh()->programHead->programs()->where('program', $p)->exists());

        // The program now belongs to this Program Head.
        $other = $this->supervisor();
        $this->grant($other, ['supervisor', 'program_head'], ['ph_programs' => [$p], 'ph_title' => 'X'])->assertSessionHasErrors('ph_programs');
    }

    public function test_taking_the_role_in_use_away_moves_the_account_to_another(): void
    {
        $u = $this->supervisor();
        $this->grant($u, ['supervisor', 'coordinator']);
        $this->actingAs($u->fresh())->post(route('role.switch'), ['role' => 'coordinator']);

        $this->grant($u->fresh(), ['supervisor'])->assertSessionHasNoErrors();

        $u = $u->fresh();
        $this->assertSame('supervisor', $u->role);
        $this->assertSame(['supervisor'], $u->authorizedRoles());
        $this->assertTrue($u->coordinator()->exists(), 'the old profile and its data are kept');
        $this->actingAs($u)->post(route('role.switch'), ['role' => 'coordinator'])->assertForbidden();
    }

    public function test_an_admin_cannot_remove_their_own_admin_role_and_the_page_is_admin_only(): void
    {
        $this->grant($this->admin, ['admin', 'coordinator'])->assertSessionHasNoErrors();
        $this->grant($this->admin->fresh(), ['coordinator'])->assertSessionHasErrors('roles');

        $this->actingAs($this->supervisor())->get(route('admin.role-access.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.role-access.index'))->assertOk()->assertSee('Role Access');
    }

    public function test_an_account_with_only_a_single_name_column_can_be_given_a_role(): void
    {
        // Like the first Admin account: first_name and last_name are empty, only "name" is filled.
        $id = DB::table('users')->insertGetId([
            'name' => 'System Admin', 'email' => 'old' . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $old = User::find($id);

        $this->grant($old, ['admin', 'supervisor'])->assertSessionHasNoErrors();

        $profile = $old->fresh()->supervisor;
        $this->assertSame('System', $profile->first_name);
        $this->assertSame('Admin', $profile->last_name);

        // A one-word name still works.
        $id2 = DB::table('users')->insertGetId([
            'name' => 'Admin', 'email' => 'one' . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->grant(User::find($id2), ['admin', 'coordinator'])->assertSessionHasNoErrors();
        $this->assertTrue(User::find($id2)->coordinator()->exists());
    }
}
