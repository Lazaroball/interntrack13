<?php

namespace Tests\Feature;

use App\Models\ProgramBlock;
use App\Models\Student;
use App\Models\TermSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The Coordinator adds one student by hand. Same rules and login as a row of the Excel import.
 * Needs MySQL/MariaDB (some older migrations use MySQL-only SQL).
 */
class ManualStudentTest extends TestCase
{
    use RefreshDatabase;

    private User $coord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $id = DB::table('users')->insertGetId([
            'name' => 'Cora', 'email' => 'c' . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => 'coordinator', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('coordinators')->insert(['user_id' => $id, 'first_name' => 'Cora', 'last_name' => 'Coord', 'created_at' => now(), 'updated_at' => now()]);
        $this->coord = User::find($id);

        ProgramBlock::create(['program' => 'BPED', 'name' => '1']);
        ProgramBlock::create(['program' => 'BPED', 'name' => '2']);
    }

    private function add(array $over = [])
    {
        return $this->actingAs($this->coord)->post(route('coordinator.students.add.store'), $over + [
            'student_id' => '2023-1168', 'last_name' => 'De la Cruz', 'first_name' => 'juan', 'middle' => 'p.',
            'sex' => 'Male', 'program' => 'BPED', 'block' => '2',
        ]);
    }

    public function test_the_form_opens(): void
    {
        $this->actingAs($this->coord)->get(route('coordinator.students.add'))
            ->assertOk()->assertSee('Add a student')->assertSee('BPED');
    }

    public function test_a_student_is_made_with_the_same_login_as_the_excel_import(): void
    {
        $this->add()->assertRedirect(route('coordinator.students.add'))->assertSessionHas('credentials', [
            'name' => 'De la Cruz, juan', 'username' => '2023-1168', 'password' => 'DELACRUZ1168',
        ]);

        $user    = User::where('username', '2023-1168')->firstOrFail();
        $student = Student::where('student_number', '2023-1168')->firstOrFail();

        $this->assertSame('student', $user->role);
        $this->assertTrue(Hash::check('DELACRUZ1168', $user->password));
        $this->assertTrue((bool) $user->must_change_password, 'changes the password at the first login');
        $this->assertNull($user->email);
        $this->assertSame('Juan', $student->first_name);
        $this->assertSame('De La Cruz', $student->last_name);
        $this->assertSame('BPED', $student->program);
        $this->assertSame('2', $student->block);
        $this->assertSame(TermSetting::stage(), $student->program_type);
        $this->assertSame('Male', $student->gender);
    }

    public function test_the_same_student_id_cannot_be_added_twice(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $this->add(['last_name' => 'Other'])->assertSessionHasErrors('student_id');

        $this->assertSame(1, Student::where('student_number', '2023-1168')->count());
    }

    public function test_a_student_id_without_four_digits_is_refused_and_nothing_is_saved(): void
    {
        $this->add(['student_id' => 'AB12'])->assertSessionHasErrors('student_id');

        $this->assertSame(0, Student::count());
        $this->assertSame(0, User::where('role', 'student')->count());
    }

    public function test_only_programs_and_blocks_the_admin_created_are_accepted(): void
    {
        $this->add(['program' => 'NOPE'])->assertSessionHasErrors('program');
        $this->add(['block' => '9'])->assertSessionHasErrors('block');
        $this->add(['first_name' => ''])->assertSessionHasErrors('first_name');

        $this->assertSame(0, Student::count());
    }

    public function test_only_the_coordinator_can_use_it(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'S', 'email' => 's' . uniqid() . '@test.local', 'password' => bcrypt('x'),
            'role' => 'supervisor', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(User::find($id))->get(route('coordinator.students.add'))->assertForbidden();
        $this->actingAs(User::find($id))->post(route('coordinator.students.add.store'), [])->assertForbidden();
    }

    public function test_a_program_with_a_long_name_works(): void
    {
        $long = 'BACHELOR OF PHYSICAL EDUCATION (BPED)';
        ProgramBlock::create(['program' => $long, 'name' => '5']);

        $this->add(['student_id' => '20235589', 'last_name' => 'Nerto', 'first_name' => 'Canor', 'program' => $long, 'block' => '5'])
            ->assertSessionHasNoErrors()->assertSessionHas('credentials');

        $this->assertSame($long, Student::where('student_number', '20235589')->value('course_code'));
    }
}
