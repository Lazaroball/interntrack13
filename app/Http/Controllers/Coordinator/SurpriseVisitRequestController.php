<?php

namespace App\Http\Controllers\Coordinator;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\HeadUnavailabilityReport;
use App\Models\Supervisor;
use App\Models\SurpriseVisitRequest;
use App\Notifications\SurpriseVisitRequested;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The coordinator asks a supervisor for a surprise visit (Field Study or Internship, not graded). */
class SurpriseVisitRequestController extends Controller
{
    /** The list now lives in the Reports page (Surprise Visits tab). Old links keep working. */
    public function index(Request $request)
    {
        return redirect()->route('coordinator.reports.index', array_filter([
            'source' => 'visits',
            'school' => $request->query('school'),
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'partner_school_id' => ['required', 'integer', Rule::exists('partner_schools', 'id')->whereNull('deleted_at')],
            'supervisor_id'     => ['required', 'integer', 'exists:supervisors,id'],
            'report_id'         => ['nullable', 'integer'],
            'note'              => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'partner_school_id.required' => 'Choose a partner school.',
            'supervisor_id.required'     => 'Choose a supervisor.',
            'note.required'              => 'Write a note for the supervisor.',
        ]);

        $schoolId     = (int) $data['partner_school_id'];
        $supervisorId = (int) $data['supervisor_id'];

        // The supervisor must have students at this school.
        $eligible = Deployment::open()
            ->where('partner_school_id', $schoolId)
            ->where('supervisor_id', $supervisorId)
            ->exists();

        if (! $eligible) {
            return back()->withInput()->with('error', 'That supervisor has no students at this school.');
        }

        // A linked report must be a Cooperating Teacher report of the same school.
        $reportId = null;
        if (filled($data['report_id'] ?? null)) {
            $report = HeadUnavailabilityReport::fromTeachers()->find($data['report_id']);

            if (! $report || (int) $report->partner_school_id !== $schoolId) {
                return back()->withInput()->with('error', 'That report does not belong to this school.');
            }

            if (SurpriseVisitRequest::open()->where('report_id', $report->id)->exists()) {
                return back()->with('error', 'A surprise visit is already requested for this report.');
            }

            $reportId = $report->id;
        }

        $visit = SurpriseVisitRequest::create([
            'partner_school_id' => $schoolId,
            'supervisor_id'     => $supervisorId,
            'report_id'         => $reportId,
            'coordinator_id'    => optional(auth()->user()->coordinator)->id,
            'note'              => trim($data['note']),
            'status'            => SurpriseVisitRequest::STATUS_PENDING,
        ]);

        $visit->load('partnerSchool');

        Supervisor::with('user')->find($supervisorId)?->user
            ?->notify(new SurpriseVisitRequested($visit, route('supervisor.reports.index', ['tab' => 'visits'])));

        ActivityLogger::log(
            'Requested',
            'Surprise Visits',
            'Requested a surprise visit at ' . ($visit->partnerSchool?->school_name ?? 'a partner school')
        );

        return back()->with('success', 'Surprise visit requested. The supervisor was notified.');
    }

    /** Only a request that is still waiting can be cancelled. */
    public function cancel(SurpriseVisitRequest $surpriseVisit)
    {
        if ($surpriseVisit->status !== SurpriseVisitRequest::STATUS_PENDING) {
            return back()->with('error', 'Only a pending request can be cancelled.');
        }

        $surpriseVisit->update(['status' => SurpriseVisitRequest::STATUS_CANCELLED]);

        return back()->with('success', 'Surprise visit request cancelled.');
    }
}