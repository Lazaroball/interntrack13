<?php

namespace App\Services;

use App\Models\Import;
use App\Models\Student;
use App\Models\TermSetting;
use App\Models\User;
use App\Support\StudentCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Student master list import (Coordinator and Program Head share this).
 *
 * preview() = dry run: same rules, nothing is saved. import() = the real thing.
 *
 * The stage comes from the admin's current semester (1st Semester = Field Study,
 * 2nd Semester = Internship). The Year column is ignored: both stages are 4th year.
 * Login: username = Student Id, password = LASTNAME + last 4 digits (letters/digits only, uppercase).
 * No email is sent. The student adds email and mobile after the first login. The block is
 * chosen by the Program Head BEFORE uploading (one of the blocks the admin created).
 */
class StudentImportService
{
    /** archive_reason written when Field Study is completed (the auto-archive step must use this value). */
    public const ARCHIVE_FS_DONE = 'fs_completed';

    private ExcelMappingService $mapper;

    /** 'Field Study' or 'Internship', read once per run from the admin's current semester. */
    private string $stage = 'Field Study';

    /** The program and block the person chose before uploading. Every student in the file gets this block. */
    private ?string $program = null;
    private ?string $block   = null;

    public function __construct(?ExcelMappingService $mapper = null)
    {
        $this->mapper = $mapper ?? new ExcelMappingService();
    }

    /** Choose the program and block this file is for (checked by the caller against the admin's blocks). */
    public function forBlock(string $program, string $block): self
    {
        $this->program = strtoupper(trim($program));
        $this->block   = strtoupper(trim($block));

        return $this;
    }

    /** @throws RuntimeException */
    public function preview(string $filePath, ?array $allowedCourses = null): array
    {
        return $this->run($filePath, null, null, $allowedCourses, true);
    }

    /** @throws RuntimeException */
    public function import(
        string $filePath,
        int $importedById,
        ?string $originalFileName = null,
        ?array $allowedCourses = null
    ): array {
        return $this->run($filePath, $importedById, $originalFileName, $allowedCourses, false);
    }

    private function run(string $filePath, ?int $userId, ?string $name, ?array $allowedCourses, bool $dry): array
    {
        ['headers' => $headers, 'cols' => $cols, 'rows' => $rows] = $this->mapper->load($filePath);

        $this->stage = TermSetting::stage();

        $allowed = $allowedCourses === null
            ? null
            : array_map(fn ($c) => strtoupper(trim((string) $c)), $allowedCourses);

        $r = [
            'total' => 0, 'success' => 0, 'moved' => 0, 'restored' => 0,
            'duplicate' => 0, 'held' => 0, 'archived' => 0, 'failed' => 0,
            'errors' => [], 'rows' => [],
            'stage' => $this->stage, 'semester' => TermSetting::semester(),
            'program' => $this->program, 'block' => $this->block,
        ];

        if ($dry) {
            $r['detected'] = $this->mapper->describe($cols, $headers);

            // The file exactly as uploaded (first 300 rows), so it can be read on the preview screen.
            $r['sheet'] = [
                'headers' => array_map(fn ($h) => (string) $h, $headers),
                'total'   => count($rows),
                'rows'    => array_map(
                    fn ($row, $i) => ['line' => $i + 2, 'cells' => array_map(fn ($c) => mb_substr(trim((string) $c), 0, 80), (array) $row)],
                    array_slice($rows, 0, 300, true),
                    array_keys(array_slice($rows, 0, 300, true))
                ),
            ];
        }

        $seen = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // row 1 is the header
            $d    = $this->mapper->parseRow($row, $cols, $this->stage);

            if ($d === null) {
                continue;
            }

            $r['total']++;

            if ($problem = $this->mapper->problem($d, $allowed, $this->program)) {
                [$outcome, $message] = ['failed', $problem];
            } else {
                try {
                    [$outcome, $message] = $this->handle($d, $dry);
                } catch (Throwable $e) {
                    Log::error("StudentImport: row {$line} ({$d['id']}) failed: {$e->getMessage()}");
                    [$outcome, $message] = ['failed', 'Could not save this row (see the log).'];
                }
            }

            // The preview does not write, so it must notice the same Student Id twice in one file.
            if ($dry && in_array($outcome, ['success', 'moved', 'restored'], true)) {
                if (isset($seen[$d['id']])) {
                    [$outcome, $message] = ['duplicate', 'Same Student Id appears earlier in this file.'];
                }
                $seen[$d['id']] = true;
            }

            $r[$outcome]++;

            if ($message && count($r['errors']) < 100) {
                $r['errors'][] = ['line' => $line, 'id' => $d['id'] ?: '—', 'reason' => $message];
            }

            if ($dry) {
                $r['rows'][] = [
                    'line'    => $line,
                    'id'      => $d['id'],
                    'name'    => trim($d['last'] . ', ' . $d['first'] . ($d['mi'] !== '' ? ' ' . $d['mi'] : '')),
                    'course'  => $d['course'],
                    'year'    => $d['year'],
                    'block'   => $this->block,
                    'outcome' => $outcome,
                    'message' => $message,
                ];
            }
        }

