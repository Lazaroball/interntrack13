<?php

namespace Tests\Feature;

use App\Models\BlockCourseCode;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Program Head sets the number of blocks and the course codes (Blocks & Codes page).
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class ProgramBlocksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $id = DB::table('users')->insertGetId([
            'name' => 'Admin', 'email' => 'admin@test.local', 'password' => bcrypt('x'),
            'role' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = User::find($id);
    }

    private function p1(): string { return ProgramHead::allPrograms()[0]; }
    private function p2(): string { return ProgramHead::allPrograms()[1]; }

    private function account(string $role, array $programs, array $extra = [], string $first = 'Pat')
    {
        return $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'first_name' => $first, 'last_name' => 'Tester', 'email' => strtolower($first) . uniqid() . '@test.local',
            'role' => $role, 'programs' => $programs, 'program_title' => 'Human Kinetics',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ] + $extra);
    }

    private function blockNames(string $program): array
    {
        return ProgramBlock::where('program', $program)->orderBy('name')->pluck('name')->all();
    }

    private function studentIn(string $program, string $block): void
    {
        $u = DB::table('users')->insertGetId([
            'name' => 'S', 'email' => uniqid() . '@s.local', 'password' => 'x', 'role' => 'student',
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $n = uniqid();
        DB::table('students')->insert([
            'user_id' => $u, 'student_number' => "S$n", 'reference_number' => "R$n", 'first_name' => 'Ana',
            'last_name' => 'Student', 'program' => $program, 'block' => $block, 'program_type' => 'Field Study',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeHead(array $programs): User
    {
        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Head', 'email' => uniqid() . '@h.local', 'password' => bcrypt('x'),
            'role' => 'program_head', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $id = DB::table('program_heads')->insertGetId(['user_id' => $u->id, 'first_name' => 'Pat', 'last_name' => 'Head', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($programs as $p) {
            DB::table('program_head_programs')->insert(['program_head_id' => $id, 'program' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $u;
    }

    public function test_program_head_changes_the_number_of_blocks_of_his_program_only(): void
    {
        $head = $this->makeHead([$this->p1()]);
        $set  = fn (string $p, int $n) => $this->actingAs($head)->put(route('program-head.blocks.count', $p), ['count' => $n]);

        $set($this->p1(), 4)->assertSessionHas('success');
        $this->assertSame(['1', '2', '3', '4'], $this->blockNames($this->p1()));

        $set($this->p1(), 2)->assertSessionHas('success');

        $this->studentIn($this->p1(), '2');
        $set($this->p1(), 1)->assertSessionHas('error');
        $this->assertSame(['1', '2'], $this->blockNames($this->p1()), 'a block with students stays');

        $set($this->p1(), -1)->assertSessionHasErrors('count');
        $set($this->p2(), 2)->assertForbidden();
        $this->assertSame([], $this->blockNames($this->p2()));
    }

    public function test_program_head_sets_course_codes_and_cannot_reuse_or_touch_other_programs(): void
    {
        $head = $this->makeHead([$this->p1()]);
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b2 = ProgramBlock::create(['program' => $this->p1(), 'name' => '2']);
        $other = ProgramBlock::create(['program' => $this->p2(), 'name' => '1']);

        $url = route('program-head.blocks.codes', $this->p1());

        $this->actingAs($head)->put($url, ['codes' => [$b1->id => ['field_study_1' => 'c211'], $b2->id => ['field_study_1' => 'C212']]])
            ->assertSessionDoesntHaveErrors();
        $this->assertSame('C211', BlockCourseCode::where('program_block_id', $b1->id)->value('course_code'));

        $this->actingAs($head)->put($url, ['codes' => [$b2->id => ['field_study_1' => 'C211']]])->assertSessionHasErrors('codes');
        $this->assertSame('C212', BlockCourseCode::where('program_block_id', $b2->id)->value('course_code'));

        $this->actingAs($head)->put($url, ['codes' => [$other->id => ['field_study_1' => 'ZZ1']]])->assertNotFound();
        $this->actingAs($head)->put(route('program-head.blocks.codes', $this->p2()), ['codes' => []])->assertForbidden();

        $this->actingAs($head)->get(route('program-head.blocks.index'))->assertOk()->assertSee('C211')->assertSee('Number of blocks');
        $this->actingAs(User::factory()->create(['role' => 'student']))->get(route('program-head.blocks.index'))->assertForbidden();
    }

    public function test_course_codes_are_removed_together_with_their_block(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b1->courseCodes()->create(['stage_key' => 'internship', 'course_code' => 'C213']);

        $b1->delete();

        $this->assertSame(0, BlockCourseCode::count());
    }

    public function test_the_admin_forms_have_no_block_or_course_code_boxes_and_ignore_them(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);

        $this->actingAs($this->admin)->get(route('admin.users.create'))
            ->assertOk()->assertDontSee('name="block_counts[', false)->assertDontSee('name="codes[', false);

        $this->account('program_head', [$this->p1()], ['block_counts' => [$this->p1() => '5']])->assertSessionDoesntHaveErrors();
        $this->assertSame(['1'], $this->blockNames($this->p1()), 'the admin form no longer sets blocks');

        $this->account('supervising_teacher', [$this->p2()], ['codes' => [$b1->id => ['field_study_1' => 'ZZ9']]], 'Tess')
            ->assertSessionDoesntHaveErrors();
        $this->assertSame(0, BlockCourseCode::count(), 'the admin form no longer sets course codes');

        $teacher = User::where('role', 'supervising_teacher')->first();
        $this->actingAs($this->admin)->get(route('admin.users.edit', $teacher))
            ->assertOk()->assertDontSee('name="codes[', false)->assertSee('Blocks and course codes are set by the Program Head');
    }

    public function test_the_coordinator_sees_every_course_code_with_the_supervising_teacher_and_program_head(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b1->courseCodes()->create(['stage_key' => 'field_study_1', 'course_code' => 'C211']);

        $this->account('supervising_teacher', [$this->p1()], [], 'Tessa');
        $this->makeHead([$this->p2()]);

        $c = User::find(DB::table('users')->insertGetId([
            'name' => 'Coord', 'email' => uniqid() . '@c.local', 'password' => bcrypt('x'),
            'role' => 'coordinator', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
        DB::table('coordinators')->insert(['user_id' => $c->id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($c)->get(route('coordinator.course-codes.index'))
            ->assertOk()->assertSee('C211')->assertSee('Tessa Tester')->assertSee($this->p1());

        $this->actingAs($this->admin)->get(route('coordinator.course-codes.index'))->assertForbidden();
    }

    public function test_student_blocks_page_can_be_filtered_by_program_and_block(): void
    {
        ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        ProgramBlock::create(['program' => $this->p1(), 'name' => '2']);
        $this->studentIn($this->p1(), '1');
        $this->studentIn($this->p1(), '2');
        $this->studentIn($this->p2(), '1');

        $get = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.student-blocks.index', $q));

        $get([])->assertOk()->assertSee('3 students');
        $get(['program' => $this->p1()])->assertOk()->assertSee('2 students')->assertSee('Block 2');
        $get(['program' => $this->p1(), 'block' => '2'])->assertOk()->assertSee('1 student');
        $get(['block' => '1'])->assertOk()->assertSee('2 students');
        $get(['block' => '__none'])->assertOk()->assertSee('0 students');
    }
}
