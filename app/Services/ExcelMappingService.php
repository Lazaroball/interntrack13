<?php

namespace App\Services;

use App\Support\StudentCredentials;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Reads the student master list: finds the columns by header name,
 * cleans every row and says what is wrong with it.
 * Used by the preview (dry run) and by the real import.
 */
class ExcelMappingService
{
    private const HEADERS = [
        'student_id' => ['studentid', 'studentno', 'studentnumber', 'idnumber'],
        'last_name'  => ['lastname', 'surname'],
        'first_name' => ['firstname', 'givenname'],
        'middle'     => ['mi', 'middleinitial', 'middlename'],
        'course'     => ['course', 'program', 'coursecode'],
        'year'       => ['year', 'yearlevel'],
        'sex'        => ['sexofbirth', 'sex', 'gender'],
    ];

    public const LABELS = [
        'student_id' => 'Student Id',
        'last_name'  => 'Last name',
        'first_name' => 'First Name',
        'middle'     => 'Mi',
        'course'     => 'Course',
        'year'       => 'Year',
        'sex'        => 'Sex Of birth',
    ];

    // Year is optional and ignored: Field Study and Internship are both 4th year.
    private const REQUIRED = ['student_id', 'last_name', 'first_name', 'course'];

    /**
     * @return array{headers:array,cols:array,rows:array}
     * @throws RuntimeException when a required column is missing
     */
    public function load(string $path): array
    {
        $rows    = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
        $headers = array_map(
            fn ($h) => StudentCredentials::clean(ltrim((string) $h, "\xEF\xBB\xBF")),
            array_shift($rows) ?? []
        );

        return ['headers' => $headers, 'cols' => $this->locateColumns($headers), 'rows' => $rows];
    }

    /** ['Student Id' => 'STUDENT ID', ...] what was found in the file, for the preview screen. */
    public function describe(array $cols, array $headers): array
    {
        $out = [];

        foreach (self::LABELS as $field => $label) {
            $out[$label] = isset($cols[$field]) ? $headers[$cols[$field]] : null;
        }

        return $out;
    }

    /** One cleaned row, or null when the row is blank. $stage = 'Field Study' or 'Internship'. */
    public function parseRow(array $row, array $cols, string $stage = 'Field Study'): ?array
    {
        if (collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isEmpty()) {
            return null;
        }

        $get = fn (string $key) => isset($cols[$key])
            ? StudentCredentials::clean($row[$cols[$key]] ?? '')
            : '';

        $year = preg_match('/\d/', $get('year'), $m) ? (int) $m[0] : 0;

        return [
            'id'     => StudentCredentials::studentId($get('student_id')),
            'last'   => $get('last_name'),
            'first'  => $get('first_name'),
            'mi'     => rtrim($get('middle'), '. '),
            'course' => strtoupper($get('course')),
            'year'   => $year,
            'sex'    => match (strtoupper(substr($get('sex'), 0, 1))) {
                'M'     => 'Male',
                'F'     => 'Female',
                default => null,
            },
            'type'   => $stage,   // from the admin's current semester, never from Year
        ];
    }

    /** Null when the row is fine, otherwise the reason it can't be imported. */
    public function problem(array $d, ?array $allowedCourses, ?string $program = null): ?string
    {
        $course = config('courses.aliases', [])[$d['course']] ?? $d['course'];

        return match (true) {
            $d['id'] === ''                         => 'Student Id is empty.',
            $d['last'] === '' || $d['first'] === '' => 'Last name or first name is empty.',
            $d['course'] === ''                     => 'Course is empty.',
            $allowedCourses !== null && ! in_array($d['course'], $allowedCourses, true)
                                                    => "Course {$d['course']} is not one of your courses.",
            $program !== null && $course !== $program
                                                    => "Course {$d['course']} is not {$program}, the program you chose for this upload.",
            default                                 => null,
        };
    }

    private function locateColumns(array $headers): array
    {
        $found = [];

        foreach ($headers as $index => $title) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower($title));

            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($found[$field]) && in_array($key, $aliases, true)) {
                    $found[$field] = $index;
                    break;
                }
            }
        }

        $missing = array_diff(self::REQUIRED, array_keys($found));

        if ($missing) {
            throw new RuntimeException(
                'Missing column(s): ' . implode(', ', array_map(fn ($f) => self::LABELS[$f], $missing))
                . '. Columns found in your file: ' . (implode(', ', array_filter($headers)) ?: 'none')
                . '. Download the template to see the expected headers.'
            );
        }

        return $found;
    }
}