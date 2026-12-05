<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Supervisor\Concerns\PicksDeployedStudents;
use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use App\Models\SurpriseVisitRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Observation page = VISITS only:
 *  - Field Study (Visit)
 *  - Internship (Visit)  (scheduled by the supervisor or from a coordinator request)
 *
 * The main list shows upcoming and overdue visits. Completed and cancelled
 * visits are in History. The Internship Final Observation is scheduled and
 * managed on the Evaluation page (FinalObservationController).
 */
class ObservationScheduleController extends Controller
{
    use PicksDeployedStudents;

    private function authorizeOwner(Supervisor $supervisor, ObservationSchedule $observation): void
    {
        abort_unless($observation->supervisor_id === $supervisor->id, 403);
    }

    /** Final observations are handled on the Evaluation page. */
    private function redirectFinal(ObservationSchedule $observation)
    {
        return $observation->is_internship
            ? redirect()->route('supervisor.evaluations.index')
                ->with('info', 'The Final Observation is managed on the Evaluation page.')
            : null;
    }

    /** ?program= Field Study | Internship  (tabs: All / Field Study Visit / Internship Visit) */
    private function programFilter(Request $request): ?string
    {
        $program = $request->query('program');

        return in_array($program, [ObservationSchedule::PROGRAM_FIELD_STUDY, ObservationSchedule::PROGRAM_INTERNSHIP], true)
            ? $program
            : null;
    }

    /** Upcoming and overdue visits (status scheduled). Soonest first. */
    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $program    = $this->programFilter($request);

        $observations = $supervisor->observationSchedules()
            ->with(['student', 'deployment.partnerSchool'])
            ->visits()
            ->scheduled()
            ->when($program === ObservationSchedule::PROGRAM_FIELD_STUDY, fn ($q) => $q->fieldStudy())
            ->when($program === ObservationSchedule::PROGRAM_INTERNSHIP, fn ($q) => $q->internshipVisits())
            ->orderBy('observation_date')
            ->orderBy('observation_time')
            ->paginate(10)
            ->withQueryString();

