<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class LateEnrolleeAccountService
{
    public const PLACEHOLDER_DOMAIN = '@students.interntrack.local';

    private const HEADERS = [
        'student_number' => ['studentid', 'studentnumber', 'studentno', 'idnumber'],
        'last_name'      => ['lastname', 'surname'],
        'first_name'     => ['firstname', 'givenname'],
        'middle_name'    => ['mi', 'middleinitial', 'middlename'],
        'course'         => ['course', 'program'],
        'year_level'     => ['year', 'yearlevel'],
        'gender'         => ['sexofbirth', 'sex', 'gender'],
        'program_type'   => ['programtype'],
    ];

    // Year is optional and ignored: Field Study and Internship are both 4th year.
    private const REQUIRED = ['student_number', 'last_name', 'first_name', 'course', 'gender'];

    public static function isPlaceholderEmail(?string $email): bool
    {
        return $email === null || str_ends_with($email, self::PLACEHOLDER_DOMAIN);
    }

    /** COSTALES + last 4 of the ID => COSTALES1168 */
    public function defaultPassword(string $lastName, string $studentNumber): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($lastName)));

        return $clean . substr($studentNumber, -4);
    }

    /** @return array{rows: array, missing: array} */
    public function readRows(string $path): array
    {
        $data   = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
        $header = array_shift($data) ?? [];
        $map    = [];

        foreach ($header as $i => $h) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower((string) $h));
            foreach (self::HEADERS as $field => $aliases) {
                if (in_array($key, $aliases, true) && ! isset($map[$field])) {
                    $map[$field] = $i;
                }
            }
        }

        $missing = array_values(array_diff(self::REQUIRED, array_keys($map)));
        if ($missing) {
            return ['rows' => [], 'missing' => $missing];
        }

        $rows = [];
        foreach ($data as $n => $row) {
            $item = [];
            foreach ($map as $field => $i) {
                $item[$field] = trim((string) ($row[$i] ?? ''));
            }
            if (collect($item)->filter(fn ($v) => $v !== '')->isEmpty()) {
                continue;
            }
            $item['_row'] = $n + 2; // sheet row number (header is row 1)
            $rows[] = $item;
        }

        return ['rows' => $rows, 'missing' => []];
    }

    /**
     * Validate and create one account.
     * @param ?array $allowedCodes Program Head course codes (null = coordinator, any course)
     * @return array{status: string, message: string, student?: Student, password?: string}
     *         status: created | duplicate | archived | invalid | failed
     */
    public function process(array $in, ?array $allowedCodes = null, ?string $block = null, ?string $program = null): array
    {
        $d = $this->normalize($in);

        // Every student gets a block, one the admin created for the program (the course).
        $block = $block !== null ? strtoupper(trim($block)) : null;

        if ($program !== null && $d['course'] !== strtoupper(trim($program))) {
            return ['status' => 'invalid', 'message' => "{$d['student_number']}: course {$d['course']} is not {$program}, the program you chose."];
        }

        if ($block === null || $block === '' || ! \App\Models\ProgramBlock::has($d['course'], $block)) {
            return ['status' => 'invalid', 'message' => "{$d['student_number']}: choose a block of {$d['course']} (blocks are added by the admin)."];
        }

        $d['block'] = $block;

        if ($error = $this->validateData($d, $allowedCodes)) {
            return ['status' => 'invalid', 'message' => $error];
        }

        if (Student::onlyArchived()->where('student_number', $d['student_number'])->exists()) {
            return ['status' => 'archived', 'message' => "{$d['student_number']} is archived. Ask the admin to restore it."];
        }

        if (Student::where('student_number', $d['student_number'])->exists()
            || User::where('username', $d['student_number'])->exists()) {
            return ['status' => 'duplicate', 'message' => "{$d['student_number']} already has an account."];
        }

        $password = $this->defaultPassword($d['last_name'], $d['student_number']);

        try {
            $student = DB::transaction(function () use ($d, $password) {
                $email = $d['student_number'] . self::PLACEHOLDER_DOMAIN;

                $user = User::create([
                    'name'                 => trim("{$d['first_name']} {$d['last_name']}"),
                    'first_name'           => $d['first_name'],
                    'middle_name'          => $d['middle_name'],
                    'last_name'            => $d['last_name'],
                    'username'             => $d['student_number'],
                    'email'                => $email,
                    'password'             => $password,      // hashed by the User cast
                    'role'                 => 'student',
                    'status'               => true,
                    'must_change_password' => true,
                ]);

                return Student::create([
                    'user_id'             => $user->id,
                    'student_number'      => $d['student_number'],
                    'reference_number'    => $d['student_number'],
                    'email'               => null,
                    'first_name'          => $d['first_name'],
                    'middle_name'         => $d['middle_name'],
                    'last_name'           => $d['last_name'],
                    'gender'              => $d['gender'],
                    'program'             => $d['course'],
                    'course_code'         => $d['base_code'],
                    'program_type'        => $d['program_type'],
                    'year_level'          => $d['year_level'],
                    'block'               => $d['block'],
                    'field_study_hours'   => 0,
                    'internship_hours'    => 0,
                    'is_eligible'         => false,
                    'internship_status'   => $d['program_type'] === 'Internship' ? 'pending_review' : 'locked',
                    'status'              => 'active',
                    'is_imported'         => true,
                    'is_late_enrollee'    => true,
                    'registration_status' => 'accepted',
                ]);
            });
        } catch (\Throwable $e) {
            Log::error("LateEnrollee: failed for {$d['student_number']}: {$e->getMessage()}");

            return ['status' => 'failed', 'message' => "{$d['student_number']}: could not be saved."];
        }

        return ['status' => 'created', 'message' => 'Created', 'student' => $student, 'password' => $password];
    }

    private function normalize(array $in): array
    {
        $studentNumber = preg_replace('/\s+/', '', trim((string) ($in['student_number'] ?? '')));
        $course        = strtoupper(trim((string) ($in['course'] ?? '')));
        $course        = config('courses.aliases', [])[$course] ?? $course;

        $g = strtolower(trim((string) ($in['gender'] ?? '')));
        $gender = match (true) {
            in_array($g, ['m', 'male'], true)   => 'Male',
            in_array($g, ['f', 'female'], true) => 'Female',
            default                              => null,
        };

        $type = ucwords(strtolower(trim((string) ($in['program_type'] ?? ''))));
        if (! in_array($type, ['Field Study', 'Internship'], true)) {
            $type = \App\Models\TermSetting::stage();   // from the admin's current semester, not Year
        }

        $title = fn (string $v) => ucwords(strtolower(trim($v)));

        return [
            'student_number' => $studentNumber,
            'last_name'      => $title((string) ($in['last_name'] ?? '')),
            'first_name'     => $title((string) ($in['first_name'] ?? '')),
            'middle_name'    => ($mi = trim((string) ($in['middle_name'] ?? ''))) !== '' ? $title($mi) : null,
            'course'         => $course,
            'base_code'      => $course !== '' ? strtok($course, '-') : '',
            'year_level'     => 4,
            'gender'         => $gender,
            'program_type'   => $type,
        ];
    }

    private function validateData(array $d, ?array $allowedCodes): ?string
    {
        $id = $d['student_number'] ?: '(blank ID)';

        if (! preg_match('/^\d{4,20}$/', $d['student_number'])) {
            return "{$id}: Student ID must be digits only.";
        }
        if ($d['last_name'] === '' || $d['first_name'] === '') {
            return "{$id}: first and last name are required.";
        }
        if ($d['course'] === '' || strlen($d['course']) > 20) {
            return "{$id}: course is missing or invalid.";
        }
        if ($d['gender'] === null) {
            return "{$id}: sex must be Male or Female.";
        }
        if ($allowedCodes !== null && ! in_array($d['base_code'], array_map('strtoupper', $allowedCodes), true)) {
            return "{$id}: course {$d['course']} is not under your program.";
        }

        return null;
    }
}