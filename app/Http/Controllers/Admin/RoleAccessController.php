<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ProgramHead;
use App\Models\ProgramHeadProgram;
use App\Models\SupervisingTeacherProgram;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin: which staff roles an account may switch between. */
class RoleAccessController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $users = User::query()
            ->whereIn('role', array_keys(User::SWITCHABLE_ROLES))
            ->with(['roleGrants', 'programHead.programs', 'supervisingTeacher.programs'])
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->paginate(15)->withQueryString();

        return view('admin.role-access.index', [
            'users'  => $users,
            'search' => $search,
            'roles'  => User::SWITCHABLE_ROLES,
            'catalog' => ProgramHead::catalog(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless(array_key_exists($user->role, User::SWITCHABLE_ROLES), 404);

        $data = $request->validate([
            'roles'         => ['required', 'array', 'min:1'],
            'roles.*'       => ['string', Rule::in(array_keys(User::SWITCHABLE_ROLES))],
            'ph_title'      => ['nullable', 'string', 'max:100'],
            'ph_programs'   => ['nullable', 'array'],
            'ph_programs.*' => ['string', 'max:100'],
            'st_programs'   => ['nullable', 'array'],
            'st_programs.*' => ['string', 'max:100'],
        ], [
            'roles.required' => 'Tick at least one role.',
            'roles.min'      => 'Tick at least one role.',
        ]);

        $roles  = array_values(array_unique($data['roles']));
        $before = $user->authorizedRoles();
        $added  = array_values(array_diff($roles, $before));

        if ($user->is($request->user()) && in_array('admin', $before, true) && ! in_array('admin', $roles, true)) {
            throw ValidationException::withMessages(['roles' => 'You cannot take the Admin role away from your own account.']);
        }

        // Check everything BEFORE saving anything.
        $phPrograms = in_array('program_head', $added, true) && ! $user->programHead
            ? $this->claim('program_head', $data['ph_programs'] ?? [], $data['ph_title'] ?? null)
            : null;
        $stPrograms = in_array('supervising_teacher', $added, true) && ! $user->supervisingTeacher
            ? $this->claim('supervising_teacher', $data['st_programs'] ?? [], null)
            : null;

        DB::transaction(function () use ($user, $roles, $added, $data, $phPrograms, $stPrograms) {
            foreach ($added as $role) {
                $this->ensureProfile($user, $role, $data, $phPrograms, $stPrograms);
            }

            UserRole::where('user_id', $user->id)->whereNotIn('role', $roles)->delete();

            foreach ($roles as $role) {
                UserRole::firstOrCreate(['user_id' => $user->id, 'role' => $role]);
            }

            // The role in use was taken away: move the account to one it still has.
            if (! in_array($user->role, $roles, true)) {
                $user->forceFill(['role' => $roles[0]])->save();
            }
        });

        ActivityLog::record('Changed role access', 'Users', "Roles of {$user->name}: " . implode(', ', $roles) . '.', $user);

        return back()->with('success', "{$user->name} can now use: " . collect($roles)->map(fn ($r) => User::roleLabel($r))->implode(', ') . '.');
    }

    /** Program Head / Supervising Teacher need programs, and one program belongs to one holder. */
    private function claim(string $role, array $input, ?string $title): array
    {
        $key = $role === 'program_head' ? 'ph_programs' : 'st_programs';

        $programs = collect($input)->map(fn ($p) => strtoupper(trim((string) $p)))->filter()->unique()->values();

        if ($programs->isEmpty()) {
            throw ValidationException::withMessages([$key => User::roleLabel($role) . ': choose at least one program.']);
        }

        if ($role === 'program_head' && blank($title)) {
            throw ValidationException::withMessages(['ph_title' => 'Program Head: type the title (for example Human Kinetics).']);
        }

        $allowed = ProgramHead::allPrograms();

        if ($programs->diff($allowed)->isNotEmpty()) {
            throw ValidationException::withMessages([$key => 'Choose programs from the list.']);
        }

        $taken = $role === 'program_head'
            ? ProgramHeadProgram::whereIn('program', $programs)->pluck('program')
            : SupervisingTeacherProgram::whereIn('program', $programs)->pluck('program');

        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([
                $key => 'Already assigned to another ' . User::roleLabel($role) . ': ' . $taken->implode(', ') . '.',
            ]);
        }

        return $programs->all();
    }

    private function ensureProfile(User $user, string $role, array $data, ?array $phPrograms, ?array $stPrograms): void
    {
        $names = $this->namesOf($user);

        switch ($role) {
            case 'coordinator':
                $user->coordinator()->firstOrCreate([], $names + ['status' => true]);
                break;

            case 'supervisor':
                $user->supervisor()->firstOrCreate([], $names + ['status' => true]);
                break;

            case 'program_head':
                if (! $user->programHead && $phPrograms) {
                    $head = $user->programHead()->create($names + ['program_title' => $data['ph_title'], 'status' => true]);
                    $head->syncPrograms($phPrograms);
                }
                break;

            case 'supervising_teacher':
                if (! $user->supervisingTeacher && $stPrograms) {
                    $st = $user->supervisingTeacher()->create($names + ['status' => true]);
                    $st->syncPrograms($stPrograms);
                }
                break;
        }
    }

    /**
     * First, middle and last name for a new profile. Some accounts (the first Admin, for one) only
     * have the single "name" column, so the names are taken from it when the separate ones are empty.
     */
    private function namesOf(User $user): array
    {
        $parts = preg_split('/\s+/', trim((string) $user->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $first = filled($user->first_name) ? $user->first_name : ($parts[0] ?? 'Staff');
        $last  = filled($user->last_name)
            ? $user->last_name
            : (count($parts) > 1 ? end($parts) : ($parts[0] ?? 'Staff'));

        return [
            'first_name'  => $first,
            'middle_name' => $user->middle_name,
            'last_name'   => $last,
        ];
    }
}
