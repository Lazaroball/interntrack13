<?php

namespace Tests\Feature;

use App\Models\BlockCourseCode;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\Student;
use App\Models\StudentBlockChange;
use App\Models\User;
use App\Services\BlockMoveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Program Head picks the block before uploading; moves students until accepted; admin overrides with a reason. */
class BlockUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $head;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = $this->user('admin');
        $this->head  = $this->user('program_head');

        $profile = ProgramHead::create(['user_id' => $this->head->id, 'first_name' => 'Pat', 'last_name' => 'Head']);
        $profile->syncPrograms(['BPED']);

        foreach (['1', '2'] as $b) {
            ProgramBlock::create(['program' => 'BPED', 'name' => $b]);
        }
        ProgramBlock::create(['program' => 'BECED', 'name' => '1']);
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function student(string $number, array $extra = []): Student
    {
        $user = $this->user('student');

        return Student::create($extra + [
            'user_id' => $user->id, 'student_number' => $number, 'reference_number' => $number,
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'inactive', 'registration_status' => 'accepted',
        ]);
    }

    private function upload(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray(array_merge([['Student Id', 'Last name', 'First Name', 'Mi', 'Course', 'Year', 'Sex Of birth']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'blk') . '.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'list.xlsx', null, null, true);
    }

    public function test_the_upload_needs_a_program_and_a_block_the_admin_created(): void
    {
        $file = $this->upload([['20231201', 'COSTALES', 'HARVEY', 'G', 'BPED', '4', 'MALE']]);

        $this->actingAs($this->head)->post(route('program-head.students.import.upload'), ['file' => $file])
            ->assertSessionHasErrors(['program', 'block']);

        $this->actingAs($this->head)->post(route('program-head.students.import.upload'), ['file' => $file, 'program' => 'BPED', 'block' => '9'])
            ->assertSessionHasErrors('block');

        // BECED is not this head's program.
        $this->actingAs($this->head)->post(route('program-head.students.import.upload'), ['file' => $file, 'program' => 'BECED', 'block' => '1'])
            ->assertSessionHasErrors('program');

        $this->assertSame(0, Student::where('student_number', '20231201')->count());
    }

    public function test_every_student_in_the_file_gets_the_chosen_block(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $file = $this->upload([
            ['20231202', 'COSTALES', 'HARVEY', 'G', 'BPED', '4', 'MALE'],
            ['20231203', 'REYES', 'ANA', '', 'BPED', '3', 'FEMALE'],
        ]);

        $page = $this->actingAs($this->head)->post(route('program-head.students.import.upload'), ['file' => $file, 'program' => 'BPED', 'block' => '2']);
        $page->assertOk()->assertSee('BPED')->assertSee('Block 2');
        $this->assertSame(0, Student::where('student_number', '20231202')->count(), 'the preview saves nothing');
        $page->assertSee('Uploaded file: list.xlsx')->assertSee('COSTALES')->assertSee('Sex Of birth');

        $path = collect(\Illuminate\Support\Facades\Storage::disk('local')->files('imports'))->last();

        $this->actingAs($this->head)->post(route('program-head.students.import.process'), [
            'file_path' => $path, 'original_file_name' => 'list.xlsx', 'program' => 'BPED', 'block' => '2',
        ])->assertRedirect();

        $this->assertSame(['2', '2'], Student::whereIn('student_number', ['20231202', '20231203'])->orderBy('student_number')->pluck('block')->all());
    }

    public function test_rows_of_another_program_are_rejected(): void
    {
        $file = $this->upload([['20231204', 'LOPEZ', 'JOSE', '', 'BECED', '4', 'MALE']]);

        $this->actingAs($this->head)->post(route('program-head.students.import.upload'), ['file' => $file, 'program' => 'BPED', 'block' => '1'])
            ->assertOk()->assertSee('not one of your courses');
    }

    public function test_the_upload_page_warns_when_there_are_no_blocks(): void
    {
        ProgramBlock::where('program', 'BPED')->delete();

        $this->actingAs($this->head)->get(route('program-head.students.import'))
            ->assertOk()->assertSee('No blocks have been added');
    }

    public function test_the_head_moves_students_until_they_are_accepted(): void
    {
        $open   = $this->student('20231210');
        $locked = $this->student('20231211', ['field_study_status' => 'accepted']);

        $this->actingAs($this->head)->put(route('program-head.students.block', $open), ['block' => '2'])->assertSessionHas('success');
        $this->assertSame('2', $open->fresh()->block);
        $this->assertSame(1, StudentBlockChange::where('student_id', $open->id)->count());

        $this->actingAs($this->head)->put(route('program-head.students.block', $locked), ['block' => '2'])->assertSessionHas('error');
        $this->assertSame('1', $locked->fresh()->block);

        // A block of another program is refused.
        $this->actingAs($this->head)->put(route('program-head.students.block', $open), ['block' => '7'])->assertSessionHas('error');
        $this->assertSame('2', $open->fresh()->block);
    }

    public function test_bulk_move_skips_locked_students_and_other_programs(): void
    {
        $a      = $this->student('20231212');
        $b      = $this->student('20231213');
        $locked = $this->student('20231214', ['field_study_status' => 'accepted']);
        $other  = $this->student('20231215', ['program' => 'BECED']);

        $this->actingAs($this->head)->post(route('program-head.students.block-bulk'), [
            'block' => '2', 'students' => [$a->id, $b->id, $locked->id, $other->id],
        ])->assertSessionHas('success');

        $this->assertSame('2', $a->fresh()->block);
        $this->assertSame('2', $b->fresh()->block);
        $this->assertSame('1', $locked->fresh()->block);
        $this->assertSame('1', $other->fresh()->block, 'not this head\'s student');
    }

    public function test_after_acceptance_only_the_admin_can_move_and_a_reason_is_required(): void
    {
        $locked = $this->student('20231216', ['field_study_status' => 'accepted']);

        $this->actingAs($this->admin)->put(route('admin.student-blocks.update', $locked), ['block' => '2'])
            ->assertSessionHasErrors('block');
        $this->assertSame('1', $locked->fresh()->block);

        $this->actingAs($this->admin)->put(route('admin.student-blocks.update', $locked), ['block' => '2', 'reason' => 'Encoded in the wrong block'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2', $locked->fresh()->block);
        $change = StudentBlockChange::where('student_id', $locked->id)->first();
        $this->assertTrue($change->by_admin);
        $this->assertSame('Encoded in the wrong block', $change->reason);
        $this->assertSame('1', $change->old_block);

        $this->actingAs($this->head)->put(route('admin.student-blocks.update', $locked), ['block' => '1', 'reason' => 'x'])->assertStatus(403);
    }

    public function test_the_course_code_follows_program_block_and_stage(): void
    {
        $block = ProgramBlock::where(['program' => 'BPED', 'name' => '1'])->first();
        BlockCourseCode::create(['program_block_id' => $block->id, 'stage_key' => 'field_study_1', 'course_code' => 'C211']);
        BlockCourseCode::create(['program_block_id' => $block->id, 'stage_key' => 'field_study_2', 'course_code' => 'C212']);
        BlockCourseCode::create(['program_block_id' => $block->id, 'stage_key' => 'internship', 'course_code' => 'C411']);

        $fs1 = $this->student('20231220');
        $fs2 = $this->student('20231221', ['field_study_1_completed_at' => now()]);
        $int = $this->student('20231222', ['program_type' => 'Internship', 'is_internship_track' => true, 'internship_status' => 'pending_review']);
        $none = $this->student('20231223', ['block' => null]);

        $this->assertSame('C211', $fs1->block_course_code);
        $this->assertSame('C212', $fs2->block_course_code);
        $this->assertSame('C411', $int->block_course_code);
        $this->assertNull($none->block_course_code);

        $this->actingAs($this->head)->get(route('program-head.students.index'))->assertOk()->assertSee('C211')->assertSee('C212');
    }

    public function test_the_block_filter_finds_students_with_no_block(): void
    {
        $this->student('20231230', ['first_name' => 'Hasblock']);
        $this->student('20231231', ['first_name' => 'Noblock', 'block' => null]);

        $this->actingAs($this->head)->get(route('program-head.students.index', ['block' => 'none']))
            ->assertOk()->assertSee('Noblock')->assertDontSee('Hasblock');
    }

    public function test_the_move_service_writes_history_for_every_change(): void
    {
        $s = $this->student('20231240');

        app(BlockMoveService::class)->move($s, '2', $this->head);
        app(BlockMoveService::class)->move($s->fresh(), '1', $this->head);

        $this->assertSame(['2', '1'], StudentBlockChange::where('student_id', $s->id)->orderBy('id')->pluck('new_block')->all());
    }

    public function test_late_enrollees_need_a_block(): void
    {
        $service = app(\App\Services\LateEnrolleeAccountService::class);
        $in = ['student_number' => '20231250', 'last_name' => 'Reyes', 'first_name' => 'Ana', 'course' => 'BPED', 'gender' => 'Female'];

        $this->assertSame('invalid', $service->process($in, null)['status']);
        $this->assertSame('invalid', $service->process($in, null, '9')['status'], 'not a block of BPED');

        $r = $service->process($in, null, '2');
        $this->assertSame('created', $r['status']);
        $this->assertSame('2', Student::where('student_number', '20231250')->value('block'));
    }

    public function test_students_no_longer_pick_a_block_when_registering(): void
    {
        $this->get('/register')->assertOk()->assertDontSee('Select Block');
    }

    public function test_old_typed_in_blocks_are_kept_only_when_they_match_the_admins_blocks(): void
    {
        $match = $this->student('20231260', ['block' => '2']);       // BPED has block 2
        $lower = $this->student('20231261', ['block' => '1 ']);      // matches after trimming
        $stray = $this->student('20231262', ['block' => '7']);       // BPED has no block 7
        $other = $this->student('20231263', ['block' => '2', 'program' => 'BECED']);   // BECED only has block 1

        \Illuminate\Support\Facades\Schema::dropIfExists('student_block_changes');
        (require database_path('migrations/2026_12_10_090000_create_student_block_changes_and_backfill.php'))->up();

        $this->assertSame('2', $match->fresh()->block);
        $this->assertSame('1', $lower->fresh()->block);
        $this->assertNull($stray->fresh()->block, 'left unassigned for the Program Head');
        $this->assertNull($other->fresh()->block);
    }
}