        return view('supervisor.observations.index', compact('observations', 'program'));
    }

    /**
     * Completed and cancelled visits (Field Study and Internship) with their notes.
     * The page filters by type and sorts newest / oldest in the browser.
     * Route must be declared BEFORE /observations/{observation}.
     */
    public function history(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $visits = $supervisor->observationSchedules()
            ->with(['student', 'deployment.partnerSchool'])
            ->visits()
            ->closed()
            ->orderByRaw('COALESCE(completed_at, updated_at) DESC')
            ->get();

        return view('supervisor.observations.history', compact('visits'));
    }

    /** ?surprise=ID opens the form for a coordinator's visit request. */
    public function create(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $surpriseRequest = null;

        if ($request->filled('surprise')) {
            $surpriseRequest = SurpriseVisitRequest::with('partnerSchool')
                ->where('supervisor_id', $supervisor->id)
                ->open()
                ->find($request->query('surprise'));

            if (! $surpriseRequest) {
                return redirect()
                    ->route('supervisor.surprise-visits.index')
                    ->with('error', 'That visit request is no longer open.');
            }
        }

        return view('supervisor.observations.create', [
            'students'        => $this->studentOptions($supervisor),
            'surpriseRequest' => $surpriseRequest,
            'mode'            => 'visit',
        ]);
    }

    /**
     * Schedule visits per Stage + Partner School + Program + Block.
     * One row per checked student. Visits are never graded.
     */
    public function store(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $validated = $request->validate([
            'stage'                     => ['required', Rule::in([
                ObservationSchedule::PROGRAM_FIELD_STUDY,
                ObservationSchedule::PROGRAM_INTERNSHIP,
            ])],
            'partner_school_id'         => ['required', 'integer'],
            'major'                     => ['required', 'string', 'max:255'],
            'block'                     => ['required', 'string', 'max:50'],
            'student_ids'               => ['required', 'array', 'min:1'],
            'student_ids.*'             => ['integer'],
            'surprise_visit_request_id' => ['nullable', 'integer'],
            'observation_date'          => ['required', 'date', 'after_or_equal:today'],
            'observation_time'          => ['nullable', 'date_format:H:i'],
            'remarks'                   => ['nullable', 'string', 'max:2000'],
        ], [
            'partner_school_id.required' => 'Select a partner school.',
            'major.required'             => 'Select a program.',
            'block.required'             => 'Select a block.',
            'student_ids.required'       => 'Select at least one student.',
            'student_ids.min'            => 'Select at least one student.',
        ]);

        $stage    = $validated['stage'];
        $schoolId = (int) $validated['partner_school_id'];

        // A coordinator request must belong to this supervisor, be open, and match the school.
        $surpriseRequest = null;

        if (! empty($validated['surprise_visit_request_id'])) {
            $surpriseRequest = SurpriseVisitRequest::where('supervisor_id', $supervisor->id)
                ->open()
                ->find($validated['surprise_visit_request_id']);

            if (! $surpriseRequest) {
                return back()->withInput()->withErrors([
                    'student_ids' => 'This visit request is no longer open.',
                ]);
            }

            if ((int) $surpriseRequest->partner_school_id !== $schoolId) {
                return back()->withInput()->withErrors([
                    'partner_school_id' => 'This request is for a different partner school.',
                ]);
            }
        }

        $deployments = $this->pickedDeployments(
            $supervisor, $stage, $schoolId, $validated['major'], $validated['block'], $validated['student_ids']
        );

        if ($deployments->isEmpty()) {
            return back()->withInput()->withErrors([
                'student_ids' => 'None of the selected students match this stage, partner school, program and block.',
            ]);
        }

        $created = 0;

        DB::transaction(function () use ($deployments, $supervisor, $stage, $validated, $surpriseRequest, &$created) {
            foreach ($deployments as $deployment) {
                $student = $deployment->student;

                ObservationSchedule::create([
                    'student_id'                => $student->id,
                    'supervisor_id'             => $supervisor->id,
                    'deployment_id'             => $deployment->id,
                    'program'                   => $stage,
                    // Internship visits are stored with is_surprise = true (never the graded final observation).
                    'is_surprise'               => $stage === ObservationSchedule::PROGRAM_INTERNSHIP || $surpriseRequest !== null,
                    'surprise_visit_request_id' => $surpriseRequest?->id,
                    'block'                     => $student->block,
                    'observation_date'          => $validated['observation_date'],
                    'observation_time'          => $validated['observation_time'] ?? null,
                    'venue'                     => $deployment->partnerSchool?->school_name ?? 'Cooperating school',
                    'remarks'                   => $validated['remarks'] ?? null,
                    'status'                    => ObservationSchedule::STATUS_SCHEDULED,
                ]);

                $created++;
            }
        });

        $surpriseRequest?->syncStatus();

        return redirect()
            ->route('supervisor.observations.index')
            ->with('success', $created . ' ' . ($created === 1 ? 'visit' : 'visits') . ' scheduled successfully.');
    }

    public function show(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($r = $this->redirectFinal($observation)) {
            return $r;
        }

        $observation->load(['student', 'deployment.partnerSchool', 'supervisor']);

        return view('supervisor.observations.show', compact('observation'));
    }

    public function edit(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($r = $this->redirectFinal($observation)) {
            return $r;
        }

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return redirect()
                ->route('supervisor.observations.show', $observation)
                ->with('error', 'Only scheduled visits can be edited.');
        }

        $observation->load(['student', 'deployment.partnerSchool']);

        return view('supervisor.observations.edit', [
            'observation' => $observation,
            'formAction'  => route('supervisor.observations.update', $observation),
            'backUrl'     => route('supervisor.observations.show', $observation),
            'isFinal'     => false,
        ]);
    }

    public function update(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($r = $this->redirectFinal($observation)) {
            return $r;
        }

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return redirect()
                ->route('supervisor.observations.show', $observation)
                ->with('error', 'Only scheduled visits can be edited.');
        }

        $validated = $request->validate([
            'observation_date' => ['required', 'date'],
            'observation_time' => ['nullable', 'date_format:H:i'],
            'remarks'          => ['nullable', 'string', 'max:2000'],
        ]);

        // Student, program, block and venue are fixed once scheduled.
        $observation->update($validated);

        return redirect()
            ->route('supervisor.observations.show', $observation)
            ->with('success', 'Visit updated successfully.');
    }

    /** Mark a visit as completed (optional note). It moves to History. */
    public function complete(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($r = $this->redirectFinal($observation)) {
            return $r;
        }

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return back()->with('error', 'This visit is no longer scheduled.');
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $observation->update([
            'status'       => ObservationSchedule::STATUS_COMPLETED,
            'completed_at' => now(),
            'note'         => $validated['note'] ?? null,
        ]);

        $observation->surpriseVisitRequest?->syncStatus();

        return redirect()
            ->route('supervisor.observations.index')
            ->with('success', 'Visit completed and moved to History.');
    }

    /** Cancel a visit. It moves to History. */
    public function cancel(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);
        $this->authorizeOwner($supervisor, $observation);

        if ($r = $this->redirectFinal($observation)) {
            return $r;
        }

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return back()->with('error', 'This visit can no longer be cancelled.');
        }

        $observation->update(['status' => ObservationSchedule::STATUS_CANCELLED]);

        $observation->surpriseVisitRequest?->syncStatus();

        return redirect()
            ->route('supervisor.observations.index')
            ->with('success', 'Visit cancelled and moved to History.');
    }
}
