<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\HeadUnavailabilityReport;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\StudentHeadAssignment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudentHeadController extends Controller
{
    /**
     * Only students accepted after the initial requirements (Field Study or
     * Internship), not finished with that stage, and deployed (approved) at a
     * partner school can be Student Head. Pass $schoolId to limit to one school.
     */
    private function eligibleQuery(?int $schoolId = null)
    {
        return Student::query()
            ->whereNull('archived_at')
            ->whereNotNull('program')->where('program', '!=', '')
            ->whereNotNull('block')->where('block', '!=', '')
            ->where(function ($q) {
                $q->where(fn ($fs) => $fs->where('field_study_status', 'accepted')
                        ->whereNull('field_study_completed_at'))
                  ->orWhere(fn ($in) => $in->where('internship_status', 'accepted')
                        ->whereNull('internship_completed_at'));
            })
            ->whereHas('deployments', fn ($d) => $d
                ->deployed()
                ->whereNull('completed_at')
                ->when($schoolId, fn ($x) => $x->where('partner_school_id', $schoolId)));
    }

    /**
     * ?status=review|reviewed|resolved|all  &category=...  (the reports section)
     */
    public function index(Request $request)
    {
        StudentHeadAssignment::reconcile();
        StudentHeadAssignment::expireTemporary();

        $students = $this->eligibleQuery()
            ->with(['deployments' => fn ($d) => $d->deployed()->whereNull('completed_at')->orderByDesc('id')])
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'student_number', 'program', 'block']);

        $students->each(fn ($s) => $s->setAttribute(
            'school_id',
            optional($s->deployments->first())->partner_school_id
        ));

        $students = $students->filter(fn ($s) => $s->school_id)->values();

        $assignments = StudentHeadAssignment::with('student')
            ->whereIn('status', [StudentHeadAssignment::ACTIVE, StudentHeadAssignment::SUSPENDED])
            ->whereNotNull('partner_school_id')
            ->get();

        // Heads ended automatically (moved school): the coordinator must assign again.
        $flagged = StudentHeadAssignment::with('student')
            ->where('status', StudentHeadAssignment::ENDED)
            ->whereNotNull('flagged_at')
            ->whereNull('flag_cleared_at')
            ->whereNotNull('partner_school_id')
            ->latest('flagged_at')
            ->get();

        // Open "head unavailable" reports: they mark the slots
        $reports = HeadUnavailabilityReport::with('reporter')
            ->headUnavailable()->open()
            ->whereNotNull('partner_school_id')
            ->latest()->get();
            
        $schools = PartnerSchool::withTrashed()->get(['id', 'school_name', 'school_type'])->keyBy('id');
        $activeHeadIds = $assignments->where('status', StudentHeadAssignment::ACTIVE)->pluck('student_id');

        $key = fn ($school, $program, $block) => $school . '|' . $program . '|' . $block;

        // Only schools that have eligible students are listed.
        $keys = $students
            ->map(fn ($s) => $key($s->school_id, $s->program, $s->block))
            ->unique()
            ->values();

        $slots = $keys->map(function ($k) use ($students, $assignments, $flagged, $reports, $activeHeadIds) {
            [$schoolId, $program, $block] = explode('|', $k, 3);
            $schoolId = (int) $schoolId;

            $inSlot = fn ($row) => (int) $row->partner_school_id === $schoolId
                && $row->program === $program
                && (string) $row->block === $block;

            $inBlock = $students->filter(fn ($s) => (int) $s->school_id === $schoolId
                && $s->program === $program
                && (string) $s->block === $block);

            $active = $assignments->first(fn ($a) => $inSlot($a) && $a->status === StudentHeadAssignment::ACTIVE);

            return [
                'school_id'  => $schoolId,
                'program'    => $program,
                'block'      => $block,
                'students'   => $inBlock->count(),
                'candidates' => $inBlock->reject(fn ($s) => $activeHeadIds->contains($s->id))->values(),
                'active'     => $active,
                'suspended'  => $assignments->first(fn ($a) => $inSlot($a) && $a->status === StudentHeadAssignment::SUSPENDED),
                'reports'    => $reports->filter($inSlot)->values(),
                'flagged'    => $active ? collect() : $flagged->filter($inSlot)->values(),
            ];
        });

        // School type -> schools -> slots (program + block)
        $knownTypes = PartnerSchool::TYPES;

        $schoolRows = $slots->groupBy('school_id')->map(function ($rows, $schoolId) use ($schools) {
            $school = $schools[$schoolId] ?? null;
            $type   = $school && in_array($school->school_type, PartnerSchool::TYPES, true)
                ? $school->school_type
                : 'Other';

            $rows = $rows->sort(fn ($a, $b) => strcmp($a['program'], $b['program'])
                ?: strnatcmp($a['block'], $b['block']))->values();

            return [
                'id'        => (int) $schoolId,
                'name'      => $school->school_name ?? 'Unknown school',
                'type'      => $type,
                'slots'     => $rows,
                'total'     => $rows->count(),
                'with_head' => $rows->filter(fn ($r) => $r['active'])->count(),
                'attention' => $rows->sum(fn ($r) => $r['reports']->count() + $r['flagged']->count()),
            ];
        })->sortBy(fn ($s) => mb_strtolower($s['name']))->values();

        $byType = $schoolRows->groupBy('type');

        $typeSections = collect(array_merge($knownTypes, ['Other']))
            ->map(fn ($t) => ['type' => $t, 'schools' => ($byType[$t] ?? collect())->values()])
            ->filter(fn ($sec) => $sec['schools']->isNotEmpty())
            ->values();

               // For the live search (names only)
        $searchIndex = $typeSections->mapWithKeys(fn ($sec) => [
            $sec['type'] => $sec['schools']->map(fn ($s) => [
                'id'   => $s['id'],
                'name' => mb_strtolower($s['name']),
            ])->all(),
        ]);

        $recorded = DailyLog::with(['student', 'recorder'])
            ->where('recorded_by_head', true)
            ->whereDate('date', '>=', Carbon::now('Asia/Manila')->subDays(30)->toDateString())
            ->latest('id')
            ->limit(30)
            ->get();

        return view('coordinator.student-heads.index', [
            'typeSections' => $typeSections,
            'searchIndex'  => $searchIndex,
            'recorded'     => $recorded,
            'today'        => Carbon::now('Asia/Manila')->toDateString(),
        ]);
    }

    /** Separate page: current Student Heads grouped by program (block + partner school inside). */
    public function list()
    {
        StudentHeadAssignment::reconcile();
        StudentHeadAssignment::expireTemporary();

        $schoolNames = PartnerSchool::withTrashed()->pluck('school_name', 'id');

        $headList = StudentHeadAssignment::with('student')
            ->active()
            ->whereNotNull('partner_school_id')
            ->get()
            ->map(fn ($a) => [
                'program'        => $a->program,
                'block'          => (string) $a->block,
                'school'         => $schoolNames[$a->partner_school_id] ?? 'Unknown school',
                'student'        => $a->student?->full_name ?? 'Unknown',
                'student_number' => $a->student?->student_number,
                'temporary'      => $a->is_temporary,
                'ends_at'        => $a->ends_at?->format('M j, Y'),
            ])
            ->sort(fn ($a, $b) => strcmp($a['program'], $b['program'])
                ?: strnatcmp($a['block'], $b['block'])
                ?: strcmp($a['school'], $b['school']))
            ->groupBy('program');

        return view('coordinator.student-heads.list', [
            'headList' => $headList,
            'total'    => $headList->flatten(1)->count(),
        ]);
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'partner_school_id' => ['required', 'integer', 'exists:partner_schools,id'],
            'program'           => ['required', 'string', 'max:255'],
            'block'             => ['required', 'string', 'max:20'],
            'student_id'        => ['required', 'integer'],
            'type'              => ['required', Rule::in([StudentHeadAssignment::PERMANENT, StudentHeadAssignment::TEMPORARY])],
            'ends_at'           => ['nullable', 'required_if:type,temporary', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'ends_at.required_if' => 'Choose the date a temporary Student Head serves until.',
        ]);

        $schoolId = (int) $data['partner_school_id'];

        $student = $this->eligibleQuery($schoolId)->find($data['student_id']);

        if (! $student) {
            return back()->with('error', 'Only students accepted after their initial requirements and deployed at this school can be Student Head.');
        }

        if ($student->program !== $data['program'] || (string) $student->block !== $data['block']) {
            return back()->with('error', 'The Student Head must belong to the same program and block.');
        }

        if (StudentHeadAssignment::active()->where('student_id', $student->id)->exists()) {
            return back()->with('error', "{$student->full_name} is already a Student Head.");
        }

        $coordinatorId = optional(auth()->user()->coordinator)->id;
        $temporary     = $data['type'] === StudentHeadAssignment::TEMPORARY;

        DB::transaction(function () use ($data, $schoolId, $student, $coordinatorId, $temporary) {
            $slot = fn () => StudentHeadAssignment::forSlot($schoolId, $data['program'], $data['block']);

            $current  = $slot()->where('status', StudentHeadAssignment::ACTIVE)->lockForUpdate()->first();
            $replaces = null;

            if (! $temporary) {
                // A permanent head replaces everything for this school + block.
                $slot()->whereIn('status', [StudentHeadAssignment::ACTIVE, StudentHeadAssignment::SUSPENDED])
                    ->update([
                        'status'     => StudentHeadAssignment::ENDED,
                        'ended_at'   => now(),
                        'end_reason' => StudentHeadAssignment::END_REPLACED,
                    ]);
            } elseif ($current) {
                if ($current->type === StudentHeadAssignment::TEMPORARY) {
                    $replaces = $current->replaces_assignment_id;
                    $current->update([
                        'status'     => StudentHeadAssignment::ENDED,
                        'ended_at'   => now(),
                        'end_reason' => StudentHeadAssignment::END_REPLACED,
                    ]);
                } else {
                    $current->update(['status' => StudentHeadAssignment::SUSPENDED]);
                    $replaces = $current->id;
                }
            }

            $new = StudentHeadAssignment::create([
                'student_id'             => $student->id,
                'partner_school_id'      => $schoolId,
                'program'                => $data['program'],
                'block'                  => $data['block'],
                'type'                   => $data['type'],
                'ends_at'                => $temporary ? $data['ends_at'] : null,
                'status'                 => StudentHeadAssignment::ACTIVE,
                'replaces_assignment_id' => $replaces,
                'assigned_by'            => $coordinatorId,
            ]);

            // "Assign again" flags for this slot are done.
            $slot()->where('status', StudentHeadAssignment::ENDED)
                ->whereNotNull('flagged_at')->whereNull('flag_cleared_at')
                ->update(['flag_cleared_at' => now()]);

            HeadUnavailabilityReport::headUnavailable()->open()
                ->forSlot($schoolId, $data['program'], $data['block'])
                ->update([
                    'status'        => 'resolved',
                    'resolved_by'   => $coordinatorId,
                    'assignment_id' => $new->id,
                    'resolved_at'   => now(),
                ]);
        });

        $where = optional(PartnerSchool::withTrashed()->find($schoolId))->school_name;

        return back()->with('success', $temporary
            ? "{$student->full_name} is Student Head of Block {$data['block']} at {$where} until " . Carbon::parse($data['ends_at'])->format('M j, Y') . '.'
            : "{$student->full_name} is now Student Head of Block {$data['block']} at {$where}.");
    }

    /** Ends the current head. A suspended original head gets the role back. */
    public function end(StudentHeadAssignment $assignment)
    {
        if ($assignment->status !== StudentHeadAssignment::ACTIVE) {
            return back()->with('error', 'This assignment is not active.');
        }

        DB::transaction(function () use ($assignment) {
            $assignment->update([
                'status'     => StudentHeadAssignment::ENDED,
                'ended_at'   => now(),
                'end_reason' => StudentHeadAssignment::END_REMOVED,
            ]);

            $original = $assignment->replaces;

            if ($original && $original->status === StudentHeadAssignment::SUSPENDED) {
                $original->update(['status' => StudentHeadAssignment::ACTIVE]);
            }
        });

        return back()->with('success', 'Student Head removed.');
    }

    /** Hide the "assign a new head" warning without assigning anyone. */
    public function dismissFlag(StudentHeadAssignment $assignment)
    {
        $assignment->update(['flag_cleared_at' => now()]);

        return back()->with('success', 'Notice dismissed.');
    }

    /** Close a "head unavailable" report without assigning anyone (for example, the head is back). */
    public function dismissReport(HeadUnavailabilityReport $report)
    {
        if ($report->status !== 'open' || $report->category !== HeadUnavailabilityReport::CATEGORY_HEAD_UNAVAILABLE) {
            return back()->with('error', 'This report is already closed.');
        }

        $report->update([
            'status'      => 'resolved',
            'resolved_by' => optional(auth()->user()->coordinator)->id,
            'resolved_at' => now(),
        ]);

        return back()->with('success', 'Report closed.');
    }

    /** Private photo of an entry a Student Head recorded for a student. */
    public function photo(DailyLog $log)
    {
        abort_unless($log->has_photo && Storage::disk('local')->exists($log->photo_path), 404);

        return Storage::disk('local')->response($log->photo_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}