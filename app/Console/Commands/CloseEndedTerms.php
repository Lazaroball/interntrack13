<?php

namespace App\Console\Commands;

use App\Models\ActivityPeriod;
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

            $this->info("{$window->stage} {$window->school_year} closed.");
        }

        $this->info("Closed {$closed} stage(s).");

        return self::SUCCESS;
    }
}
