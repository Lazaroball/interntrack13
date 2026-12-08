<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ProgramBlock;
use App\Models\Student;
use App\Models\TermSetting;
use App\Models\User;
use App\Services\LateEnrolleeAccountService;
use App\Services\StudentImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * The admin's current semester decides the stage of an import (1st = Field Study, 2nd = Internship).
 * Year is ignored. Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class TermImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = $this->user('admin');
        ProgramBlock::create(['program' => 'BPED', 'name' => '1']);
    }

    private function user(string $role): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => $role, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function semester(string $semester): void
    {
        TermSetting::change($semester, $this->admin->id);
    }

    private function file(array $rows, bool $withYear = true): string
    {
        $header = ['Student Id', 'Last name', 'First Name', 'Mi', 'Course', 'Year', 'Sex Of birth'];

        if (! $withYear) {
            $header = array_values(array_diff($header, ['Year']));
            $rows   = array_map(fn ($r) => array_values(array_diff_key($r, [5 => 1])), $rows);
        }

        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray(array_merge([$header], $rows));
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function row(string $id, string $year = '4', string $last = 'COSTALES'): array
    {
        return [$id, $last, 'HARVEY LANCE', 'G', 'BPED', $year, 'MALE'];
    }

    private function import(array $rows, bool $withYear = true): array
    {
        return (new StudentImportService())->forBlock('BPED', '1')->import($this->file($rows, $withYear), $this->admin->id, 'list.xlsx');
    }

    public function test_first_semester_makes_field_study_students_whatever_the_year(): void
    {
        $this->semester(TermSetting::FIRST);

        $r = $this->import([$this->row('20231168', '4'), $this->row('20231169', '3', 'REYES')]);

        $this->assertSame(2, $r['success']);
        foreach (['20231168', '20231169'] as $id) {
            $s = Student::where('student_number', $id)->first();
            $this->assertSame('Field Study', $s->program_type);
            $this->assertSame(4, (int) $s->year_level, 'both stages are 4th year');
            $this->assertSame('locked', $s->internship_status);
        }
    }

    public function test_second_semester_makes_internship_students_whatever_the_year(): void
    {
        $this->semester(TermSetting::SECOND);

        $r = $this->import([$this->row('20231170', '3')]);

        $this->assertSame(1, $r['success']);
        $s = Student::where('student_number', '20231170')->first();
        $this->assertSame('Internship', $s->program_type);
        $this->assertSame('pending_review', $s->internship_status);
    }

    public function test_the_year_column_is_optional(): void
    {
        $this->semester(TermSetting::FIRST);

        $r = $this->import([$this->row('20231171')], false);

        $this->assertSame(1, $r['success']);
        $this->assertSame(0, $r['failed']);
        $this->assertSame('Field Study', Student::where('student_number', '20231171')->value('program_type'));
    }

    public function test_the_preview_says_which_stage_the_list_goes_to(): void
    {
        $this->semester(TermSetting::SECOND);

        $preview = (new StudentImportService())->forBlock('BPED', '1')->preview($this->file([$this->row('20231172')]));

        $this->assertSame('Internship', $preview['stage']);
        $this->assertSame(TermSetting::SECOND, $preview['semester']);
        $this->assertSame(0, Student::where('student_number', '20231172')->count(), 'a preview saves nothing');
    }

    public function test_existing_students_only_move_to_internship_in_the_second_semester_after_finishing_field_study(): void
    {
        $this->semester(TermSetting::FIRST);
        $this->import([$this->row('20231173')]);
        $student = Student::where('student_number', '20231173')->first();

        // 1st Semester again: same list is just a duplicate.
        $this->assertSame(1, $this->import([$this->row('20231173')])['duplicate']);

        // 2nd Semester, Field Study not finished: held.
        $this->semester(TermSetting::SECOND);
        $held = $this->import([$this->row('20231173')]);
        $this->assertSame(1, $held['held']);
        $this->assertSame('Field Study', $student->fresh()->program_type);

        // Field Study finished: moved to Internship.
        $student->forceFill(['field_study_completed_at' => now()])->save();
        $moved = $this->import([$this->row('20231173')]);
        $this->assertSame(1, $moved['moved']);
        $this->assertSame('Internship', $student->fresh()->program_type);
    }

    public function test_an_archived_field_study_graduate_comes_back_only_in_the_second_semester(): void
    {
        $this->semester(TermSetting::FIRST);
        $this->import([$this->row('20231174')]);
        $student = Student::where('student_number', '20231174')->first();
        $student->forceFill(['archived_at' => now(), 'archive_reason' => StudentImportService::ARCHIVE_FS_DONE])->save();

        $this->assertSame(1, $this->import([$this->row('20231174')])['archived']);

        $this->semester(TermSetting::SECOND);
        $this->assertSame(1, $this->import([$this->row('20231174')])['restored']);
        $this->assertNull($student->fresh()->archived_at);
        $this->assertSame('Internship', $student->fresh()->program_type);
    }

    public function test_late_enrollees_follow_the_semester_and_ignore_year(): void
    {
        $this->semester(TermSetting::SECOND);

        $r = app(LateEnrolleeAccountService::class)->process([
            'student_number' => '20231175', 'last_name' => 'Reyes', 'first_name' => 'Ana',
            'course' => 'BPED', 'gender' => 'Female',
        ], null, '1');

        $this->assertSame('created', $r['status']);
        $s = Student::where('student_number', '20231175')->first();
        $this->assertSame('Internship', $s->program_type);
        $this->assertSame(4, (int) $s->year_level);
    }

    public function test_without_a_saved_semester_the_calendar_is_used(): void
    {
        $this->assertFalse(TermSetting::isSet());

        $this->travelTo(now()->setDate(2026, 9, 15));
        $this->assertSame('Field Study', TermSetting::stage());

        $this->travelTo(now()->setDate(2027, 2, 15));
        $this->assertSame('Internship', TermSetting::stage());
    }

    public function test_only_the_admin_sets_the_semester_and_every_change_is_logged(): void
    {
        $this->actingAs($this->user('coordinator'))->put(route('admin.term.update'), ['semester' => TermSetting::SECOND])
            ->assertStatus(403);
        $this->assertFalse(TermSetting::isSet());

        $this->actingAs($this->admin)->get(route('admin.term.edit'))->assertOk()->assertSee('Current Semester');

        $this->actingAs($this->admin)->put(route('admin.term.update'), ['semester' => 'Summer'])
            ->assertSessionHasErrors('semester');

        $this->actingAs($this->admin)->put(route('admin.term.update'), ['semester' => TermSetting::SECOND])
            ->assertRedirect(route('admin.term.edit'));

        $this->assertSame('Internship', TermSetting::stage());
        $this->assertSame($this->admin->id, TermSetting::row()->updated_by);
        $this->assertSame(1, ActivityLog::where('module', 'Current Semester')->count());
    }
}
