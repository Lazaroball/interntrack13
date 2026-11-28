<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\HeadUnavailabilityReport;
use App\Models\PartnerSchool;
use App\Models\Supervisor;
use App\Models\SurpriseVisitRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * View-only: Cooperating Teacher reports from schools where this supervisor has students.
 * The "Surprise Visits" tab shows the requests the coordinator sent to this supervisor.
 */
class SupervisorReportController extends Controller
{
    private function supervisor(Request $request): Supervisor
    {
        return Supervisor::where('user_id', $request->user()->id)->firstOrFail();
    }

    /** Schools where this supervisor has an open deployment. */
    private function schoolIds(Supervisor $supervisor)
    {
        return $supervisor->deployments()
            ->open()
            ->pluck('partner_school_id')
            ->filter()
            ->unique()
            ->values();
    }

    /** ?tab=reports|visits */
    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $tab = $request->query('tab', 'reports');
        $tab = in_array($tab, ['reports', 'visits'], true) ? $tab : 'reports';

        $pendingVisits = SurpriseVisitRequest::where('supervisor_id', $supervisor->id)->pending()->count();

        if ($tab === 'visits') {
            $filter = $request->query('show', 'open');
            $filter = in_array($filter, ['open', 'all'], true) ? $filter : 'open';

            $requests = SurpriseVisitRequest::with(['partnerSchool', 'report', 'observations'])
                ->where('supervisor_id', $supervisor->id)
                ->when($filter === 'open', fn ($q) => $q->open())
                ->latest()
                ->paginate(15)
                ->withQueryString();

            return view('supervisor.reports.index', [
                'tab'           => 'visits',
                'pendingVisits' => $pendingVisits,
                'requests'      => $requests,
                'filter'        => $filter,
                'reports'       => null,
                'visitRequests' => collect(),
                'schoolOptions' => collect(),
                'status'        => 'all',
                'schoolId'      => 0,
            ]);
        }

        $schoolIds = $this->schoolIds($supervisor);

        $status = $request->query('status', 'all');
        $status = in_array($status, ['all', 'open', 'acknowledged', 'resolved'], true) ? $status : 'all';

        $schoolId = (int) $request->query('school', 0);
        if (! $schoolIds->contains($schoolId)) {
            $schoolId = 0;
        }

        $reports = HeadUnavailabilityReport::fromTeachers()
            ->with(['teacher', 'student', 'partnerSchool'])
            ->whereIn('partner_school_id', $schoolIds)
            ->when($schoolId > 0, fn ($q) => $q->where('partner_school_id', $schoolId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $visitRequests = SurpriseVisitRequest::where('supervisor_id', $supervisor->id)
            ->whereIn('report_id', $reports->pluck('id'))
            ->get()
            ->groupBy('report_id');

        $schoolOptions = PartnerSchool::withTrashed()
            ->whereIn('id', $schoolIds)
            ->orderBy('school_name')
            ->pluck('school_name', 'id');

        return view('supervisor.reports.index', [
            'tab'           => 'reports',
            'pendingVisits' => $pendingVisits,
            'requests'      => null,
            'filter'        => 'open',
            'reports'       => $reports,
            'visitRequests' => $visitRequests,
            'schoolOptions' => $schoolOptions,
            'status'        => $status,
            'schoolId'      => $schoolId,
        ]);
    }

    /** Private attachment: only for reports from this supervisor's schools. */
    public function attachment(Request $request, HeadUnavailabilityReport $report)
    {
        $supervisor = $this->supervisor($request);

        abort_unless(
            $report->reporter_type === HeadUnavailabilityReport::REPORTER_TEACHER
            && $this->schoolIds($supervisor)->contains((int) $report->partner_school_id),
            403
        );

        abort_unless($report->has_attachment && Storage::disk('local')->exists($report->attachment_path), 404);

        return Storage::disk('local')->response($report->attachment_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}