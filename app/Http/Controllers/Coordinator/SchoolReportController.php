<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\CooperatingTeacher;
use App\Models\Deployment;
use App\Models\HeadUnavailabilityReport;
use App\Models\PartnerSchool;
use App\Models\SurpriseVisitRequest;
use App\Notifications\ReportReplied;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The coordinator reviews CT and head reports. Acknowledging, replying or
 * resolving locks the report: the Cooperating Teacher can no longer edit or delete it.
 * "Student Head unavailable" reports are handled on the Student Heads page.
 * The "Surprise Visits" tab shows the requests sent to supervisors.
 */
class SchoolReportController extends Controller
{
    /**
     * ?source=teacher|head|visits  &status=review|reviewed|resolved|all  &category=...  &school=ID
     * Teacher reports are grouped by partner school + teacher.
     * Head reports are grouped by partner school + program + block.
     */
    public function index(Request $request)
    {
        $source = $request->query('source', 'teacher');
        $source = in_array($source, ['teacher', 'head', 'visits'], true) ? $source : 'teacher';

        // Open reports per source (for the tabs)
        $openBySource = HeadUnavailabilityReport::open()
            ->whereIn('reporter_type', [HeadUnavailabilityReport::REPORTER_TEACHER, HeadUnavailabilityReport::REPORTER_HEAD])
            ->selectRaw('reporter_type, count(*) as c')
            ->groupBy('reporter_type')
            ->pluck('c', 'reporter_type');

        $sourceOpen = [
            'teacher' => (int) ($openBySource[HeadUnavailabilityReport::REPORTER_TEACHER] ?? 0),
            'head'    => (int) ($openBySource[HeadUnavailabilityReport::REPORTER_HEAD] ?? 0),
        ];

        // Surprise visit requests still waiting for the supervisor
        $visitsPending = SurpriseVisitRequest::pending()->count();

        if ($source === 'visits') {
            return $this->visitsTab($request, $sourceOpen, $visitsPending);
        }

        $type = $source === 'head'
            ? HeadUnavailabilityReport::REPORTER_HEAD
            : HeadUnavailabilityReport::REPORTER_TEACHER;

        $status = $request->query('status', 'review');
        $status = in_array($status, ['review', 'reviewed', 'resolved', 'all'], true) ? $status : 'review';

        $category = (string) $request->query('category', '');
        $category = array_key_exists($category, HeadUnavailabilityReport::REPORT_CATEGORIES) ? $category : '';

        $schoolId = (int) $request->query('school', 0);

        $base = fn () => HeadUnavailabilityReport::query()
            ->where('reporter_type', $type)
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($schoolId > 0, fn ($q) => $q->where('partner_school_id', $schoolId));

        $by = $base()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $reportCounts = [
            'review'   => (int) ($by['open'] ?? 0),
            'reviewed' => (int) ($by['acknowledged'] ?? 0),
            'resolved' => (int) ($by['resolved'] ?? 0),
            'all'      => (int) $by->sum(),
        ];

        $statusColumn = ['review' => 'open', 'reviewed' => 'acknowledged', 'resolved' => 'resolved'];

        $reports = $base()
            ->with(['reporter', 'teacher', 'student'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $statusColumn[$status]))
            ->latest()
            ->limit(300)
            ->get();

        $schoolNames = PartnerSchool::withTrashed()->pluck('school_name', 'id');

        $groups = $reports
            ->groupBy(fn ($r) => $source === 'head'
                ? ($r->partner_school_id ?? '') . '|' . $r->program . '|' . $r->block
                : ($r->partner_school_id ?? '') . '|' . ($r->cooperating_teacher_id ?? ''))
            ->sortBy(function ($items, $key) use ($schoolNames) {
                $parts = explode('|', $key);

                return mb_strtolower($schoolNames[(int) $parts[0]] ?? 'zzz') . '|' . ($parts[1] ?? '') . '|' . ($parts[2] ?? '');
            });

        $teachers = CooperatingTeacher::whereIn('id', $reports->pluck('cooperating_teacher_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        // School filter: only schools that have reports from this source
        $schoolOptions = PartnerSchool::withTrashed()
            ->whereIn('id', HeadUnavailabilityReport::where('reporter_type', $type)
                ->whereNotNull('partner_school_id')->distinct()->pluck('partner_school_id'))
            ->orderBy('school_name')
            ->pluck('school_name', 'id');

        // Surprise visit: supervisors with students at each school, and requests already sent per report
        $schoolSupervisors = Deployment::open()
            ->whereIn('partner_school_id', $reports->pluck('partner_school_id')->filter()->unique()->values())
            ->whereNotNull('supervisor_id')
            ->with('supervisor')
            ->get()
            ->filter(fn ($d) => $d->supervisor)
            ->groupBy('partner_school_id')
            ->map(fn ($g) => $g->unique('supervisor_id')
                ->map(fn ($d) => ['id' => $d->supervisor_id, 'name' => $d->supervisor->full_name])
                ->sortBy('name')
                ->values()
                ->all())
            ->all();

        $visitRequests = SurpriseVisitRequest::with('supervisor')
            ->whereIn('report_id', $reports->pluck('id'))
            ->latest()
            ->get()
            ->groupBy('report_id');

        return view('coordinator.reports.index', [
            'source'            => $source,
            'status'            => $status,
            'category'          => $category,
            'schoolId'          => $schoolId,
            'sourceOpen'        => $sourceOpen,
            'visitsPending'     => $visitsPending,
            'reportCounts'      => $reportCounts,
            'groups'            => $groups,
            'schoolNames'       => $schoolNames,
            'teachers'          => $teachers,
            'schoolOptions'     => $schoolOptions,
            'categories'        => HeadUnavailabilityReport::REPORT_CATEGORIES,
            'schoolSupervisors' => $schoolSupervisors,
            'visitRequests'     => $visitRequests,
        ]);
    }

    /** The "Surprise Visits" tab: new request form + the requests sent so far. */
    private function visitsTab(Request $request, array $sourceOpen, int $visitsPending)
    {
        $requests = SurpriseVisitRequest::with(['partnerSchool', 'supervisor', 'report', 'observations'])
            ->latest()
            ->limit(100)
            ->get();

        // Only schools that have an assigned supervisor can receive a request.
        $supervisorsBySchool = Deployment::open()
            ->whereNotNull('supervisor_id')
            ->with('supervisor')
            ->get()
            ->filter(fn ($d) => $d->supervisor)
            ->groupBy('partner_school_id');

        $schools = PartnerSchool::orderBy('school_name')
            ->whereIn('id', $supervisorsBySchool->keys())
            ->get(['id', 'school_name'])
            ->map(fn ($s) => [
                'id'          => (string) $s->id,
                'name'        => $s->school_name,
                'supervisors' => $supervisorsBySchool[$s->id]
                    ->unique('supervisor_id')
                    ->map(fn ($d) => ['id' => (string) $d->supervisor_id, 'name' => $d->supervisor->full_name])
                    ->sortBy('name')
                    ->values()
                    ->all(),
            ])
            ->values();

        $selectedSchool = (string) $request->query('school', '');
        if (! $schools->contains('id', $selectedSchool)) {
            $selectedSchool = '';
        }

        return view('coordinator.reports.index', [
            'source'            => 'visits',
            'status'            => 'review',
            'category'          => '',
            'schoolId'          => 0,
            'sourceOpen'        => $sourceOpen,
            'visitsPending'     => $visitsPending,
            'reportCounts'      => ['review' => 0, 'reviewed' => 0, 'resolved' => 0, 'all' => 0],
            'groups'            => collect(),
            'schoolNames'       => collect(),
            'teachers'          => collect(),
            'schoolOptions'     => collect(),
            'categories'        => HeadUnavailabilityReport::REPORT_CATEGORIES,
            'schoolSupervisors' => [],
            'visitRequests'     => collect(),
            'requests'          => $requests,
            'schools'           => $schools,
            'selectedSchool'    => $selectedSchool,
        ]);
    }

    /** Runs $apply on the locked row. Resolved reports are final. */
    private function change(HeadUnavailabilityReport $report, \Closure $apply, string $ok)
    {
        if ($report->category === HeadUnavailabilityReport::CATEGORY_HEAD_UNAVAILABLE) {
            return back()->with('error', 'Head unavailable reports are handled on the Student Heads page.');
        }

        $done = DB::transaction(function () use ($report, $apply) {
            $fresh = HeadUnavailabilityReport::lockForUpdate()->findOrFail($report->id);

            if ($fresh->status === HeadUnavailabilityReport::STATUS_RESOLVED) {
                return false;
            }

            $apply($fresh, optional(auth()->user()->coordinator)->id);

            return true;
        });

        return $done
            ? back()->with('success', $ok)
            : back()->with('error', 'This report is already resolved.');
    }

    private function resolveFields($report, ?int $coordinatorId): array
    {
        return [
            'status'          => HeadUnavailabilityReport::STATUS_RESOLVED,
            'resolved_by'     => $coordinatorId,
            'resolved_at'     => now(),
            'acknowledged_at' => $report->acknowledged_at ?? now(),
        ];
    }

    public function acknowledge(HeadUnavailabilityReport $report)
    {
        return $this->change($report, function ($fresh) {
            $fresh->update([
                'status'          => HeadUnavailabilityReport::STATUS_ACKNOWLEDGED,
                'acknowledged_at' => $fresh->acknowledged_at ?? now(),
            ]);
        }, 'Report marked as reviewed.');
    }

    public function reply(Request $request, HeadUnavailabilityReport $report)
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:2', 'max:500'],
        ], [
            'note.required' => 'Write a reply first.',
        ]);

