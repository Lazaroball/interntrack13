<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ActivityPeriod;
use App\Support\Notices;
use App\Models\StagePeriod;
use App\Models\TermSetting;
use App\Models\TermWindow;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The admin sets the Field Study and Internship dates of the school year.
 * The current stage follows these dates, coordinator dates must stay inside them,
 * and a week after the end date the stage closes and finished students are archived.
 */
class TermController extends Controller
{
    /** Stages saved with dates that were already over (nothing is archived for them). */
    private array $pastStages = [];

    /** Stages whose dates really changed in this save. */
    private array $changedStages = [];

    public function edit()
    {
        $schoolYear = StagePeriod::currentSchoolYear();

        return view('admin.term.edit', [
            'schoolYear' => $schoolYear,
            'windows'    => TermWindow::forYear($schoolYear),
            'stages'     => TermWindow::STAGES,
            'semester'   => TermSetting::semester(),
            'stage'      => TermSetting::stage(),
            'hasDates'   => TermWindow::current($schoolYear) !== null,
            'grace'      => TermWindow::GRACE_DAYS,
        ]);
    }

    public function update(Request $request)
    {
        $schoolYear = StagePeriod::currentSchoolYear();
        $first      = (int) substr($schoolYear, 0, 4);
        $from       = Carbon::create($first, 6, 1)->startOfDay();
        $to         = Carbon::create($first + 1, 6, 30)->startOfDay();

        $data = $request->validate([
            'dates'               => ['required', 'array'],
            'dates.*.start_date'  => ['nullable', 'date'],
            'dates.*.end_date'    => ['nullable', 'date'],
        ]);

        $errors = [];
        $rows   = [];

        foreach (TermWindow::STAGES as $stage) {
            $start = $data['dates'][$stage]['start_date'] ?? null;
            $end   = $data['dates'][$stage]['end_date'] ?? null;

            if (! $start && ! $end) {
                continue;
            }

            if (! $start || ! $end) {
                $errors["dates.{$stage}.end_date"] = "Set both a start and an end date for {$stage}, or leave both empty.";
            } elseif ($end < $start) {
                $errors["dates.{$stage}.end_date"] = "The {$stage} end date must be on or after its start date.";
            } elseif (Carbon::parse($start)->lt($from) || Carbon::parse($end)->gt($to)) {
                $errors["dates.{$stage}.start_date"] = "{$stage} dates must be inside school year {$schoolYear} ({$from->format('M d, Y')} to {$to->format('M d, Y')}).";
            } else {
                $rows[$stage] = [$start, $end];
            }
        }

        // Internship cannot begin before Field Study ends.
        if (isset($rows['Field Study'], $rows['Internship']) && $rows['Internship'][0] <= $rows['Field Study'][1]) {
            $errors['dates.Internship.start_date'] = 'Internship must start after Field Study ends.';
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        DB::transaction(function () use ($schoolYear, $rows) {
            foreach (TermWindow::STAGES as $stage) {
                $match = ['school_year' => $schoolYear, 'stage' => $stage];

                if (! isset($rows[$stage])) {
                    TermWindow::where($match)->delete();
                    continue;
                }

                [$start, $end] = $rows[$stage];

                $window = TermWindow::firstOrNew($match);
                $before = $window->exists ? $window->start_date->format('M d, Y') . ' to ' . $window->end_date->format('M d, Y') : 'not set';

                $window->fill(['start_date' => $start, 'end_date' => $end, 'updated_by' => auth()->id()]);

                if (! $window->exists || $window->isDirty(['start_date', 'end_date'])) {
                    $this->changedStages[] = $stage;
                }

                // Extending the end date gives the stage its closing week again.
                if ($window->isDirty('end_date') && Carbon::parse($end)->addDays(TermWindow::GRACE_DAYS)->gte(Carbon::today())) {
                    $window->closed_at = null;
                }

                // A new end date means the "ends in 7 days" and "last day" reminders are due again.
                if ($window->exists && $window->isDirty('end_date')) {
                    $window->notified_ending_at = null;
                    $window->notified_grace_at  = null;
                }

                // Dates that are already over when first saved: do not archive anyone by surprise tonight.
                if (! $window->exists && Carbon::parse($end)->addDays(TermWindow::GRACE_DAYS)->lt(Carbon::today())) {
                    $window->closed_at = now();
                    $this->pastStages[] = $stage;
                }

                $window->save();

                ActivityLog::record(
                    'update',
                    'Stage Dates',
                    "{$stage} dates for {$schoolYear}: {$before} -> " . $window->start_date->format('M d, Y') . ' to ' . $window->end_date->format('M d, Y') . '.'
                );
            }
        });

        $this->tellCoordinators($schoolYear);

        $note = $this->pastStages
            ? ' ' . implode(' and ', $this->pastStages) . ' dates are already over, so nobody was archived automatically. Archive finished students yourself if needed.'
            : '';

        return redirect()->route('admin.term.edit')
            ->with('success', 'Stage dates saved. The current stage is now ' . TermSetting::stage() . '.' . $note);
    }

    /** Coordinators hear about changed dates, and about their own dates that now sit outside them. */
    private function tellCoordinators(string $schoolYear): void
    {
        if (! $this->changedStages) {
            return;
        }

        $windows = TermWindow::forYear($schoolYear);

        foreach ($this->changedStages as $stage) {
            $w = $windows->get($stage);

            if (! $w) {
                continue;
            }

            Notices::coordinators('coordinator.dates_changed', [
                'stage' => $stage,
                'start' => $w->start_date->format('M d, Y'),
                'end'   => $w->end_date->format('M d, Y'),
            ], route('coordinator.requirements.definitions.index', ['school_year' => $schoolYear]));
        }

        foreach ([['Requirements', StagePeriod::class, 'coordinator.requirements.definitions.index'], ['Activities', ActivityPeriod::class, 'coordinator.activities.index']] as [$kind, $model, $route]) {
            foreach ($model::allFor($schoolYear) as $key => $period) {
                if (! $period->start_date) {
                    continue;
                }

                $stage = TermWindow::stageForKey($key);
                $w     = $windows->get($stage);
                $end   = $period->endDate();

                if (! $w || ! in_array($stage, $this->changedStages, true)) {
                    continue;
                }

                if ($period->start_date->lt($w->start_date) || ($end && $end->gt($w->end_date))) {
                    Notices::coordinators('coordinator.dates_outside', [
                        'label' => $period->label(),
                        'kind'  => $kind,
                        'stage' => $stage,
                        'start' => $w->start_date->format('M d, Y'),
                        'end'   => $w->end_date->format('M d, Y'),
                    ], route($route, ['school_year' => $schoolYear]));
                }
            }
        }
    }
}
