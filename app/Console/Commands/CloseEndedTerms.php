<?php

namespace App\Console\Commands;

use App\Models\ActivityPeriod;
use App\Models\ProgramHead;
use App\Models\Student;
use App\Support\Notices;
use App\Models\StagePeriod;
use App\Models\TermWindow;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs daily. When the closing week after the admin's end date is over, the stage is closed:
 * students who FINISHED it are archived (nothing is deleted), students who did not stay active,
 * and any reopening of that stage is ended.
 */
class CloseEndedTerms extends Command
{
    protected $signature = 'terms:close-ended';

    protected $description = 'Close stages whose closing week is over and archive the students who finished them.';

    public function handle(): int
    {
        $closed = 0;

        foreach (TermWindow::whereNull('closed_at')->get() as $window) {
            if (! $window->graceEnd()->lt(Carbon::today())) {
                continue;   // still running or inside the closing week
            }

            // Remember who finished BEFORE they are archived, so they can be told afterwards.
            $column   = $window->stage === 'Internship' ? 'internship_completed_at' : 'field_study_completed_at';
            $finished = Student::query()->with('user')->onActivityStage($window->stage)->whereNotNull($column)->get();

            Artisan::call('students:archive-completed', ['--days' => 0, '--stage' => $window->stage]);
            $this->line(trim(Artisan::output()));

            foreach (StagePeriod::KEYS as $key) {
                if (TermWindow::stageForKey($key) !== $window->stage) {
                    continue;
                }

                foreach ([StagePeriod::class, ActivityPeriod::class] as $model) {
                    $model::where('school_year', $window->school_year)->where('stage_key', $key)->update(['reopened_until' => null]);
                }
            }

            $window->forceFill(['closed_at' => now()])->save();
            $closed++;

            $this->tell($window, $finished, $column);

            $this->info("{$window->stage} {$window->school_year} closed.");
        }

        $this->info("Closed {$closed} stage(s).");

        return self::SUCCESS;
    }

    /** Everyone hears that the stage closed. Counts are per Program Head. */
    private function tell(TermWindow $window, $finished, string $column): void
    {
        $stage = $window->stage;
        $open  = fn (array $programs = null) => Student::query()->onActivityStage($stage)->whereNull($column)
            ->when($programs !== null, fn ($q) => $q->whereIn('program', $programs))->count();

        Notices::students($finished, 'student.stage_closed', ['stage' => $stage], route('student.notifications'));

        foreach (ProgramHead::with('user', 'programs')->get() as $head) {
            $programs = $head->programList();

            Notices::programHead($head, 'head.stage_closed', [
                'stage'    => $stage,
                'archived' => $finished->whereIn('program', $programs)->count(),
                'open'     => $open($programs),
            ], route('program-head.students.index'));
        }

        $totals = ['stage' => $stage, 'archived' => $finished->count(), 'open' => $open(), 'year' => $window->school_year];

        Notices::supervisingTeachers(null, 'teacher.stage_closed', $totals, route('supervising-teacher.students.index'));
        Notices::coordinators('coordinator.stage_closed', $totals, route('coordinator.dashboard'));
        Notices::supervisors('supervisor.stage_closed', $totals, route('supervisor.dashboard'));
        Notices::cooperatingTeachers('cooperating.stage_closed', $totals, route('teacher.dashboard'));
    }
}
