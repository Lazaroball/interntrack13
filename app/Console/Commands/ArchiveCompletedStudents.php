<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ArchiveCompletedStudents extends Command
{
    protected $signature = 'students:archive-completed
                            {--days=7 : Days to wait after the student completes the current track}
                            {--stage= : Only this stage (Field Study or Internship)}';

    protected $description = 'Archive students 7 days after they pass Field Study or Internship. Nothing is deleted.';

    public function handle(): int
    {
        $days = $this->option('days');

        if (! is_numeric($days) || (int) $days < 0) {
            $this->error('--days must be a number, 0 or higher.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays((int) $days);
        $batch  = (string) Str::uuid();

        // The CURRENT track decides which completion date counts, so a student
        // re-enrolled as Internship (old field_study_completed_at) is not re-archived.
        $tracks = [
            [
                'stage'  => 'Field Study',
                'column' => 'field_study_completed_at',
                'reason' => StudentImportService::ARCHIVE_FS_DONE,   // 'fs_completed'
            ],
            [
                'stage'  => 'Internship',
                'column' => 'internship_completed_at',
                'reason' => 'passed',
            ],
        ];

        if ($only = $this->option('stage')) {
            $tracks = array_values(array_filter($tracks, fn ($t) => $t['stage'] === $only));
        }

        $total  = 0;
        $failed = 0;

        foreach ($tracks as $track) {
            $count = 0;

            Student::query()
                ->with('user')
                ->onActivityStage($track['stage'])
                ->whereNotNull($track['column'])
                ->where($track['column'], '<=', $cutoff)
                ->chunkById(100, function ($students) use ($track, $batch, &$count, &$failed) {
                    foreach ($students as $student) {
                        try {
                            DB::transaction(
                                fn () => $student->archiveAfterCompletion($track['reason'], $batch)
                            );

                            $count++;
                        } catch (Throwable $e) {
                            $failed++;
                            report($e);

                            $this->error("Could not archive {$student->student_number}: {$e->getMessage()}");
                        }
                    }
                });

            $this->line("{$track['stage']} completed: {$count} archived.");

            $total += $count;
        }

        $this->info("Archived {$total} student(s). Failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}