        $resolve = $request->boolean('resolve');

        return $this->change($report, function ($fresh, $coordinatorId) use ($data, $resolve) {
            $fresh->update([
                'coordinator_note' => trim($data['note']),
                'status'           => HeadUnavailabilityReport::STATUS_ACKNOWLEDGED,
                'acknowledged_at'  => $fresh->acknowledged_at ?? now(),
            ]);

            if ($resolve) {
                $fresh->update($this->resolveFields($fresh, $coordinatorId));
            }

            // Tell the sender (Cooperating Teacher or Student Head)
            if ($fresh->reporter_type === HeadUnavailabilityReport::REPORTER_TEACHER) {
                $recipient = $fresh->teacher?->user;
                $url       = route('teacher.reports.show', $fresh);
            } else {
                $recipient = $fresh->reporter?->user;
                $url       = route('student.head.reports.show', $fresh);
            }

            $recipient?->notify(new ReportReplied($fresh, $url));
        }, $resolve ? 'Reply sent and report resolved.' : 'Reply sent.');
    }

    public function resolve(HeadUnavailabilityReport $report)
    {
        return $this->change($report, function ($fresh, $coordinatorId) {
            $fresh->update($this->resolveFields($fresh, $coordinatorId));
        }, 'Report resolved.');
    }

    /** Private attachment photo or video. */
    public function attachment(HeadUnavailabilityReport $report)
    {
        abort_unless($report->has_attachment && Storage::disk('local')->exists($report->attachment_path), 404);

        return Storage::disk('local')->response($report->attachment_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}