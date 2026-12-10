<?php

namespace Tests\Feature;

use App\Models\Coordinator;
use App\Models\CooperatingTeacher;
use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\ProgramHead;
use App\Models\Student;
use App\Models\SupervisingTeacher;
use App\Models\User;
use App\Services\InternReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** InternTrack Reports: the coordinator's printable CHED SIPP lists and annexes. */
class InternReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $coord;
    private PartnerSchool $north;
    private PartnerSchool $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 9));

        $this->coord = $this->user('coordinator');
        Coordinator::create(['user_id' => $this->coord->id, 'first_name' => 'Cora', 'last_name' => 'Nator', 'position' => 'Internship Coordinator', 'status' => true]);

        $this->north = PartnerSchool::create([
            'school_name' => 'North High School', 'school_type' => 'Public', 'address' => '1 North St', 'principal_name' => 'Mr. North',
            'contact_number' => '09170000001', 'max_slots' => 5, 'available_slots' => 3,
            'moa_status' => 'active', 'moa_started_at' => '2026-01-01', 'moa_expires_at' => '2028-01-01', 'moa_division' => 'Division A',
        ]);
        $this->south = PartnerSchool::create([
            'school_name' => 'South Academy', 'school_type' => 'Private', 'address' => '2 South St', 'principal_name' => 'Ms. South',
            'contact_number' => '09170000002', 'max_slots' => 5, 'available_slots' => 5,
            'moa_status' => 'active', 'moa_started_at' => '2020-01-01', 'moa_expires_at' => '2022-01-01',
        ]);

        CooperatingTeacher::create([
            'user_id' => $this->user('cooperating_teacher')->id, 'partner_school_id' => $this->north->id,
            'first_name' => 'Tina', 'last_name' => 'Teacher', 'position' => 'Master Teacher I', 'contact_number' => '09175550000', 'status' => true,
        ]);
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

    private function student(string $number, string $last, string $program, ?string $gender, bool $archived = false): Student
    {
        $s = Student::create([
            'user_id' => $this->user('student')->id, 'student_number' => $number, 'reference_number' => $number,
            'first_name' => 'Ana', 'last_name' => $last, 'gender' => $gender, 'program' => $program, 'course_code' => $program,
            'program_type' => 'Internship', 'year_level' => 4, 'block' => '1',
            'field_study_hours' => 0, 'internship_hours' => 120, 'is_eligible' => false,
            'internship_status' => 'locked', 'status' => 'active', 'registration_status' => 'accepted',
        ]);

        if ($archived) {
            $s->forceFill(['archived_at' => now(), 'archive_reason' => 'passed'])->save();
        }

        return $s;
    }

    private function place(Student $s, PartnerSchool $school, string $status = 'deployed', string $year = '2026-2027', string $program = 'Internship'): Deployment
    {
        return Deployment::create([
            'student_id' => $s->id, 'partner_school_id' => $school->id, 'program' => $program,
            'school_year' => $year, 'semester' => '1st Semester', 'deployment_date' => '2026-09-01',
            'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'status' => $status,
        ]);
    }

    /** Placements used by most tests. */
    private function data(): void
    {
        $this->place($this->student('2021-0001', 'Reyes', 'BPED', 'Female'), $this->north);
        $this->place($this->student('2021-0002', 'Cruz', 'BPED', 'Male'), $this->north, 'completed');
        $this->place($this->student('2021-0003', 'Diaz', 'BSED-ENG', null, archived: true), $this->south, 'completed'); // archived after finishing
        $this->place($this->student('2021-0004', 'Pending', 'BPED', 'Male'), $this->south, 'pending');                    // not counted
        $this->place($this->student('2021-0005', 'Old', 'BPED', 'Male'), $this->south, 'completed', '2025-2026');          // other year
        $this->place($this->student('2021-0006', 'Observer', 'BPED', 'Female'), $this->north, 'deployed', '2026-2027', 'Field Study');
    }

    /* ----------------------------------------------------------------- access + nav */

    public function test_only_the_coordinator_opens_the_reports(): void
    {
        $routes = ['index', 'hte-interns', 'hte-moa', 'moa-files', 'coordinators', 'annex-c', 'annex-d'];

        foreach ($routes as $r) {
            $this->assertContains($this->get(route("coordinator.intern-reports.$r"))->getStatusCode(), [302, 403], 'guests are not served');

            foreach (['admin', 'program_head', 'supervising_teacher', 'student'] as $role) {
                $this->actingAs($this->user($role))->get(route("coordinator.intern-reports.$r"))->assertForbidden();
            }
        }
    }

    public function test_the_reports_menu_holds_the_landing_page_and_student_reports(): void
    {
        $this->data();

        $html = $this->actingAs($this->coord)->get(route('coordinator.intern-reports.index'))->assertOk()->getContent();

        $this->assertStringContainsString('InternTrack Reports', $html);
        $this->assertStringContainsString(route('coordinator.student-reports.index'), $html);
        $this->assertSame(1, preg_match('/>\s*Reports\s*</', $html), 'a top-level Reports menu');
        foreach (['List of HTEs and Student Interns', 'Updated List of HTEs with MOA', 'Annex B: MOA Files', 'Program Internship Coordinators', 'Annex C: Annual Report', 'Annex D: HTEs and Student Interns'] as $card) {
            $this->assertStringContainsString($card, $html);
        }
    }

    public function test_the_landing_page_shows_the_counts_and_the_filters_reach_the_links(): void
    {
        $this->data();

        $this->actingAs($this->coord)->get(route('coordinator.intern-reports.index', ['school_year' => '2026-2027', 'stage' => 'Internship']))
            ->assertOk()
            ->assertSee('3 placed students in 2 HTEs')
            ->assertSee('school_year=2026-2027', false);
    }

    /* ------------------------------------------------------------------------ data */

    public function test_placements_count_only_placed_students_of_the_year_and_include_archived_ones(): void
    {
        $this->data();
        $b = app(InternReportBuilder::class);

        $internship = $b->placements('2026-2027', 'Internship');
        $this->assertEqualsCanonicalizing(['Cruz', 'Diaz', 'Reyes'], $internship->map(fn ($d) => $d->student->last_name)->all());

        $this->assertCount(1, $b->placements('2026-2027', 'Field Study'));
        $this->assertCount(4, $b->placements('2026-2027', 'All'));
        $this->assertCount(1, $b->placements('2025-2026', 'Internship'));
    }

    public function test_the_hte_groups_and_moa_list_are_correct(): void
    {
        $this->data();
        $b = app(InternReportBuilder::class);

        $groups = $b->byHte('2026-2027', 'Internship');
        $this->assertSame(['North High School', 'South Academy'], $groups->map(fn ($g) => $g['school']->school_name)->all());
        $this->assertSame(2, $groups[0]['interns']->count());
        $this->assertSame('Tina', $groups[0]['teacher']->first_name);
        $this->assertNull($groups[1]['teacher']);

        $moa = $b->moaList('2026-2027', 'Internship');
        $this->assertSame([2, 1], $moa->pluck('interns_count')->all());
        $this->assertSame('active', $moa[0]->moa_status_display);
        $this->assertSame('expired', $moa[1]->moa_status_display);
    }

    public function test_annex_c_counts(): void
    {
        $this->data();
        $c = app(InternReportBuilder::class)->annexC('2026-2027', 'Internship');

        $this->assertSame(3, $c['totals']['students']);
        $this->assertSame(2, $c['totals']['htes']);
        $this->assertSame(1, $c['totals']['male']);
        $this->assertSame(1, $c['totals']['female']);
        $this->assertSame(1, $c['totals']['other']);
        $this->assertSame(2, $c['totals']['completed']);
        $this->assertSame(1, $c['totals']['ongoing']);

        $bped = $c['per_program']->firstWhere('program', 'BPED');
        $this->assertSame(2, $bped['total']);
        $this->assertSame(1, $bped['htes']);

        $this->assertSame(['Private' => 1, 'Public' => 1], $c['by_type']->all());
        $this->assertSame(['active' => 1, 'expired' => 1, 'renewal' => 0], $c['moa']);
    }

    public function test_the_coordinator_list_groups_heads_and_teachers_by_program(): void
    {
        $head = ProgramHead::create(['user_id' => $this->user('program_head')->id, 'first_name' => 'Pat', 'last_name' => 'Head']);
        $head->syncPrograms(['BPED']);
        $teacher = SupervisingTeacher::create(['user_id' => $this->user('supervising_teacher')->id, 'first_name' => 'Tess', 'last_name' => 'Ter', 'status' => true]);
        $teacher->syncPrograms(['BPED', 'BSED-ENG']);

        $d = app(InternReportBuilder::class)->coordinators();

        $this->assertSame('Cora Nator', $d['coordinators'][0]->full_name);
        $this->assertSame(['BPED', 'BSED-ENG'], $d['programs']->pluck('program')->all());
        $this->assertCount(1, $d['programs'][0]['heads']);
        $this->assertCount(1, $d['programs'][0]['teachers']);
        $this->assertCount(0, $d['programs'][1]['heads']);
    }

    /* ------------------------------------------------------------------------ PDFs */

    public function test_every_report_downloads_as_a_pdf(): void
    {
        $this->data();

        foreach (['hte-interns', 'hte-moa', 'coordinators', 'annex-c', 'annex-d'] as $r) {
            $response = $this->actingAs($this->coord)->get(route("coordinator.intern-reports.$r", ['school_year' => '2026-2027', 'stage' => 'Internship']));

            $response->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('content-type'), $r);
            $this->assertStringStartsWith('%PDF', $response->getContent(), $r);
        }
    }

    public function test_the_reports_still_work_with_no_data_and_with_bad_filters(): void
    {
        foreach (['hte-interns', 'hte-moa', 'coordinators', 'annex-c', 'annex-d'] as $r) {
            $this->actingAs($this->coord)->get(route("coordinator.intern-reports.$r", ['school_year' => 'nonsense', 'stage' => 'x']))->assertOk();
        }
    }

    public function test_the_report_pages_show_the_right_content(): void
    {
        $this->data();
        $b = app(InternReportBuilder::class);
        $meta = ['schoolYear' => '2026-2027', 'stage' => 'Internship', 'usesFilters' => true, 'preparedBy' => 'Cora Nator', 'generatedAt' => now(), 'hei' => 'UCU'];

        $d = view('coordinator.intern-reports.pdf.annex-d', ['title' => 'Annex D', 'groups' => $b->byHte('2026-2027', 'Internship')] + $meta)->render();
        foreach (['North High School', '1 North St', 'Tina Teacher', 'Master Teacher I', 'Reyes, Ana', 'Diaz, Ana', 'South Academy', 'Cora Nator', 'Authorized school official'] as $text) {
            $this->assertStringContainsString($text, $d);
        }
        $this->assertStringNotContainsString('Pending', $d);
        $this->assertStringNotContainsString('Old, Ana', $d);
        $this->assertStringContainsString('2 HTEs', $d);
        $this->assertStringContainsString('3 student interns', $d);

        $m = view('coordinator.intern-reports.pdf.hte-moa', ['title' => 'MOA', 'schools' => $b->moaList('2026-2027', 'Internship')] + $meta)->render();
        $this->assertStringContainsString('Division A', $m);
        $this->assertStringContainsString('Expired', $m);

        $c = view('coordinator.intern-reports.pdf.annex-c', ['title' => 'Annex C', 'c' => $b->annexC('2026-2027', 'Internship')] + $meta)->render();
        $this->assertStringContainsString('BSED-ENG', $c);
        $this->assertStringContainsString('Required hours', $c);
    }

    public function test_the_school_name_is_printed_only_when_it_is_set(): void
    {
        $meta = ['title' => 'T', 'schoolYear' => '2026-2027', 'stage' => 'Internship', 'usesFilters' => true];

        $this->assertStringContainsString('Sample State University', view('coordinator.intern-reports.pdf._header', $meta + ['hei' => 'Sample State University'])->render());
        $this->assertStringNotContainsString('letter-spacing', view('coordinator.intern-reports.pdf._header', $meta + ['hei' => null])->render());
    }

    /* ------------------------------------------------------------------- MOA files */

    public function test_the_moa_files_download_as_a_zip(): void
    {
        Storage::fake('public');
        $this->north->update(['moa_file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')->store('moa_files', 'public')]);
        $this->south->update(['moa_file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')->store('moa_files', 'public')]);

        $response = $this->actingAs($this->coord)->get(route('coordinator.intern-reports.moa-files'));
        $response->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $zip->close();

        $this->assertSame(['001 - North High School.pdf', '002 - South Academy.pdf'], $names);
    }

    public function test_the_moa_zip_says_so_when_nothing_is_uploaded(): void
    {
        Storage::fake('public');

        $this->actingAs($this->coord)->get(route('coordinator.intern-reports.moa-files'))
            ->assertRedirect(route('coordinator.intern-reports.index'))
            ->assertSessionHasErrors('moa');
    }
}