        if (! $dry) {
            Import::create([
                'file_name'          => $name ?? basename($filePath),
                'imported_by'        => $userId,
                'total_records'      => $r['total'],
                'successful_records' => $r['success'] + $r['moved'] + $r['restored'],
                'failed_records'     => $r['failed'],
                'duplicate_records'  => $r['duplicate'] + $r['held'] + $r['archived'],
            ]);

            // Tell the people of this program and block that students were added.
            $added = $r['success'] + $r['moved'] + $r['restored'];

            if ($added > 0 && $this->program && $this->block) {
                $vars = ['count' => $added, 'program' => $this->program, 'block' => $this->block];

                \App\Support\Notices::supervisingTeachers($this->program, 'teacher.students_added', $vars, route('supervising-teacher.students.index'));

                // The Program Head who uploaded the file already knows; a coordinator's upload is news to them.
                if (auth()->user()?->role !== 'program_head') {
                    \App\Support\Notices::programHeads($this->program, 'head.students_added', $vars, route('program-head.students.index'));
                }
            }
        }

        return $r;
    }

    /**
     * Add ONE student by hand, with the same rules and the same login as a row of the Excel file:
     * username = Student Id, password = LASTNAME + last 4 digits, changed at the first login.
     * The stage comes from the admin's current semester, the block from the person's choice.
     *
     * @param  array{student_id:string,last_name:string,first_name:string,middle?:?string,sex?:?string} $input
     * @return array{outcome:string,message:?string,username:string,password:?string}
     */
    public function addOne(array $input, string $program, string $block): array
    {
        $this->stage = TermSetting::stage();
        $this->forBlock($program, $block);

        $d = [
            'id'     => StudentCredentials::studentId($input['student_id'] ?? ''),
            'last'   => StudentCredentials::clean($input['last_name'] ?? ''),
            'first'  => StudentCredentials::clean($input['first_name'] ?? ''),
            'mi'     => rtrim(StudentCredentials::clean($input['middle'] ?? ''), '. '),
            'course' => $this->program,
            'year'   => 4,
            'sex'    => match (strtoupper(substr((string) ($input['sex'] ?? ''), 0, 1))) {
                'M'     => 'Male',
                'F'     => 'Female',
                default => null,
            },
            'type'   => $this->stage,
        ];

        $password = StudentCredentials::defaultPassword($d['last'], $d['id']);

        if ($problem = $this->mapper->problem($d, null, $this->program)) {
            [$outcome, $message] = ['failed', $problem];
        } else {
            [$outcome, $message] = $this->handle($d, false);
        }

        if (in_array($outcome, ['success', 'moved', 'restored'], true)) {
            $vars = ['count' => 1, 'program' => $this->program, 'block' => $this->block];

            \App\Support\Notices::supervisingTeachers($this->program, 'teacher.students_added', $vars, route('supervising-teacher.students.index'));
            \App\Support\Notices::programHeads($this->program, 'head.students_added', $vars, route('program-head.students.index'));
        }

        return ['outcome' => $outcome, 'message' => $message, 'username' => $d['id'], 'password' => $password];
    }

    /** @return array{0:string,1:?string} [outcome, message] */
    private function handle(array $d, bool $dry): array
    {
        // 1. Archived record with the same Student Id (it can never be created twice).
        $archived = Student::onlyArchived()->with('user')->where('student_number', $d['id'])->first();

        if ($archived) {
            // Finished Field Study (auto-archived) and it is now the Internship semester: bring the SAME account back.
            if ($archived->archive_reason === self::ARCHIVE_FS_DONE && $this->stage === 'Internship') {
                [$password, $problem] = $this->internshipPassword($d, $archived->user);

                if ($problem !== null) {
                    return ['failed', $problem];
                }

                if (! $dry) {
                    $this->moveToInternship($archived, $d, $password, true);
                }

                return ['restored', 'Finished Field Study. The account is reactivated for Internship and the password is reset to the default.'];
            }

            return ['archived', 'This record is archived. Ask the admin to restore it.'];
        }

        // 2. Existing active student.
        $existing = Student::with('user')->where('student_number', $d['id'])->first();

        if ($existing) {
            if ($this->stage !== 'Internship' || $existing->is_internship_track || $existing->internship_completed_at !== null) {
                return ['duplicate', null];
            }

            // Still working in Field Study: the Internship list does not pull them out of it.
            if ($existing->field_study_completed_at === null) {
                return ['held', 'Still in Field Study, so not moved to Internship.'];
            }

            [$password, $problem] = $this->internshipPassword($d, $existing->user);

            if ($problem !== null) {
                return ['failed', $problem];
            }

            if (! $dry) {
                $this->moveToInternship($existing, $d, $password);
            }

            return ['moved', 'Finished Field Study. Moved to Internship and the password is reset to the default.'];
        }

        // 3. New student.
        return $this->create($d, $dry);
    }

    private function create(array $d, bool $dry): array
    {
        $password = StudentCredentials::defaultPassword($d['last'], $d['id']);

        if ($password === null) {
            return ['failed', 'Student Id needs at least 4 digits and the last name needs letters.'];
        }

        if ($dry) {
            return ['success', null];
        }

        $first = Str::title($d['first']);
        $last  = Str::title($d['last']);
        $mi    = mb_strlen($d['mi']) <= 1 ? Str::upper($d['mi']) : Str::title($d['mi']);
        $mi    = $mi !== '' ? $mi : null;

        DB::transaction(function () use ($d, $password, $first, $last, $mi) {
            $user = User::create([
                'name'                 => trim("{$first} {$last}"),
                'first_name'           => $first,
                'middle_name'          => $mi,
                'last_name'            => $last,
                'email'                => null,          // the student adds it after the first login
                'username'             => $d['id'],
                'password'             => Hash::make($password),
                'role'                 => 'student',
                'status'               => true,
                'mobile_number'        => null,
                'must_change_password' => true,   // forces a new password at the first login
            ]);

            Student::create([
                'user_id'             => $user->id,
                'student_number'      => $d['id'],
                'reference_number'    => $d['id'],
                'first_name'          => $first,
                'middle_name'         => $mi,
                'last_name'           => $last,
                'gender'              => $d['sex'],
                'program'             => $d['course'],
                'course_code'         => $d['course'],
                'program_type'        => $d['type'],
                'year_level'          => 4,              // Field Study and Internship are both 4th year
                'block'               => $this->block,   // chosen by the Program Head before uploading
                'field_study_hours'   => 0,
                'internship_hours'    => 0,
                'is_eligible'         => false,
                'internship_status'   => $d['type'] === 'Internship' ? 'pending_review' : 'locked',
                'status'              => 'inactive',
                'is_imported'         => true,
                'is_late_enrollee'    => false,
                'registration_status' => 'accepted',
            ]);
        });

        return ['success', null];
    }

    /**
     * The default password for a student who is being put on the Internship track.
     * Checked BEFORE anything is written, so the preview reports the same failure.
     *
     * @return array{0:?string,1:?string} [password, problem]
     */
    private function internshipPassword(array $d, ?User $user): array
    {
        if ($user === null) {
            return [null, 'This student has no login account, so the password cannot be reset.'];
        }

        $password = StudentCredentials::defaultPassword($d['last'], $d['id']);

        if ($password === null) {
            return [null, 'Cannot reset the password: Student Id needs at least 4 digits and the last name needs letters.'];
        }

        return [$password, null];
    }

    /**
     * Put an existing student on the Internship track and reset the login to the
     * default password (the student must change it at the next login).
     * $restore = true also clears the archive columns and turns the login back on.
     * One transaction, so a half-moved student never exists.
     */
    private function moveToInternship(Student $student, array $d, string $password, bool $restore = false): void
    {
        DB::transaction(function () use ($student, $d, $password, $restore) {
            $this->applyInternship($student, $d, $restore ? [
                'archived_at'                => null,
                'archived_by'                => null,
                'archive_reason'             => null,
                'archive_remarks'            => null,
                'archive_batch'              => null,
                'user_status_before_archive' => null,
            ] : []);

            $student->user->update([
                'password'             => Hash::make($password),
                'must_change_password' => true,
            ] + ($restore ? ['status' => true] : []));
        });
    }

    /** Put an existing student on the Internship track and ask them to fill their profile again. */
    private function applyInternship(Student $s, array $d, array $extra = []): void
    {
        $s->forceFill($extra + [
            'program'              => $d['course'],
            'course_code'          => $d['course'],
            'program_type'         => 'Internship',
            'year_level'           => 4,
            'internship_status'    => in_array($s->internship_status, [null, '', 'locked'], true)
                ? 'pending_review'
                : $s->internship_status,
            'block'                => $s->block ?: $this->block,   // keep the current block, else the one chosen
            'profile_completed_at' => null,
            'terms_accepted_at'    => null,
            'terms_version'        => null,
            'status'               => 'inactive',
        ])->save();
    }
}