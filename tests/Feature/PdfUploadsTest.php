<?php

namespace Tests\Feature;

use App\Http\Controllers\Student\RequirementController;
use App\Http\Controllers\Student\StudentActivityController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * A student can upload a PDF for a requirement and for an activity, next to images, Word and Excel.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class PdfUploadsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->user = User::find(DB::table('users')->insertGetId([
            'name' => 'Stu', 'email' => 's' . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => 'student', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $n = uniqid();
        DB::table('students')->insert([
            'user_id' => $this->user->id, 'student_number' => "S$n", 'reference_number' => "R$n", 'first_name' => 'Ana',
            'last_name' => 'Student', 'program' => 'BPED', 'block' => '1', 'program_type' => 'Field Study',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function allowed(string $class): array
    {
        return (new ReflectionClassConstant($class, 'ALLOWED_EXTENSIONS'))->getValue();
    }

    public function test_pdf_is_in_both_allowed_lists_and_the_old_types_stay(): void
    {
        foreach ([RequirementController::class, StudentActivityController::class] as $class) {
            $this->assertEqualsCanonicalizing(
                ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'],
                $this->allowed($class),
                $class
            );
        }
    }

    public function test_a_pdf_is_not_refused_by_the_file_rule_but_other_types_still_are(): void
    {
        $pdf = UploadedFile::fake()->create('scan.pdf', 200, 'application/pdf');
        $exe = UploadedFile::fake()->create('virus.exe', 200, 'application/octet-stream');

        foreach ([route('student.field-study.requirements.store'), route('student.activities.store')] as $url) {
            // Other fields are missing on purpose: only the "file" rule is looked at here.
            $this->actingAs($this->user)->withoutMiddleware()->post($url, ['file' => $pdf])
                ->assertSessionDoesntHaveErrors('file');

            $this->actingAs($this->user)->withoutMiddleware()->post($url, ['file' => $exe])
                ->assertSessionHasErrors('file');
        }
    }
}
