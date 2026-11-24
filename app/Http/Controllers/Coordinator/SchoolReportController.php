<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\HeadUnavailabilityReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\CooperatingTeacher;
use App\Models\PartnerSchool;
use App\Notifications\ReportReplied;

/**
 * The coordinator reviews CT and head reports. Acknowledging, replying or
 * resolving locks the report: the Cooperating Teacher can no longer edit or delete it.
 * "Student Head unavailable" reports are handled on the Student Heads page.
 */
class SchoolReportController extends Controller
{
    /** Runs $apply on the locked row. Resolved reports are final. */    /**
     * ?source=teacher|head  &status=review|reviewed|resolved|all  &category=...  &school=ID
     * Teacher reports are grouped by partner school + teacher.
     * Head reports are grouped by partner school + program + block.
     */
    public function index(Request $request)
    {
        $source = $request->query('source', 'teacher');
        $source = in_array($source, ['teacher', 'head'], true) ? $source : 'teacher';
        $type   = $source === 'head'
            ? HeadUnavailabilityReport::REPORTER_HEAD
            : HeadUnavailabilityReport::REPORTER_TEACHER;

        $status = $request->query('status', 'review');
        $status = in_array($status, ['review', 'reviewed', 'resolved', 'all'], true) ? $status : 'review';

        $category = (string) $request->query('category', '');
        $category = array_key_exists($category, HeadUnavailabilityReport::REPORT_CATEGORIES) ? $category : '';

        $schoolId = (int) $request->query('school', 0);

        // Open reports per source (for the two tabs)
        $openBySource = HeadUnavailabilityReport::open()
            ->whereIn('reporter_type', [HeadUnavailabilityReport::REPORTER_TEACHER, HeadUnavailabilityReport::REPORTER_HEAD])
            ->selectRaw('reporter_type, count(*) as c')
            ->groupBy('reporter_type')
            ->pluck('c', 'reporter_type');

        $sourceOpen = [
            'teacher' => (int) ($openBySource[HeadUnavailabilityReport::REPORTER_TEACHER] ?? 0),
            'head'    => (int) ($openBySource[HeadUnavailabilityReport::REPORTER_HEAD] ?? 0),
        ];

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

        return view('coordinator.reports.index', [
            'source'        => $source,
            'status'        => $status,
            'category'      => $category,
            'schoolId'      => $schoolId,
            'sourceOpen'    => $sourceOpen,
            'reportCounts'  => $reportCounts,
            'groups'        => $groups,
            'schoolNames'   => $schoolNames,
            'teachers'      => $teachers,
            'schoolOptions' => $schoolOptions,
            'categories'    => HeadUnavailabilityReport::REPORT_CATEGORIES,
        ]);
    }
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