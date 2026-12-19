<?php

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Coordinator;
use App\Models\Supervisor;
use App\Models\CooperatingTeacher;
use App\Models\DailyLog;
use App\Models\HeadUnavailabilityReport;
use App\Models\PartnerSchool;
use App\Models\BlockCourseCode;
use App\Models\Student;
use App\Support\Notices;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\ProgramHeadProgram;
use App\Models\SupervisingTeacherProgram;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    /**
     * Only Coordinator, Supervisor, Program Head and Cooperating Teacher accounts
     * are managed here. Admin and Student accounts are never touched.
     */
    private const MANAGED_ROLES = ['coordinator', 'supervisor', 'program_head', 'cooperating_teacher', 'supervising_teacher'];

    // ─────────────────────────────────────────────
    //  INDEX
    // ─────────────────────────────────────────────
    public function index(Request $request)
    {
        $query = User::with(['programHead.programs', 'cooperatingTeacher.partnerSchool', 'supervisingTeacher.programs'])
            ->whereIn('role', self::MANAGED_ROLES)
            ->orderBy('created_at', 'desc');

        // Search
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }

        // Role filter
        if ($role = $request->input('role')) {
            if (in_array($role, self::MANAGED_ROLES)) {
                $query->where('role', $role);
            }
        }

        // Status filter  (boolean: 1 = active, 0 = inactive)
        if ($request->filled('status')) {
            $query->where('status', (bool) $request->input('status'));
        }

        $users = $query->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    /** The programs this user already has (so a switched-off program can stay assigned). */
    private function currentPrograms(User $user): array
    {
        $user->loadMissing(['programHead.programs', 'supervisingTeacher.programs']);

        return collect()
            ->merge($user->programHead?->programs->pluck('program') ?? [])
            ->merge($user->supervisingTeacher?->programs->pluck('program') ?? [])
            ->all();
    }

    // ─────────────────────────────────────────────
    //  CREATE
    // ─────────────────────────────────────────────
    public function create()
    {
        return view('admin.users.create', [
            'schools' => $this->availableSchools(),
            'catalog' => ProgramHead::catalog(),
            'blockData' => $this->blockData(),
        ]);
    }

    // ─────────────────────────────────────────────
    //  STORE
    // ─────────────────────────────────────────────
    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name'    => ['required', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'middle_name'   => ['nullable', 'string', 'max:100'],
            'email'         => ['required', 'email', 'max:255', 'unique:users,email'],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'role'          => ['required', Rule::in(self::MANAGED_ROLES)],

            // Program Head only (ignored for every other role)
            'program_title' => ['exclude_unless:role,program_head', 'required', 'string', 'max:100'],
            'programs'      => ['exclude_unless:role,program_head,supervising_teacher', 'required', 'array', 'min:1'],
            'programs.*'    => ['exclude_unless:role,program_head,supervising_teacher', 'string', Rule::in(ProgramHead::allPrograms())],

            // Cooperating Teacher only (ignored for every other role)
            'partner_school_id' => [
                'exclude_unless:role,cooperating_teacher',
                'required',
                'integer',
                Rule::exists('partner_schools', 'id')->whereNull('deleted_at'),
                Rule::unique('cooperating_teachers', 'partner_school_id'),
            ],
            'position'      => ['exclude_unless:role,cooperating_teacher', 'nullable', 'string', 'max:100'],

            'password'      => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'program_title.required'       => 'Enter the title of this Program Head, for example Human Kinetics.',
            'programs.required'            => 'Choose at least one program.',
            'programs.min'                 => 'Choose at least one program.',
            'programs.*.in'                => 'One of the chosen programs is not valid.',
            'partner_school_id.required'   => 'Choose the school this Cooperating Teacher belongs to.',
            'partner_school_id.unique'     => 'That school already has a Cooperating Teacher.',
            'partner_school_id.exists'     => 'Choose a valid partner school.',
        ]);

        // Checked BEFORE anything is saved, so a program that already belongs to
        // another Program Head never leaves a half-created account behind.
        $programs = in_array($validated['role'], ['program_head', 'supervising_teacher'], true)
            ? $this->checkPrograms($validated['programs'] ?? [], null, $validated['role'])
            : [];

        // Blocks (Program Head) and course codes (Supervising Teacher) are checked BEFORE saving too.
        $blocks = $validated['role'] === 'program_head' ? $this->checkBlocks($request, $programs) : null;
        $codes  = $validated['role'] === 'supervising_teacher' ? $this->checkCodes($request, $programs) : null;

        DB::transaction(function () use ($validated, $programs, $blocks, $codes) {

            /*
            |--------------------------------------------------------------------------
            | Create User Account
            |--------------------------------------------------------------------------
            */
            $user = User::create([
                'first_name'           => $validated['first_name'],
                'last_name'            => $validated['last_name'],
                'middle_name'          => $validated['middle_name'] ?? null,
                'name'                 => trim($validated['first_name'] . ' ' . $validated['last_name']),
                'email'                => $validated['email'],
                'mobile_number'        => $validated['mobile_number'] ?? null,
                'role'                 => $validated['role'],
                'password'             => Hash::make($validated['password']),
                'status'               => true,
                'must_change_password' => false,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Create Coordinator Profile (linked via user_id)
            |--------------------------------------------------------------------------
            */
            if ($validated['role'] === 'coordinator') {

                $user->coordinator()->create([
                    'employee_number' => null,
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'department'      => null,
                    'position'        => null,
                    'status'          => true,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Create Supervisor Profile
            |--------------------------------------------------------------------------
            */
            if ($validated['role'] === 'supervisor') {

                $user->supervisor()->create([
                    'employee_number' => null,
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'department'      => null,
                    'status'          => true,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Create Program Head Profile + Programs
            |--------------------------------------------------------------------------
            */
            if ($validated['role'] === 'program_head') {

                $head = $user->programHead()->create([
                    'employee_number' => null,
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'program_title'   => $validated['program_title'],
                    'status'          => true,
                ]);

                $head->syncPrograms($programs);
                $this->saveBlocks($blocks);
            }

            /*
            |--------------------------------------------------------------------------
            | Create Supervising Teacher Profile + Programs (one per program)
            |--------------------------------------------------------------------------
            */
            if ($validated['role'] === 'supervising_teacher') {

                $st = $user->supervisingTeacher()->create([
                    'first_name'  => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name'   => $validated['last_name'],
                    'status'      => true,
                ]);

                $st->syncPrograms($programs);
                $this->saveCodes($codes);
            }

            /*
            |--------------------------------------------------------------------------
            | Create Cooperating Teacher Profile (one per partner school)
            |--------------------------------------------------------------------------
            */
            if ($validated['role'] === 'cooperating_teacher') {

                $user->cooperatingTeacher()->create([
                    'partner_school_id' => $validated['partner_school_id'],
                    'first_name'        => $validated['first_name'],
                    'middle_name'       => $validated['middle_name'] ?? null,
                    'last_name'         => $validated['last_name'],
                    'position'          => $validated['position'] ?? null,
                    'contact_number'    => $validated['mobile_number'] ?? null,
                    'status'            => true,
                ]);
            }

            // Record Admin activity
            ActivityLog::record(
                'Created account',
                'Users',
                "Created {$validated['role']} account for {$user->name}.",
                $user
            );
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Account created successfully.');
    }

    // ─────────────────────────────────────────────
    //  EDIT
    // ─────────────────────────────────────────────
    public function edit(User $user)
    {
        $this->authorizeManaged($user);

        $user->load(['programHead.programs', 'cooperatingTeacher', 'supervisingTeacher.programs']);

        return view('admin.users.edit', [
            'user'    => $user,
            'schools' => $this->availableSchools($user->cooperatingTeacher?->partner_school_id),
            'catalog' => ProgramHead::catalog($this->currentPrograms($user)),
            'blockData' => $this->blockData(),
        ]);
    }

    // ─────────────────────────────────────────────
    //  UPDATE
    // ─────────────────────────────────────────────
    public function update(Request $request, User $user)
    {
        $this->authorizeManaged($user);

        $teacher = $user->cooperatingTeacher;

        $validated = $request->validate([
            'first_name'    => ['required', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'middle_name'   => ['nullable', 'string', 'max:100'],
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'role'          => ['required', Rule::in(self::MANAGED_ROLES)],

            // Program Head only (ignored for every other role)
            'program_title' => ['exclude_unless:role,program_head', 'required', 'string', 'max:100'],
            'programs'      => ['exclude_unless:role,program_head,supervising_teacher', 'required', 'array', 'min:1'],
            'programs.*'    => ['exclude_unless:role,program_head,supervising_teacher', 'string', Rule::in(ProgramHead::allPrograms($this->currentPrograms($user)))],

            // Cooperating Teacher only (ignored for every other role)
            'partner_school_id' => [
                'exclude_unless:role,cooperating_teacher',
                'required',
                'integer',
                Rule::exists('partner_schools', 'id')->whereNull('deleted_at'),
                Rule::unique('cooperating_teachers', 'partner_school_id')->ignore($teacher?->id),
            ],
            'position'      => ['exclude_unless:role,cooperating_teacher', 'nullable', 'string', 'max:100'],

            'status'        => ['required', 'boolean'],
        ], [
            'program_title.required'       => 'Enter the title of this Program Head, for example Human Kinetics.',
            'programs.required'            => 'Choose at least one program.',
            'programs.min'                 => 'Choose at least one program.',
            'programs.*.in'                => 'One of the chosen programs is not valid.',
            'partner_school_id.required'   => 'Choose the school this Cooperating Teacher belongs to.',
            'partner_school_id.unique'     => 'That school already has a Cooperating Teacher.',
            'partner_school_id.exists'     => 'Choose a valid partner school.',
        ]);

        // Checked BEFORE anything is saved. The Program Head's own existing
        // programs are ignored by the "already assigned" check.
        $programs = match ($validated['role']) {
            'program_head'        => $this->checkPrograms($validated['programs'] ?? [], $user->programHead?->id, 'program_head'),
            'supervising_teacher' => $this->checkPrograms($validated['programs'] ?? [], $user->supervisingTeacher?->id, 'supervising_teacher'),
            default               => [],
        };

        // Blocks are no longer edited here. They have their own page (Admin > Blocks).
        $blocks = null;
        $codes  = $validated['role'] === 'supervising_teacher' ? $this->checkCodes($request, $programs) : null;

        // Also checked BEFORE anything is saved.
        $this->guardTeacherChange($user, $validated['role'], $validated['partner_school_id'] ?? null);

        // Save old role before updating
        $oldRole = $user->role;

        // Update User
        $user->update([
            'first_name'    => $validated['first_name'],
            'last_name'     => $validated['last_name'],
            'middle_name'   => $validated['middle_name'] ?? null,
            'name'          => trim($validated['first_name'] . ' ' . $validated['last_name']),
            'email'         => $validated['email'],
            'mobile_number' => $validated['mobile_number'] ?? null,
            'role'          => $validated['role'],
            'status'        => (bool) $validated['status'],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Role Changed?
        |--------------------------------------------------------------------------
        */

        if ($oldRole !== $validated['role']) {

            // Remove old profile (a Program Head's programs go with it)
            if ($oldRole === 'coordinator' && $user->coordinator) {
                $user->coordinator()->delete();
            }

            if ($oldRole === 'supervisor' && $user->supervisor) {
                $user->supervisor()->delete();
            }

            if ($oldRole === 'program_head' && $user->programHead) {
                $user->programHead()->delete();
            }

            if ($oldRole === 'supervising_teacher' && $user->supervisingTeacher) {
                $user->supervisingTeacher()->delete();
            }

            // Already checked above: a Cooperating Teacher with history never gets here.
            if ($oldRole === 'cooperating_teacher' && $user->cooperatingTeacher) {
                $user->cooperatingTeacher()->delete();
            }

            // Create Coordinator profile
            if ($validated['role'] === 'coordinator') {

                $user->coordinator()->create([
                    'employee_number' => 'COORD-' . time(),
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'department'      => 'College of Teacher Education',
                    'position'        => 'Coordinator',
                    'status'          => (bool) $validated['status'],
                ]);
            }

            // Create Supervisor profile
            if ($validated['role'] === 'supervisor') {

                $user->supervisor()->create([
                    'employee_number' => 'SUP-' . time(),
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'department'      => 'College of Teacher Education',
                    'status'          => (bool) $validated['status'],
                ]);
            }

            // Create Program Head profile + programs
            if ($validated['role'] === 'program_head') {

                $head = $user->programHead()->create([
                    'employee_number' => 'PH-' . time(),
                    'first_name'      => $validated['first_name'],
                    'middle_name'     => $validated['middle_name'] ?? null,
                    'last_name'       => $validated['last_name'],
                    'program_title'   => $validated['program_title'],
                    'status'          => (bool) $validated['status'],
                ]);

                $head->syncPrograms($programs);
                // Blocks are not touched here (Admin > Blocks).
            }

            // Create Supervising Teacher profile + programs
            if ($validated['role'] === 'supervising_teacher') {

                $st = $user->supervisingTeacher()->create([
                    'first_name'  => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name'   => $validated['last_name'],
                    'status'      => (bool) $validated['status'],
                ]);

                $st->syncPrograms($programs);
                $this->saveCodes($codes);
            }

            // Create Cooperating Teacher profile
            if ($validated['role'] === 'cooperating_teacher') {

                $user->cooperatingTeacher()->create([
                    'partner_school_id' => $validated['partner_school_id'],
                    'first_name'        => $validated['first_name'],
                    'middle_name'       => $validated['middle_name'] ?? null,
                    'last_name'         => $validated['last_name'],
                    'position'          => $validated['position'] ?? null,
                    'contact_number'    => $validated['mobile_number'] ?? null,
                    'status'            => (bool) $validated['status'],
                ]);
            }

        } else {

            // Update existing Coordinator profile
            if ($user->role === 'coordinator' && $user->coordinator) {

                $user->coordinator->update([
                    'first_name'  => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name'   => $validated['last_name'],
                    'status'      => (bool) $validated['status'],
                ]);
            }

            // Update existing Supervisor profile
            if ($user->role === 'supervisor' && $user->supervisor) {

                $user->supervisor->update([
                    'first_name'  => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name'   => $validated['last_name'],
                    'status'      => (bool) $validated['status'],
                ]);
            }

            // Update existing Program Head profile + programs
            if ($user->role === 'program_head' && $user->programHead) {

                $user->programHead->update([
                    'first_name'    => $validated['first_name'],
                    'middle_name'   => $validated['middle_name'] ?? null,
                    'last_name'     => $validated['last_name'],
                    'program_title' => $validated['program_title'],
                    'status'        => (bool) $validated['status'],
                ]);

                $before = $user->programHead->programList();
                $user->programHead->syncPrograms($programs);
                
                $after = $user->programHead->fresh()->programList();
                if ($before !== $after) {
                    Notices::programHead($user->programHead, 'head.programs_changed', ['programs' => implode(', ', $after) ?: 'none'], route('program-head.students.index'));
                }
            }

            // Update existing Supervising Teacher profile + programs
            if ($user->role === 'supervising_teacher' && $user->supervisingTeacher) {

                $user->supervisingTeacher->update([
                    'first_name'  => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name'   => $validated['last_name'],
                    'status'      => (bool) $validated['status'],
                ]);

                $before = $user->supervisingTeacher->programList();
                $user->supervisingTeacher->syncPrograms($programs);
                $this->saveCodes($codes, $user->supervisingTeacher);

                $after = $user->supervisingTeacher->fresh()->programList();
                if ($before !== $after) {
                    Notices::supervisingTeacher($user->supervisingTeacher, 'teacher.programs_changed', ['programs' => implode(', ', $after) ?: 'none'], route('supervising-teacher.students.index'));
                }
            }

            // Update existing Cooperating Teacher profile
            if ($user->role === 'cooperating_teacher' && $user->cooperatingTeacher) {

                $user->cooperatingTeacher->update([
                    'partner_school_id' => $validated['partner_school_id'],
                    'first_name'        => $validated['first_name'],
                    'middle_name'       => $validated['middle_name'] ?? null,
                    'last_name'         => $validated['last_name'],
                    'position'          => $validated['position'] ?? null,
                    'contact_number'    => $validated['mobile_number'] ?? null,
                    'status'            => (bool) $validated['status'],
                ]);
            }
        }

        // Record Admin activity
        ActivityLog::record(
            'Updated account',
            'Users',
            "Updated the account of {$user->name}.",
            $user
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Account updated successfully.');
    }

    // ─────────────────────────────────────────────
    //  DESTROY
    // ─────────────────────────────────────────────
    public function destroy(User $user)
    {
        $this->authorizeManaged($user);

        // A Cooperating Teacher who already reviewed attendance or sent reports
        // stays, so those entries keep showing who decided them.
        if ($user->cooperatingTeacher && $this->teacherHasHistory($user->cooperatingTeacher)) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', "{$user->name} already reviewed attendance or sent reports, so the account cannot be deleted. Deactivate it instead.");
        }

        // Record Admin activity before deleting the user
        ActivityLog::record(
            'Deleted account',
            'Users',
            "Deleted the {$user->role} account of {$user->name} ({$user->email}).",
            $user
        );

        if ($user->coordinator) {
            $user->coordinator->delete();
        }

        if ($user->supervisor) {
            $user->supervisor->delete();
        }

        if ($user->programHead) {
            $user->programHead->delete();
        }

        if ($user->supervisingTeacher) {
            $user->supervisingTeacher->delete();
        }

        if ($user->cooperatingTeacher) {
            $user->cooperatingTeacher->delete();
        }

        $user->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Account deleted successfully.');
    }

    // ─────────────────────────────────────────────
    //  ACTIVATE
    // ─────────────────────────────────────────────
    public function activate(User $user)
    {
        $this->authorizeManaged($user);

        $user->update([
            'status' => true,
        ]);

        if ($user->coordinator) {
            $user->coordinator->update([
                'status' => true,
            ]);
        }

        if ($user->supervisor) {
            $user->supervisor->update([
                'status' => true,
            ]);
        }

        if ($user->programHead) {
            $user->programHead->update([
                'status' => true,
            ]);
        }

        $user->supervisingTeacher?->update(['status' => true]);

        if ($user->cooperatingTeacher) {
            $user->cooperatingTeacher->update([
                'status' => true,
            ]);
        }

        // Record Admin activity
        ActivityLog::record(
            'Activated account',
            'Users',
            "Activated the account of {$user->name}.",
            $user
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success', "{$user->name}'s account has been activated.");
    }

    // ─────────────────────────────────────────────
    //  DEACTIVATE
    // ─────────────────────────────────────────────
    public function deactivate(User $user)
    {
        $this->authorizeManaged($user);

        $user->update([
            'status' => false,
        ]);

        if ($user->coordinator) {
            $user->coordinator->update([
                'status' => false,
            ]);
        }

        if ($user->supervisor) {
            $user->supervisor->update([
                'status' => false,
            ]);
        }

        if ($user->programHead) {
            $user->programHead->update([
                'status' => false,
            ]);
        }

        $user->supervisingTeacher?->update(['status' => false]);

        if ($user->cooperatingTeacher) {
            $user->cooperatingTeacher->update([
                'status' => false,
            ]);
        }

        // Record Admin activity
        ActivityLog::record(
            'Deactivated account',
            'Users',
            "Deactivated the account of {$user->name}.",
            $user
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success', "{$user->name}'s account has been deactivated.");
    }

    // ─────────────────────────────────────────────
    //  RESET PASSWORD
    // ─────────────────────────────────────────────
    public function resetPassword(User $user)
    {
        $this->authorizeManaged($user);

        $random    = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $temporary = "Intern@{$random}";

        // A Cooperating Teacher is not forced to change it; they can do it
        // from their own profile page.
        $user->update([
            'password'             => Hash::make($temporary),
            'must_change_password' => $user->role !== 'cooperating_teacher',
        ]);

        // Record Admin activity
        // Password itself is deliberately NOT logged.
        ActivityLog::record(
            'Reset password',
            'Users',
            "Reset the password of {$user->name}.",
            $user
        );

        return redirect()
            ->route('admin.users.index')
            ->with('password_reset', [
                'name'     => $user->name,
                'role'     => $user->role,
                'password' => $temporary,
            ]);
    }

    // ─────────────────────────────────────────────
    //  GUARDS / HELPERS
    // ─────────────────────────────────────────────

    /** Only allow coordinator / supervisor / program head / cooperating teacher accounts. */
    private function authorizeManaged(User $user): void
    {
        if (! in_array($user->role, self::MANAGED_ROLES)) {
            abort(403, 'This account cannot be managed here.');
        }
    }

    /**
     * Schools that can still get a Cooperating Teacher (one per school).
     * $keepSchoolId is the school the edited teacher already has.
     */
    private function availableSchools(?int $keepSchoolId = null)
    {
        return PartnerSchool::query()
            ->where(function ($q) use ($keepSchoolId) {
                $q->whereDoesntHave('cooperatingTeacher');

                if ($keepSchoolId) {
                    $q->orWhere('id', $keepSchoolId);
                }
            })
            ->orderBy('school_name')
            ->get(['id', 'school_name']);
    }

    /** Has this teacher reviewed, paused, cancelled or recorded an entry, or sent a report? */
    private function teacherHasHistory(CooperatingTeacher $teacher): bool
    {
        $columns = [
            'time_in_reviewed_by_teacher',
            'time_out_reviewed_by_teacher',
            'paused_by_teacher',
            'cancelled_by_teacher',
            'recorded_by_teacher',
        ];

        $reviewed = DailyLog::query()
            ->where(function ($q) use ($columns, $teacher) {
                foreach ($columns as $column) {
                    $q->orWhere($column, $teacher->id);
                }
            })
            ->exists();

        return $reviewed
            || HeadUnavailabilityReport::where('cooperating_teacher_id', $teacher->id)->exists();
    }

    /**
     * Stops two changes that would orphan attendance:
     *  - taking the Cooperating Teacher role away from a teacher with history;
     *  - moving a teacher to another school while the old school has waiting entries.
     */
    private function guardTeacherChange(User $user, string $newRole, ?int $newSchoolId): void
    {
        $teacher = $user->cooperatingTeacher;

        if (! $teacher) {
            return;
        }

        if ($newRole !== 'cooperating_teacher') {
            if ($this->teacherHasHistory($teacher)) {
                throw ValidationException::withMessages([
                    'role' => 'This Cooperating Teacher already reviewed attendance or sent reports, so the role cannot be changed. Deactivate the account instead.',
                ]);
            }

            return;
        }

        if ($newSchoolId
            && (int) $newSchoolId !== (int) $teacher->partner_school_id
            && $teacher->logsQuery()->waiting()->exists()) {
            throw ValidationException::withMessages([
                'partner_school_id' => 'The current school still has waiting attendance entries. Clear them before moving this teacher to another school.',
            ]);
        }
    }

    /**
     * Blocks and their course codes for the forms:
     * ['BPED' => [['id' => 1, 'name' => '1', 'codes' => ['field_study_1' => 'C211']], ...]]
     */
    private function blockData(): array
    {
        return ProgramBlock::with('courseCodes')->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->program . ' ' . $a->name, $b->program . ' ' . $b->name))
            ->groupBy('program')
            ->map(fn ($rows) => $rows->map(fn ($b) => [
                'id'    => $b->id,
                'name'  => $b->name,
                'codes' => $b->courseCodes->pluck('course_code', 'stage_key')->all(),
            ])->values()->all())
            ->all();
    }

    /**
     * New Program Head form: block_counts[PROGRAM] = 3 (how many blocks that program has).
     * Returns [program => names] for the programs that were sent with a number. A program with an
     * empty box keeps the blocks it has.
     */
    private function checkBlocks(Request $request, array $programs): array
    {
        $input  = (array) $request->input('block_counts', []);
        $result = [];

        foreach ($programs as $program) {
            $raw = $input[$program] ?? null;

            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }

            if (! ctype_digit(trim((string) $raw)) || (int) $raw > ProgramBlock::MAX_BLOCKS) {
                throw ValidationException::withMessages([
                    'blocks' => "Number of blocks for {$program} must be a whole number from 0 to " . ProgramBlock::MAX_BLOCKS . '.',
                ]);
            }

            $names = ProgramBlock::namesForCount($program, (int) $raw);

            if ($stuck = ProgramBlock::removalsWithStudents($program, $names)) {
                throw ValidationException::withMessages([
                    'blocks' => "{$program}: Block " . implode(', ', $stuck) . ' still has students, so it cannot be removed.',
                ]);
            }

            $result[$program] = $names;
        }

        return $result;
    }

    private function saveBlocks(?array $blocks, bool $notify = false): void
    {
        foreach ($blocks ?? [] as $program => $names) {
            $before = ProgramBlock::where('program', $program)->orderBy('name')->pluck('name')->all();

            ProgramBlock::syncProgram($program, $names);

            $after = ProgramBlock::where('program', $program)->orderBy('name')->pluck('name')->all();

            // Tell the Program Head only when the blocks really changed (not when a new account is created).
            if ($notify && $before !== $after) {
                Notices::programHeads((string) $program, 'head.blocks_changed', [
                    'program' => $program,
                    'blocks'  => implode(', ', $after) ?: 'none',
                ], route('program-head.students.index'));
            }
        }
    }

    /**
     * Supervising Teacher form: codes[BLOCK_ID][stage] = "C211". Only blocks of the chosen
     * programs. Returns [[blockId, stage, code|null], ...]; an empty code removes that code.
     */
    private function checkCodes(Request $request, array $programs): array
    {
        $input = (array) $request->input('codes', []);

        if ($input === []) {
            return [];
        }

        $blocks  = ProgramBlock::whereIn('program', $programs)->get()->keyBy('id');
        $stages  = array_keys(ProgramBlock::stages());
        $entries = [];
        $slots   = [];

        foreach ($input as $blockId => $byStage) {
            $block = $blocks->get((int) $blockId);

            if (! $block) {
                throw ValidationException::withMessages(['codes' => 'A course code was sent for a block that is not in the chosen programs.']);
            }

            foreach ((array) $byStage as $stage => $code) {
                if (! in_array($stage, $stages, true)) {
                    throw ValidationException::withMessages(['codes' => 'A course code was sent for an unknown stage.']);
                }

                $code = strtoupper(trim((string) $code));

                if ($code !== '' && ! preg_match('/^[A-Z0-9\-]{1,20}$/', $code)) {
                    throw ValidationException::withMessages(['codes' => "Course code {$code} can only use letters, numbers and dashes, up to 20 characters."]);
                }

                $entries[] = [$block->id, $stage, $code === '' ? null : $code];
                $slots[$block->id . "|" . $stage] = true;
            }
        }

        $seen = [];

        foreach ($entries as [$blockId, $stage, $code]) {
            if ($code === null) {
                continue;
            }

            if (isset($seen[$code])) {
                throw ValidationException::withMessages(['codes' => "Course code {$code} is used twice. Each block and stage needs its own code."]);
            }

            $seen[$code] = true;

            // Used by a slot that is NOT part of this save? (A swap inside one save is fine.)
            $usedElsewhere = BlockCourseCode::where('course_code', $code)->get()
                ->contains(fn ($row) => ! isset($slots[$row->program_block_id . '|' . $row->stage_key]));

            if ($usedElsewhere) {
                throw ValidationException::withMessages(['codes' => "Course code {$code} is already used by another block or stage."]);
            }
        }

        return $entries;
    }

    private function saveCodes(?array $entries, ?\App\Models\SupervisingTeacher $notifyTeacher = null): void
    {
        if (! $entries) {
            return;
        }

        // Remember the old codes to tell who is affected by a real change.
        $old = BlockCourseCode::whereIn('program_block_id', collect($entries)->pluck(0))->get()
            ->mapWithKeys(fn ($c) => [$c->program_block_id . '|' . $c->stage_key => $c->course_code]);

        DB::transaction(function () use ($entries) {
            foreach ($entries as [$blockId, $stage]) {
                BlockCourseCode::where(['program_block_id' => $blockId, 'stage_key' => $stage])->delete();
            }

            foreach ($entries as [$blockId, $stage, $code]) {
                if ($code !== null) {
                    BlockCourseCode::create(['program_block_id' => $blockId, 'stage_key' => $stage, 'course_code' => $code]);
                }
            }
        });

        if (! $notifyTeacher) {
            return;   // a new account: nobody to tell yet
        }

        // Students of a block whose code for their CURRENT stage changed get the new code.
        $changedPrograms = [];

        foreach ($entries as [$blockId, $stage, $code]) {
            if ($code === null || ($old[$blockId . '|' . $stage] ?? null) === $code) {
                continue;
            }

            $block = ProgramBlock::find($blockId);

            if (! $block) {
                continue;
            }

            $changedPrograms[$block->program] = true;

            Student::where('program', $block->program)->where('block', $block->name)->get()
                ->filter(fn ($s) => $s->currentStageKey() === $stage)
                ->each(fn ($s) => Notices::student($s, 'student.code_assigned', [
                    'stage'   => ProgramBlock::stages()[$stage] ?? $stage,
                    'code'    => $code,
                    'program' => $block->program,
                    'block'   => $block->name,
                ], route('student.notifications')));
        }

        if ($changedPrograms) {
            Notices::supervisingTeacher($notifyTeacher, 'teacher.codes_changed', [
                'programs' => implode(', ', array_keys($changedPrograms)),
            ], route('supervising-teacher.students.index'));
        }
    }

    /**
     * Cleans the chosen programs (uppercase, no duplicates) and rejects any that
     * already belong to another Program Head. One program = one Program Head.
     */
    private function checkPrograms(array $input, ?int $ignoreId = null, string $role = 'program_head'): array
    {
        $programs = collect($input)
            ->map(fn ($p) => strtoupper(trim((string) $p)))
            ->filter()
            ->unique()
            ->values();

        if ($programs->isEmpty()) {
            throw ValidationException::withMessages([
                'programs' => 'Choose at least one program.',
            ]);
        }

        // One program = one Program Head, and one program = one Supervising Teacher.
        [$taken, $label] = $role === 'supervising_teacher'
            ? [SupervisingTeacherProgram::whereIn('program', $programs)
                ->when($ignoreId, fn ($q) => $q->where('supervising_teacher_id', '!=', $ignoreId))
                ->pluck('program'), 'Supervising Teacher']
            : [ProgramHeadProgram::whereIn('program', $programs)
                ->when($ignoreId, fn ($q) => $q->where('program_head_id', '!=', $ignoreId))
                ->pluck('program'), 'Program Head'];

        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([
                'programs' => "Already assigned to another {$label}: " . $taken->implode(', ') . '.',
            ]);
        }

        return $programs->all();
    }
}