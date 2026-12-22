<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\DtrSchedule;
use App\Models\DtrSubmission;
use App\Models\PartnerSchool;
use App\Models\Supervisor;
use App\Services\DtrReport;
use Illuminate\Http\Request;

/** The Supervisor chooses the date the Daily Time Record opens for each school's Cooperating Teacher (per stage). */
class DtrDateController extends Controller
{
    private function supervisor(Request $request): Supervisor
    {
        $supervisor = Supervisor::where('user_id', $request->user()->id)->first();

        abort_unless($supervisor !== null, 403, 'No supervisor profile found for this account.');

        return $supervisor;
    }

    /** school id => [stage => student count], for the students this supervisor handles. */
    private function schools(Supervisor $supervisor): array
    {
        $out = [];

        $supervisor->deployments()->with(['partnerSchool', 'student'])
            ->whereIn('program', DtrReport::STAGES)->where('status', '!=', 'cancelled')->get()
            ->filter(fn ($d) => $d->partnerSchool && $d->student && $d->student->archived_at === null)
            ->each(function ($d) use (&$out) {
                $out[$d->partner_school_id]['school'] = $d->partnerSchool;
                $out[$d->partner_school_id]['stages'][$d->program] = ($out[$d->partner_school_id]['stages'][$d->program] ?? 0) + 1;
            });

        return $out;
    }

    /** GET /supervisor/dtr-dates */
    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $schools    = collect($this->schools($supervisor))->sortBy(fn ($s) => strtolower($s['school']->school_name))->values();

        $schedules = DtrSchedule::all()->groupBy('partner_school_id')->map(fn ($g) => $g->keyBy('stage'));
        $locked    = DtrSubmission::whereNotNull('submitted_at')->get()
            ->groupBy('partner_school_id')->map(fn ($g) => $g->pluck('stage')->unique()->all());

        return view('supervisor.dtr-dates.index', [
            'schools'   => $schools,
            'schedules' => $schedules,
            'locked'    => $locked,
            'today'     => now(DailyLog::TZ)->toDateString(),
        ]);
    }

    /** PUT /supervisor/dtr-dates */
    public function save(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $today      = now(DailyLog::TZ)->toDateString();

        $data = $request->validate([
            'partner_school_id' => ['required', 'integer', 'exists:partner_schools,id'],
            'stage'             => ['required', 'in:' . implode(',', DtrReport::STAGES)],
            'opens_on'          => ['required', 'date', 'after_or_equal:' . $today],
        ], [
            'opens_on.after_or_equal' => 'The opening date cannot be in the past. Pick today or a later date.',
        ]);

        $schoolId = (int) $data['partner_school_id'];
        $mine     = $this->schools($supervisor);

        abort_unless(isset($mine[$schoolId]['stages'][$data['stage']]), 403, 'You have no ' . $data['stage'] . ' students at this school.');

        $submitted = DtrSubmission::where('partner_school_id', $schoolId)->where('stage', $data['stage'])->whereNotNull('submitted_at')->exists();

        if ($submitted) {
            return back()->with('error', 'The Cooperating Teacher already submitted a DTR at this school, so the date can no longer be changed.');
        }

        DtrSchedule::updateOrCreate(
            ['partner_school_id' => $schoolId, 'stage' => $data['stage']],
            ['opens_on' => $data['opens_on'], 'supervisor_id' => $supervisor->id]
        );

        $name = PartnerSchool::withTrashed()->find($schoolId)?->school_name;

        return back()->with('success', "The {$data['stage']} DTR for {$name} opens on " . date('M d, Y', strtotime($data['opens_on'])) . '.');
    }
}
