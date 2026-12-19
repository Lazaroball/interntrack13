<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A block of a program. Added by the admin, chosen by the Program Head for his students. */
class ProgramBlock extends Model
{
    /** The most blocks one program can have. */
    public const MAX_BLOCKS = 30;

    protected $fillable = ['program', 'name'];

    public function courseCodes()
    {
        return $this->hasMany(BlockCourseCode::class);
    }

    /** The stages a block has a course code for. */
    public static function stages(): array
    {
        return StagePeriod::LABELS;
    }

    /** "1, 2, b" or one per line -> ['1', '2', 'B'], no duplicates. Invalid names are returned apart. */
    public static function parseNames(?string $raw): array
    {
        $names   = [];
        $invalid = [];

        foreach (preg_split('/[,;\n\r]+/', (string) $raw) as $part) {
            $part = strtoupper(trim($part));

            if ($part === '') {
                continue;
            }

            if (! preg_match('/^[A-Z0-9][A-Z0-9 \-]{0,19}$/', $part)) {
                $invalid[] = $part;
                continue;
            }

            $names[$part] = $part;
        }

        return ['names' => array_values($names), 'invalid' => $invalid];
    }

    public static function studentsIn(string $program, string $name)
    {
        return Student::query()->where('program', $program)->where('block', $name);
    }

    /**
     * The block names a program should have when it has $count blocks.
     * Keeps the existing blocks, adds the next numbers (1, 2, 3...) when the count goes up,
     * and drops the last ones when it goes down.
     */
    public static function namesForCount(string $program, int $count): array
    {
        $existing = static::where('program', $program)->pluck('name')->all();
        usort($existing, 'strnatcasecmp');

        if ($count <= count($existing)) {
            return array_slice($existing, 0, max(0, $count));
        }

        $names = $existing;
        $n     = 1;

        while (count($names) < $count) {
            if (! in_array((string) $n, $names, true)) {
                $names[] = (string) $n;
            }
            $n++;
        }

        usort($names, 'strnatcasecmp');

        return $names;
    }

    /** Existing blocks of $program that the new list would remove, and that still have students. */
    public static function removalsWithStudents(string $program, array $names): array
    {
        return static::where('program', $program)
            ->whereNotIn('name', $names)
            ->pluck('name')
            ->filter(fn ($name) => static::studentsIn($program, $name)->exists())
            ->values()
            ->all();
    }

    /** Make the blocks of $program exactly match $names (callers check removalsWithStudents first). */
    public static function syncProgram(string $program, array $names): void
    {
        DB::transaction(function () use ($program, $names) {
            static::where('program', $program)->whereNotIn('name', $names)->delete();

            foreach ($names as $name) {
                static::firstOrCreate(['program' => $program, 'name' => $name]);
            }
        });
    }

    /**
     * [program => [block names]] for the programs that have blocks.
     * $allowed = null means every program; an array limits it to those programs.
     */
    public static function choices(?array $allowed = null): array
    {
        $out = [];

        foreach (static::query()->orderBy('program')->orderBy('name')->get() as $b) {
            if ($allowed !== null && ! in_array($b->program, $allowed, true)) {
                continue;
            }
            $out[$b->program][] = $b->name;
        }

        return $out;
    }

    public static function has(string $program, string $name): bool
    {
        return static::where('program', $program)->where('name', $name)->exists();
    }

    /** The course code for a program + block + stage, or null. */
    public static function courseCodeFor(?string $program, ?string $block, string $stageKey): ?string
    {
        if (blank($program) || blank($block)) {
            return null;
        }

        return BlockCourseCode::query()
            ->where('stage_key', $stageKey)
            ->whereHas('block', fn ($q) => $q
                ->where('program', strtoupper(trim($program)))
                ->where('name', strtoupper(trim($block))))
            ->value('course_code');
    }
}
