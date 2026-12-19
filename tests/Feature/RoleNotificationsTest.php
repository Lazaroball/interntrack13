<?php

namespace Tests\Feature;

use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\StagePeriod;
use App\Models\Student;
use App\Models\SupervisingTeacher;
use App\Models\TermWindow;
use App\Models\User;
use App\Services\BlockMoveService;
use App\Services\StudentImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Notices for blocks, course codes and stage dates, and the bell for Program Head and Supervising Teacher. */
class RoleNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $coord;
    private User $headUser;
    private User $teacherUser;
    private ProgramHead $head;
    private SupervisingTeacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 9));

        $this->admin       = $this->user('admin');
        $this->coord       = $this->user('coordinator');
        $this->headUser    = $this->user('program_head');
        $this->teacherUser = $this->user('supervising_teacher');

        $this->head = ProgramHead::create(['user_id' => $this->headUser->id, 'first_name' => 'Pat', 'last_name' => 'Head']);
        $this->head->syncPrograms(['BPED']);

        $this->teacher = SupervisingTeacher::create(['user_id' => $this->teacherUser->id, 'first_name' => 'Tess', 'last_name' => 'Teacher', 'status' => true]);
        $this->teacher->syncPrograms(['BPED']);

        foreach (['1', '2'] as $b) {
            ProgramBlock::create(['program' => 'BPED', 'name' => $b]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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
        return Student::create($extra + [
            'user_id' => $this->user('student')->id, 'student_number' => $number, 'reference_number' => $number,
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'program' => 'BPED', 'course_code' => 'BPED',
            'program_type' => 'Field Study', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 0, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);
    }

    private function titles(User $user): array
    {
        return $user->fresh()->notifications()->get()->map(fn ($n) => $n->data['title'])->all();
    }

    private function has(User $user, string $contains): bool
    {
        return collect($this->titles($user))->contains(fn ($t) => str_contains($t, $contains));
    }

    private function windows(): void
    {
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Field Study', 'start_date' => '2026-09-01', 'end_date' => '2026-11-16']);
        TermWindow::create(['school_year' => '2026-2027', 'stage' => 'Internship', 'start_date' => '2027-01-11', 'end_date' => '2027-05-29']);
    }

    /* ------------------------------------------------------------------ bell */

    public function test_program_head_and_supervising_teacher_have_a_bell_and_a_page(): void
    {
        foreach ([['program-head', $this->headUser], ['supervising-teacher', $this->teacherUser]] as [$prefix, $user]) {
            $user->notify(new \App\Notifications\StaffNotice('Hello there', 'Test message', url('/')));

            $this->actingAs($user)->get(route("{$prefix}.students.index"))->assertOk()->assertSee('Notifications');

            $this->actingAs($user)->getJson(route("{$prefix}.notifications.summary"))
                ->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Hello there');

            $this->actingAs($user)->get(route("{$prefix}.notifications"))->assertOk()->assertSee('Hello there');
            $this->assertSame(0, $user->fresh()->unreadNotifications()->count(), 'opening the page marks them read');
        }
    }

    public function test_the_cooperating_teacher_page_keeps_its_own_route_name(): void
    {
        $this->assertSame('teacher.notifications.index', \App\Http\Controllers\StaffNotificationController::allRoute($this->user('cooperating_teacher')));
    }

    /* ------------------------------------------------------------ block moves */

    public function test_a_block_move_tells_the_student_and_an_admin_move_also_tells_the_program_head(): void
    {
        $s = $this->student('20231401');

        app(BlockMoveService::class)->move($s, '2', $this->headUser);
        $this->assertTrue($this->has($s->user, 'Your block changed'));
        $this->assertFalse($this->has($this->headUser, 'Block changed by the admin'), 'the head moved it himself');

        $this->actingAs($this->admin);
        app(BlockMoveService::class)->move($s->fresh(), '1', $this->admin, 'Wrong block');
        $this->assertTrue($this->has($this->headUser, 'Block changed by the admin'));
        $this->assertTrue($this->has($s->user, 'Your block changed'));
    }

    /* --------------------------------------------------------- imports */

    private function upload(array $rows): string
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray(array_merge([['Student Id', 'Last name', 'First Name', 'Mi', 'Course', 'Year', 'Sex Of birth']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'ntf') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_an_import_tells_the_supervising_teacher_and_the_head_only_when_someone_else_uploaded(): void
    {
        $file = $this->upload([['20231410', 'COSTALES', 'HARVEY', 'G', 'BPED', '4', 'MALE']]);

        $this->actingAs($this->headUser);
        (new StudentImportService())->forBlock('BPED', '1')->import($file, $this->headUser->id, 'a.xlsx');
        $this->assertTrue($this->has($this->teacherUser, 'New students in BPED Block 1'));
        $this->assertFalse($this->has($this->headUser, 'Students added'));

        $this->actingAs($this->coord);
        (new StudentImportService())->forBlock('BPED', '2')->import($this->upload([['20231411', 'REYES', 'ANA', '', 'BPED', '4', 'FEMALE']]), $this->coord->id, 'b.xlsx');
        $this->assertTrue($this->has($this->headUser, 'Students added to BPED Block 2'));
    }

    /* ------------------------------------------------- admin account edits */

    private function editTeacher(array $codes, array $programs = ['BPED'])
    {
        return $this->actingAs($this->admin)->put(route('admin.users.update', $this->teacherUser), [
            'first_name' => 'Tess', 'last_name' => 'Teacher', 'email' => $this->teacherUser->email, 'role' => 'supervising_teacher',
            'programs' => $programs, 'status' => 1, 'codes' => $codes,
        ]);
    }

    public function test_changing_course_codes_tells_the_teacher_and_the_students_of_that_block(): void
    {
        $b1   = ProgramBlock::where(['program' => 'BPED', 'name' => '1'])->first();
        $mine = $this->student('20231420', ['block' => '1']);
        $other = $this->student('20231421', ['block' => '2']);

        $this->editTeacher([$b1->id => ['field_study_1' => 'C211']])->assertSessionDoesntHaveErrors();

        $this->assertTrue($this->has($this->teacherUser, 'Your course codes were updated'));
        $this->assertTrue($this->has($mine->user, 'Course code for your block'));
        $this->assertFalse($this->has($other->user, 'Course code for your block'), 'another block');

        // Saving the SAME code again changes nothing, so nobody is told twice.
        $before = count($this->titles($mine->user));
        $this->editTeacher([$b1->id => ['field_study_1' => 'C211']]);
        $this->assertSame($before, count($this->titles($mine->user)));
    }

    public function test_changing_blocks_or_programs_tells_the_program_head(): void
    {
        $edit = fn (array $programs) => $this->actingAs($this->admin)->put(route('admin.users.update', $this->headUser), [
            'first_name' => 'Pat', 'last_name' => 'Head', 'email' => $this->headUser->email, 'role' => 'program_head',
            'program_title' => 'Human Kinetics', 'programs' => $programs, 'status' => 1,
        ]);

        $edit(['BPED'])->assertSessionDoesntHaveErrors();
        $this->actingAs($this->admin)->put(route('admin.blocks.update'), ['program' => 'BPED', 'count' => 3])->assertSessionHas('success');
        $this->assertTrue($this->has($this->headUser, 'Your blocks were updated'));

        $edit(['BPED', 'BECED'])->assertSessionDoesntHaveErrors();
        $this->assertTrue($this->has($this->headUser, 'Your programs were updated'));
    }

    /* ---------------------------------------------------------- stage dates */

    public function test_the_coordinator_hears_about_admin_dates_and_about_their_own_dates_outside_them(): void
    {
        StagePeriod::create(['school_year' => '2026-2027', 'stage_key' => 'field_study_1', 'start_date' => '2026-08-15', 'end_date' => '2026-11-30']);

        $this->actingAs($this->admin)->put(route('admin.term.update'), ['dates' => [
            'Field Study' => ['start_date' => '2026-09-01', 'end_date' => '2026-11-16'],
            'Internship'  => ['start_date' => null, 'end_date' => null],
        ]])->assertSessionHasNoErrors();

        $this->assertTrue($this->has($this->coord, 'Admin set the Field Study dates'));
        $this->assertTrue($this->has($this->coord, 'Your stage dates need fixing'));
    }

    /* --------------------------------------------------------- reminders */

    public function test_starting_and_ending_reminders_are_sent_once_each(): void
    {
        $this->windows();
        $fs = $this->student('20231430');

        // Sep 1 is long past on Oct 1; the Internship window starts Jan 11: not within 7 days yet.
        Artisan::call('terms:remind');
        $this->assertFalse($this->has($fs->user, 'starts soon'));

        Carbon::setTestNow(Carbon::create(2027, 1, 5, 8));
        $intern = $this->student('20231431', ['program_type' => 'Internship', 'is_internship_track' => true, 'internship_status' => 'pending_review']);
        Artisan::call('terms:remind');
        Artisan::call('terms:remind');   // a second run changes nothing

        $this->assertSame(1, collect($this->titles($intern->user))->filter(fn ($t) => str_contains($t, 'starts soon'))->count());
        $this->assertFalse($this->has($fs->user, 'starts soon'), 'Field Study students are not in the Internship stage');

        // Field Study ends Nov 16: reminded from Nov 9.
        Carbon::setTestNow(Carbon::create(2026, 11, 10, 8));
        $done = $this->student('20231432', ['field_study_completed_at' => '2026-11-01']);
        Artisan::call('terms:remind');
        Artisan::call('terms:remind');

        $this->assertSame(1, collect($this->titles($fs->user))->filter(fn ($t) => str_contains($t, 'ends in'))->count());
        $this->assertFalse($this->has($done->user, 'ends in'), 'finished students are not reminded');
        $this->assertTrue($this->has($this->headUser, 'ends in'));
        $this->assertTrue($this->has($this->teacherUser, 'ends in'));
    }

    public function test_program_heads_are_reminded_about_students_without_a_block_but_not_twice_while_unread(): void
    {
        $this->student('20231440', ['block' => null]);

        Artisan::call('terms:remind');
        Artisan::call('terms:remind');

        $this->assertSame(1, collect($this->titles($this->headUser))->filter(fn ($t) => str_contains($t, 'Students without a block'))->count());

        // Once it was read, a new reminder may come.
        $this->headUser->unreadNotifications->markAsRead();
        Artisan::call('terms:remind');
        $this->assertSame(2, collect($this->titles($this->headUser))->filter(fn ($t) => str_contains($t, 'Students without a block'))->count());
    }

    public function test_closing_a_stage_tells_everyone_involved(): void
    {
        $this->windows();
        $done = $this->student('20231450', ['field_study_completed_at' => '2026-11-14']);
        $open = $this->student('20231451');

        Carbon::setTestNow(Carbon::create(2026, 11, 24, 2));
        Artisan::call('terms:close-ended');

        $this->assertTrue($this->has($done->user, 'is closed'));
        $this->assertFalse($this->has($open->user, 'is closed'), 'unfinished students stay active and are not told it was archived');
        $this->assertTrue($this->has($this->headUser, 'Field Study closed'));
        $this->assertTrue($this->has($this->teacherUser, 'Field Study closed'));
        $this->assertTrue($this->has($this->coord, 'Field Study closed'));
    }

    /* ------------------------------------------------------------ completion */

    public function test_the_program_head_hears_when_a_student_completes_a_stage(): void
    {
        $s = $this->student('20231460');

        $s->update(['field_study_completed_at' => now(), 'field_study_1_completed_at' => now()]);

        $this->assertTrue($this->has($this->headUser, 'Student completed Field Study'));
    }
}
