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
 * The admin gives the number of blocks when adding a Program Head, and changes it later on the Blocks page.
 * Course codes (per block and stage) are assigned by the admin on the Supervising Teacher account.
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

    public function test_admin_gives_the_number_of_blocks_when_adding_a_program_head(): void
    {
        $this->account('program_head', [$this->p1()], ['block_counts' => [$this->p1() => '3']])->assertSessionDoesntHaveErrors();

        $this->assertSame(['1', '2', '3'], $this->blockNames($this->p1()));
    }

    public function test_an_empty_number_keeps_the_blocks_and_a_bad_number_is_refused(): void
    {
        ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);

        $this->account('program_head', [$this->p1()], ['block_counts' => [$this->p1() => '']])->assertSessionDoesntHaveErrors();
        $this->assertSame(['1'], $this->blockNames($this->p1()));

        $this->account('program_head', [$this->p2()], ['block_counts' => [$this->p2() => 'abc']], 'Bad')->assertSessionHasErrors('blocks');
        $this->assertSame(1, User::where('role', 'program_head')->count(), 'nothing is created for the bad number');
        $this->assertSame([], $this->blockNames($this->p2()));
    }

    public function test_editing_a_user_no_longer_changes_blocks(): void
    {
        $this->account('program_head', [$this->p1()], ['block_counts' => [$this->p1() => '2']]);
        $head = User::where('role', 'program_head')->first();

        $this->actingAs($this->admin)->put(route('admin.users.update', $head), [
            'first_name' => 'Pat', 'last_name' => 'Tester', 'email' => $head->email, 'role' => 'program_head',
            'program_title' => 'Human Kinetics', 'programs' => [$this->p1()], 'status' => 1,
            'block_counts' => [$this->p1() => '5'], 'blocks' => [$this->p1() => '1, 2, 3, 4'],
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame(['1', '2'], $this->blockNames($this->p1()));

        $this->actingAs($this->admin)->get(route('admin.users.edit', $head))
            ->assertOk()->assertDontSee('name="block_counts[', false)->assertDontSee('name="blocks[', false);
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

    public function test_admin_assigns_course_codes_per_block_and_stage_on_the_supervising_teacher_account(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b2 = ProgramBlock::create(['program' => $this->p1(), 'name' => '2']);

        $this->account('supervising_teacher', [$this->p1()], ['codes' => [
            $b1->id => ['field_study_1' => 'c211', 'field_study_2' => 'C212', 'internship' => 'C213'],
            $b2->id => ['field_study_1' => 'C221', 'field_study_2' => '', 'internship' => ''],
        ]])->assertSessionDoesntHaveErrors();

        $this->assertSame('C211', ProgramBlock::courseCodeFor($this->p1(), '1', 'field_study_1'));
        $this->assertSame('C213', ProgramBlock::courseCodeFor($this->p1(), '1', 'internship'));
        $this->assertSame('C221', ProgramBlock::courseCodeFor($this->p1(), ' 2 ', 'field_study_1'));
        $this->assertNull(ProgramBlock::courseCodeFor($this->p1(), '2', 'field_study_2'));
        $this->assertSame(4, BlockCourseCode::count());
    }

    public function test_course_codes_must_be_unique_and_belong_to_the_chosen_programs(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b2 = ProgramBlock::create(['program' => $this->p1(), 'name' => '2']);
        $other = ProgramBlock::create(['program' => $this->p2(), 'name' => '1']);

        $this->account('supervising_teacher', [$this->p1()], ['codes' => [
            $b1->id => ['field_study_1' => 'C211'], $b2->id => ['field_study_1' => 'C211'],
        ]])->assertSessionHasErrors('codes');

        $this->account('supervising_teacher', [$this->p1()], ['codes' => [$other->id => ['field_study_1' => 'C999']]])
            ->assertSessionHasErrors('codes');

        $this->account('supervising_teacher', [$this->p1()], ['codes' => [$b1->id => ['field_study_1' => 'C 2/1']]])
            ->assertSessionHasErrors('codes');

        $this->assertSame(0, User::where('role', 'supervising_teacher')->count());
        $this->assertSame(0, BlockCourseCode::count());
    }

    public function test_a_code_used_elsewhere_is_refused_but_codes_can_be_swapped_cleared_and_changed(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b2 = ProgramBlock::create(['program' => $this->p1(), 'name' => '2']);
        $this->account('supervising_teacher', [$this->p1()], ['codes' => [
            $b1->id => ['field_study_1' => 'C211'], $b2->id => ['field_study_1' => 'C221'],
        ]]);
        $teacher = User::where('role', 'supervising_teacher')->first();

        $edit = fn (array $codes) => $this->actingAs($this->admin)->put(route('admin.users.update', $teacher), [
            'first_name' => 'Pat', 'last_name' => 'Tester', 'email' => $teacher->email, 'role' => 'supervising_teacher',
            'programs' => [$this->p1()], 'status' => 1, 'codes' => $codes,
        ]);

        // Block 1 / Field Study 2 may not take Block 2's code.
        $edit([$b1->id => ['field_study_2' => 'C221']])->assertSessionHasErrors('codes');

        // Swapping two codes in one save is fine.
        $edit([$b1->id => ['field_study_1' => 'C221'], $b2->id => ['field_study_1' => 'C211']])->assertSessionDoesntHaveErrors();
        $this->assertSame('C221', ProgramBlock::courseCodeFor($this->p1(), '1', 'field_study_1'));
        $this->assertSame('C211', ProgramBlock::courseCodeFor($this->p1(), '2', 'field_study_1'));

        // An empty box clears the code.
        $edit([$b2->id => ['field_study_1' => '']])->assertSessionDoesntHaveErrors();
        $this->assertNull(ProgramBlock::courseCodeFor($this->p1(), '2', 'field_study_1'));
        $this->assertSame('C221', ProgramBlock::courseCodeFor($this->p1(), '1', 'field_study_1'), 'blocks not sent stay as they were');
    }

    public function test_course_codes_are_removed_together_with_their_block(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b1->courseCodes()->create(['stage_key' => 'internship', 'course_code' => 'C213']);

        $b1->delete();

        $this->assertSame(0, BlockCourseCode::count());
    }

    public function test_the_account_forms_open_and_show_blocks_and_codes(): void
    {
        $b1 = ProgramBlock::create(['program' => $this->p1(), 'name' => '1']);
        $b1->courseCodes()->create(['stage_key' => 'field_study_1', 'course_code' => 'C211']);

        $this->actingAs($this->admin)->get(route('admin.users.create'))->assertOk()->assertSee('name="block_counts[' . $this->p1() . ']"', false);

        $this->account('supervising_teacher', [$this->p1()]);
        $teacher = User::where('role', 'supervising_teacher')->first();

        $this->actingAs($this->admin)->get(route('admin.users.edit', $teacher))
            ->assertOk()->assertSee('name="codes[' . $b1->id . '][field_study_1]"', false)->assertSee('C211');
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
