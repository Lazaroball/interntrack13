<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\ProgramHead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminProgramsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_the_current_programs_are_seeded_from_the_old_config(): void
    {
        $this->assertTrue(Program::where('code', 'BPED')->where('group_label', 'Human Kinetics')->exists());
        $this->assertSame(8, Program::count());
        $this->assertContains('BSED ENGLISH', ProgramHead::allPrograms());
    }

    public function test_only_the_admin_opens_the_programs_page(): void
    {
        $this->actingAs($this->user('coordinator'))->get(route('admin.programs.index'))->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('admin.programs.index'))->assertOk()->assertSee('Add a program')->assertSee('BPED');
    }

    public function test_the_admin_adds_a_program_with_a_group_heading_and_it_shows_in_the_catalog(): void
    {
        $this->actingAs($this->user('admin'))->post(route('admin.programs.store'), [
            'name' => 'BSEd  MAPEH', 'group_label' => 'Arts and Sports',
        ])->assertSessionHasNoErrors();

        $p = Program::where('code', 'BSED MAPEH')->firstOrFail();
        $this->assertSame('Arts and Sports', $p->group_label);
        $this->assertContains('BSED MAPEH', ProgramHead::allPrograms());
        $this->assertContains('Arts and Sports', array_column(ProgramHead::catalog(), 'label'));
    }

    public function test_a_duplicate_or_bad_code_is_refused(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.programs.store'), ['name' => 'bped'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('admin.programs.store'), ['name' => 'BAD/NAME'])->assertSessionHasErrors('name');
        $this->assertSame(8, Program::count());
    }

    public function test_a_switched_off_program_leaves_the_list_but_stays_for_who_has_it(): void
    {
        $admin = $this->user('admin');
        $p = Program::where('code', 'BECED')->first();
        $this->actingAs($admin)->put(route('admin.programs.update', $p), ['name' => 'BECED', 'group_label' => 'BSED and BECED'])->assertSessionHasNoErrors();

        $this->assertFalse($p->fresh()->is_active);
        $this->assertNotContains('BECED', ProgramHead::allPrograms());
        $this->assertContains('BECED', ProgramHead::allPrograms(['BECED']), 'kept for the person who already has it');
    }

    public function test_a_program_in_use_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.programs.store'), ['name' => 'Temp'])->assertSessionHasNoErrors();

        DB::table('program_blocks')->insert(['program' => 'BPED', 'name' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->delete(route('admin.programs.destroy', Program::where('code', 'BPED')->first()))
            ->assertSessionHas('error');
        $this->assertTrue(Program::where('code', 'BPED')->exists());

        $this->actingAs($admin)->delete(route('admin.programs.destroy', Program::where('code', 'TEMP')->first()))
            ->assertSessionHas('success');
        $this->assertFalse(Program::where('code', 'TEMP')->exists());
    }

    public function test_the_add_form_has_no_code_box(): void
    {
        $this->actingAs($this->user('admin'))->get(route('admin.programs.index'))->assertOk()
            ->assertDontSee('name="code"', false)->assertSee('name="group_label"', false);
    }

    public function test_the_code_cannot_be_changed_by_an_update(): void
    {
        $p = Program::where('code', 'BPED')->first();
        $this->actingAs($this->user('admin'))->put(route('admin.programs.update', $p), [
            'code' => 'HACKED', 'name' => 'New name', 'group_label' => '', 'is_active' => 1,
        ]);

        $this->assertSame('BPED', $p->fresh()->code);
        $this->assertSame('New name', $p->fresh()->name);
        $this->assertNull($p->fresh()->group_label);
    }

    public function test_a_new_program_can_be_given_to_a_new_program_head_who_then_makes_the_blocks(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.programs.store'), ['name' => 'BSEd MAPEH', 'group_label' => 'Arts and Sports']);

        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee('BSEd MAPEH')->assertSee('Arts and Sports');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'first_name' => 'Mae', 'last_name' => 'Head', 'email' => 'mae@test.local', 'role' => 'program_head',
            'programs' => ['BSED MAPEH'], 'program_title' => 'Arts and Sports',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionDoesntHaveErrors();

        // The new Program Head then makes the blocks of the new program himself.
        $head = \App\Models\User::where('email', 'mae@test.local')->first();
        $this->actingAs($head)->put(route('program-head.blocks.count', 'BSED MAPEH'), ['count' => 2])->assertSessionHas('success');

        $this->assertSame(['1', '2'], DB::table('program_blocks')->where('program', 'BSED MAPEH')->orderBy('name')->pluck('name')->all());
        $this->assertTrue(DB::table('program_head_programs')->where('program', 'BSED MAPEH')->exists());
    }
}
