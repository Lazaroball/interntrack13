<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ObservationScheduleController extends Controller
{
    /** Picker value for "All programs" / "All blocks". */
    private const ALL = '__all__';

    /** Picker value for a student with no program / no block. */
    private const NONE = '__none__';

    private function supervisor(Request $request): Supervisor
    {
        return Supervisor::where('user_id', $request->user()->id)->firstOrFail();
    }

    private function authorizeOwner(Supervisor $supervisor, ObservationSchedule $observation): void
    {
        abort_unless($observation->supervisor_id === $supervisor->id, 403);
    }

    /** Open (not completed, not cancelled) deployments of this supervisor. */
    private function openDeployments(Supervisor $supervisor)
    {
        return $supervisor->deployments()
            ->with(['student', 'partnerSchool'])
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled');
    }

    /** Student ids that already have an active Internship final observation. */
    private function internshipScheduledIds(Supervisor $supervisor): array
    {
        return $supervisor->observationSchedules()
            ->internship()
            ->notCancelled()
            ->pluck('student_id')
            ->all();
    }

    /** Program / block value as used by the picker. */
    private function pickerKey($value): string
    {
        $value = trim((string) $value);

        return $value === '' ? self::NONE : $value;
    }

    /**
     * Students for the Stage > Partner School > Program > Block picker.
     * stage = deployment program (Field Study | Internship)
     * major = student's course (BEED, BSED-ENG ...)
     */
    private function studentOptions(Supervisor $supervisor)
    {
        $scheduled = $this->internshipScheduledIds($supervisor);

        return $this->openDeployments($supervisor)
            ->get()
            ->filter(fn ($d) => $d->student)
            ->sortByDesc('id')
            ->unique(fn ($d) => $d->program . '|' . $d->student_id) // latest per stage
            ->map(fn ($d) => [
                'id'                => $d->student_id,
                'name'              => $d->student->full_name,
                'student_number'    => $d->student->student_number,
                'stage'             => $d->program,
                'school_id'         => (string) $d->partner_school_id,
                'school'            => $d->partnerSchool?->school_name ?? 'Cooperating school',
                'major'             => $this->pickerKey($d->student->program),
                'block'             => $this->pickerKey($d->student->block),
                'already_scheduled' => $d->program === ObservationSchedule::PROGRAM_INTERNSHIP
                                        && in_array($d->student_id, $scheduled, true),
            ])
            ->sortBy('name')
            ->values();
    }

    /**
     * List observations. Optional filter: ?program=Field Study|Internship
     */
    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $program = $request->query('program');
        if (! in_array($program, [ObservationSchedule::PROGRAM_FIELD_STUDY, ObservationSchedule::PROGRAM_INTERNSHIP], true)) {
            $program = null;
        }

        $observations = $supervisor->observationSchedules()
            ->with(['student', 'deployment.partnerSchool'])
            ->when($program, fn ($q) => $q->where('program', $program))
            ->latest('observation_date')
            ->latest('observation_time')
            ->paginate(10)
            ->withQueryString();

        return view('supervisor.observations.index', compact('observations', 'program'));
    }

    /**
     * Surprise visit history: completed Field Study visits with their notes.
     * Route must be declared BEFORE /observations/{observation}.
     */
    public function history(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $visits = $supervisor->observationSchedules()
            ->with(['student', 'deployment.partnerSchool'])
            ->fieldStudy()
            ->completed()
            ->latest('completed_at')
            ->get(); // all visits: the page filters them in the browser

        return view('supervisor.observations.history', compact('visits'));
    }

    public function create(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $students   = $this->studentOptions($supervisor);

        return view('supervisor.observations.create', compact('students'));
    }

    /**
     * Schedule per Stage + Partner School + Program + Block.
     * Program and Block can be "all". One observation row is created
     * for every checked student.
     */
    public function store(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $validated = $request->validate([
            'stage'             => ['required', Rule::in([
                ObservationSchedule::PROGRAM_FIELD_STUDY,
                ObservationSchedule::PROGRAM_INTERNSHIP,
            ])],
            'partner_school_id' => ['required', 'integer'],
            'major'             => ['required', 'string', 'max:255'],
            'block'             => ['required', 'string', 'max:50'],
            'student_ids'       => ['required', 'array', 'min:1'],
            'student_ids.*'     => ['integer'],
            'observation_date'  => ['required', 'date', 'after_or_equal:today'],
            'observation_time'  => [
                $request->input('stage') === ObservationSchedule::PROGRAM_INTERNSHIP ? 'required' : 'nullable',
                'date_format:H:i',
            ],
            'remarks'           => ['nullable', 'string', 'max:2000'],
        ], [
            'partner_school_id.required' => 'Select a partner school.',
            'major.required'             => 'Select a program.',
            'block.required'             => 'Select a block.',
            'student_ids.required'       => 'Select at least one student.',
            'student_ids.min'            => 'Select at least one student.',
            'observation_time.required'  => 'Observation time is required for the Internship final observation.',
        ]);

        $stage    = $validated['stage'];
        $schoolId = (int) $validated['partner_school_id'];
        $major    = $validated['major'];
        $block    = $validated['block'];

        // Only this supervisor's open deployments of the chosen stage, and
        // only students that really belong to the chosen School + Program + Block.
        $deployments = $this->openDeployments($supervisor)
            ->where('program', $stage)
            ->whereIn('student_id', $validated['student_ids'])
            ->get()
            ->filter(fn ($d) => $d->student)
            ->sortByDesc('id')
            ->unique('student_id')
            ->filter(fn ($d) => (int) $d->partner_school_id === $schoolId
                && ($major === self::ALL || $this->pickerKey($d->student->program) === $major)
                && ($block === self::ALL || $this->pickerKey($d->student->block) === $block));

        if ($deployments->isEmpty()) {
            return back()->withInput()->withErrors([
                'student_ids' => 'None of the selected students match this stage, partner school, program and block.',
            ]);
        }

        $alreadyScheduled = $stage === ObservationSchedule::PROGRAM_INTERNSHIP
            ? $this->internshipScheduledIds($supervisor)
            : [];

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($deployments, $supervisor, $stage, $validated, $alreadyScheduled, &$created, &$skipped) {
            foreach ($deployments as $deployment) {
                $student = $deployment->student;

                // Internship = ONE final observation per student.
                if (in_array($student->id, $alreadyScheduled, true)) {
                    $skipped++;
                    continue;
                }

                ObservationSchedule::create([
                    'student_id'       => $student->id,
                    'supervisor_id'    => $supervisor->id,
                    'deployment_id'    => $deployment->id,
                    'program'          => $stage,
                    'block'            => $student->block,
                    'observation_date' => $validated['observation_date'],
                    'observation_time' => $validated['observation_time'] ?? null,
                    'venue'            => $deployment->partnerSchool?->school_name ?? 'Cooperating school',
                    'remarks'          => $validated['remarks'] ?? null,
                    'status'           => ObservationSchedule::STATUS_SCHEDULED,
                ]);

                $created++;
            }
        });

        if ($created === 0) {
            return back()->withInput()->withErrors([
                'student_ids' => 'All selected students already have a final observation.',
            ]);
        }

        $label   = $stage === ObservationSchedule::PROGRAM_INTERNSHIP ? 'final observation' : 'visit';
        $message = $created . ' ' . $label . ($created === 1 ? '' : 's') . ' scheduled successfully.';
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (already scheduled).";
        }

        return redirect()
            ->route('supervisor.observations.index')
            ->with('success', $message);
    }

    public function show(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        $observation->load([
            'student',
            'deployment.partnerSchool',
            'supervisor',
            'evaluation',
        ]);

        return view('supervisor.observations.show', compact('observation'));
    }

    public function edit(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return redirect()
                ->route('supervisor.observations.show', $observation)
                ->with('error', 'Only scheduled observations can be edited.');
        }

        $observation->load(['student', 'deployment.partnerSchool']);

        // Kept for the existing view; the student can no longer be changed.
        $students = $this->studentOptions($supervisor);

        return view('supervisor.observations.edit', compact('observation', 'students'));
    }

    public function update(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return redirect()
                ->route('supervisor.observations.show', $observation)
                ->with('error', 'Only scheduled observations can be edited.');
        }

        $validated = $request->validate([
            'observation_date' => ['required', 'date'],
            'observation_time' => [
                $observation->program === ObservationSchedule::PROGRAM_INTERNSHIP ? 'required' : 'nullable',
                'date_format:H:i',
            ],
            'remarks'          => ['nullable', 'string', 'max:2000'],
        ]);

        // Student, program, block and venue are fixed once scheduled.
        $observation->update($validated);

        return redirect()
            ->route('supervisor.observations.show', $observation)
            ->with('success', 'Observation schedule updated successfully.');
    }

    /**
     * Mark as completed. For Field Study visits an optional note is
     * recorded; completed visits appear in the surprise visit history.
     */
    public function complete(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return back()->with('error', 'This observation is no longer scheduled.');
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $observation->update([
            'status'       => ObservationSchedule::STATUS_COMPLETED,
            'completed_at' => now(),
            'note'         => $validated['note'] ?? null,
        ]);

        return back()->with(
            'success',
            $observation->program === ObservationSchedule::PROGRAM_FIELD_STUDY
                ? 'Visit completed and added to your surprise visit history.'
                : 'Observation marked as completed.'
        );
    }

    public function cancel(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return back()->with('error', 'This observation can no longer be cancelled.');
        }

        $observation->update(['status' => ObservationSchedule::STATUS_CANCELLED]);

        return back()->with('success', 'Observation cancelled successfully.');
    }
}