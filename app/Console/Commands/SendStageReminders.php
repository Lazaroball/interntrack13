<?php

namespace App\Console\Commands;

use App\Models\ProgramHead;
use App\Models\Student;
use App\Models\TermWindow;
use App\Support\Notices;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Runs daily. Sends each reminder ONCE:
 *  - "starts soon" (7 days before the start date) to the students of that stage,
 *  - "last day of the closing week" to the students who have not finished,
 *  - "ends in 7 days" to the students, Program Heads, Supervising Teachers, Supervisors and Cooperating Teachers,
 * and reminds Program Heads about students that still have no block.
 */
class SendStageReminders extends Command
{
    protected $signature = 'terms:remind';

    protected $description = 'Send the stage starting-soon and ending-soon reminders and the "no block" reminder.';

    private const DAYS = 7;

    public function handle(): int
    {
        $today = Carbon::today();

        foreach (TermWindow::whereNull('closed_at')->get() as $window) {
            $stage = $window->stage;

            // Starts within 7 days
            if ($window->notified_start_at === null && $window->start_date->gte($today)
                && $today->diffInDays($window->start_date) <= self::DAYS) {
                Notices::students($this->onStage($stage)->get(), 'student.stage_starting', [
                    'stage' => $stage,
                    'start' => $window->start_date->format('M d, Y'),
                ], route('student.notifications'));

                $window->forceFill(['notified_start_at' => now()])->save();
                $this->line("{$stage}: starting-soon notices sent.");
            }

            // Ends within 7 days (and has not ended yet)
            if ($window->notified_ending_at === null && $today->lte($window->end_date)
                && $today->diffInDays($window->end_date) <= self::DAYS && $window->start_date->lte($today)) {
                $this->sendEnding($window);
                $window->forceFill(['notified_ending_at' => now()])->save();
                $this->line("{$stage}: ending-soon notices sent.");
            }

            // Last day of the closing week (the stage closes after today): unfinished students only.
            if ($window->notified_grace_at === null && $today->isSameDay($window->graceEnd())) {
                Notices::students(
                    $this->onStage($stage)->whereNull($this->finishedColumn($stage))->get(),
                    'student.stage_grace',
                    ['stage' => $stage],
                    route('student.notifications')
                );

                $window->forceFill(['notified_grace_at' => now()])->save();
                $this->line("{$stage}: last-day notices sent.");
            }
        }

        $this->remindNoBlock();

        return self::SUCCESS;
    }

    /** Active students of a stage. Field Study = everyone not on the Internship track. */
    private function onStage(string $stage)
    {
        return Student::query()->with('user')->onActivityStage($stage);
    }

    private function finishedColumn(string $stage): string
    {
        return $stage === 'Internship' ? 'internship_completed_at' : 'field_study_completed_at';
    }

    private function sendEnding(TermWindow $w): void
    {
        $stage = $w->stage;
        $vars  = ['stage' => $stage, 'days' => max(0, (int) Carbon::today()->diffInDays($w->end_date)), 'end' => $w->end_date->format('M d, Y')];
        $col   = $this->finishedColumn($stage);

        // Everyone who has not finished gets the notice; only students who still lack requirements also get a text.
        foreach ($this->onStage($stage)->whereNull($col)->get() as $student) {
            Notices::student($student, 'student.stage_ending', $vars, route('student.notifications'), ! $student->hasAllRequiredApproved($stage));
        }

        foreach (ProgramHead::with('user', 'programs')->get() as $head) {
            $open = $this->onStage($stage)->whereNull($col)->whereIn('program', $head->programList())->count();

            Notices::programHead($head, 'head.stage_ending', $vars + ['open' => $open], route('program-head.students.index'));
        }

        Notices::supervisingTeachers(null, 'teacher.stage_ending', $vars, route('supervising-teacher.students.index'));
        Notices::supervisors('supervisor.stage_ending', $vars, route('supervisor.dashboard'));
        Notices::cooperatingTeachers('cooperating.stage_ending', $vars, route('teacher.dashboard'));
    }

    /** One reminder per Program Head, and not again while the last one is still unread. */
    private function remindNoBlock(): void
    {
        $title = Notices::text('head.no_block', ['count' => 0])[0] ?? null;

        if (! $title) {
            return;
        }

        foreach (ProgramHead::with('user', 'programs')->get() as $head) {
            $user = $head->user;

            if (! $user || ! $user->status || $head->programList() === []) {
                continue;
            }

            $count = Student::whereIn('program', $head->programList())
                ->where(fn ($q) => $q->whereNull('block')->orWhere('block', ''))
                ->count();

            if ($count === 0 || $user->unreadNotifications()->where('data->title', $title)->exists()) {
                continue;
            }

            Notices::programHead($head, 'head.no_block', ['count' => $count], route('program-head.students.index', ['block' => 'none']));
        }
    }
}
