<?php

namespace App\Http\Controllers\Coordinator;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\FieldStudyFormSchedule;
use App\Models\PartnerSchool;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PartnerSchoolController extends Controller
{
    public function index(Request $request)
    {
        // Only deployed students occupy a slot.
        $query = PartnerSchool::withCount([
            'deployments as occupied_slots' => fn ($q) => $q->where('status', 'deployed'),
        ]);

        switch ($request->get('sort', 'newest')) {
            case 'oldest':
                $query->orderBy('created_at', 'asc');
                break;

            case 'alphabetical':
                $query->orderBy('school_name', 'asc');
                break;

            default:
                $query->orderBy('created_at', 'desc');
                break;
        }

        $partnerSchools = $query->get();

        $totalPartnerSchools = $partnerSchools->count();

        $expiredMoaCount = $partnerSchools
            ->filter(fn ($school) => $school->moa_status_display === 'expired')
            ->count();

        $fullSlotsCount = $partnerSchools
            ->filter(fn ($school) => $school->isFull())
            ->count();

        $schoolTypes = collect(PartnerSchool::TYPES);

        return view('coordinator.partner-schools.index', compact(
            'partnerSchools',
            'totalPartnerSchools',
            'expiredMoaCount',
            'fullSlotsCount',
            'schoolTypes'
        ));
    }

    /** School profile with its students, supervisors and deployments. */
    public function show(PartnerSchool $partnerSchool)
    {
        $partnerSchool->load('cooperatingTeacher.user');

        $active = Deployment::with(['student', 'supervisor'])
            ->deployed()
            ->whereNull('completed_at')
            ->where('partner_school_id', $partnerSchool->id)
            ->get();

        $assignedStudents = $active->pluck('student')->filter()
            ->unique('id')->sortBy('last_name')->values();

        $assignedSupervisors = $active->pluck('supervisor')->filter()
            ->unique('id')->sortBy('last_name')->values();

        $recentDeployments = Deployment::with(['student', 'supervisor'])
            ->where('partner_school_id', $partnerSchool->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('coordinator.partner-schools.show', compact(
            'partnerSchool',
            'assignedStudents',
            'assignedSupervisors',
            'recentDeployments'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Transfer students to another school
    |--------------------------------------------------------------------------
    */

    /** GET /coordinator/partner-schools/{partnerSchool}/transfer */
    public function transferForm(Request $request, PartnerSchool $partnerSchool)
    {
        // Coming from "lower the slots": the students who no longer fit are ticked for the coordinator.
        $reduceTo = $request->filled('reduce_to') && ctype_digit((string) $request->query('reduce_to'))
            ? (int) $request->query('reduce_to')
            : null;

        $deployments = Deployment::with(['student', 'supervisor'])
            ->open()
            ->where('partner_school_id', $partnerSchool->id)
            ->get()
            ->filter(fn ($d) => $d->student)
            ->sortBy(fn ($d) => $d->student->last_name . ' ' . $d->student->first_name)
            ->values();

        $targets = PartnerSchool::withCount([
                'deployments as occupied_slots' => fn ($q) => $q->where('status', 'deployed'),
            ])
            ->where('id', '!=', $partnerSchool->id)
            ->orderBy('school_name')
            ->get()
            ->map(function ($s) {
                $validMoa  = $s->hasValidMoa();
                $remaining = $s->remaining_slots;

                return [
                    'id'        => $s->id,
                    'name'      => $s->school_name,
                    'type'      => (string) $s->school_type,
                    'address'   => (string) $s->address,
                    'remaining' => $remaining,
                    'ok'        => $validMoa && $remaining > 0,
                    'reason'    => ! $validMoa ? 'MOA not valid' : ($remaining <= 0 ? 'Full' : null),
                ];
            })
            ->sortBy([['ok', 'desc'], ['remaining', 'desc'], ['name', 'asc']])
            ->values();

        $affectedIds = $reduceTo !== null
            ? $partnerSchool->affectedDeployments($reduceTo)->pluck('id')->map(fn ($id) => (string) $id)->values()->all()
            : [];

        if ($reduceTo !== null && $affectedIds === []) {
            $reduceTo = null;
        }

        return view('coordinator.partner-schools.transfer', compact('partnerSchool', 'deployments', 'targets', 'reduceTo', 'affectedIds'));
    }

    /** POST /coordinator/partner-schools/{partnerSchool}/transfer */
    public function transfer(Request $request, PartnerSchool $partnerSchool)
    {
        $data = $request->validate([
            'target_school_id' => [
                'required', 'integer',
                Rule::exists('partner_schools', 'id')->whereNull('deleted_at'),
                Rule::notIn([$partnerSchool->id]),
            ],
            'deployment_ids'   => ['required', 'array', 'min:1'],
            'deployment_ids.*' => ['integer'],
            'reduce_to'        => ['nullable', 'integer', 'min:0'],
        ], [
            'target_school_id.required' => 'Choose the school to transfer the students to.',
            'target_school_id.not_in'   => 'Choose a different school than the one you are transferring from.',
            'deployment_ids.required'   => 'Select at least one student to transfer.',
            'deployment_ids.min'        => 'Select at least one student to transfer.',
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['deployment_ids'])));

        try {
            [$target, $moved] = DB::transaction(function () use ($partnerSchool, $data, $ids) {
                // Lock the target so two transfers cannot overfill it.
                $target = PartnerSchool::lockForUpdate()->findOrFail($data['target_school_id']);

                if (! $target->hasValidMoa()) {
                    throw new DomainException("{$target->school_name} does not have a valid MOA, so students cannot be transferred there.");
                }

                $deployments = Deployment::with('student')
                    ->open()
                    ->where('partner_school_id', $partnerSchool->id)
                    ->whereIn('id', $ids)
                    ->lockForUpdate()
                    ->get();

                if ($deployments->count() !== count($ids)) {
                    throw new DomainException('Some selected students are no longer at this school. Reload the page and try again.');
                }

                $occupied  = Deployment::where('partner_school_id', $target->id)->where('status', 'deployed')->count();
                $remaining = max(0, (int) $target->available_slots - $occupied);

                if ($deployments->count() > $remaining) {
                    throw new DomainException(
                        "{$target->school_name} has {$remaining} free "
                        . ($remaining === 1 ? 'slot' : 'slots')
                        . " but you selected {$deployments->count()} students."
                    );
                }

                // Keep the Field Study form available: copy the old school's date
                // when the target has none yet.
                $movesFieldStudy = $deployments->contains(fn ($d) => $d->program === 'Field Study');

                if ($movesFieldStudy && ! FieldStudyFormSchedule::where('partner_school_id', $target->id)->exists()) {
                    $schedule = FieldStudyFormSchedule::where('partner_school_id', $partnerSchool->id)->first();

                    if ($schedule) {
                        FieldStudyFormSchedule::create([
                            'partner_school_id' => $target->id,
                            'opens_on'          => $schedule->opens_on,
                            'supervisor_id'     => $schedule->supervisor_id,
                        ]);
                    }
                }

                // Only the school changes. Logs, forms and evaluations stay on the same deployment row.
                foreach ($deployments as $d) {
                    $d->update(['partner_school_id' => $target->id]);
                }

                return [$target, $deployments];
            });
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $names = $moved->map(fn ($d) => $d->student?->full_name)->filter()->implode(', ');

        ActivityLogger::log(
            'Transferred',
            'Partner Schools',
            "Transferred {$moved->count()} student(s) from {$partnerSchool->school_name} to {$target->school_name}: {$names}"
        );

        // Part of "lower the slots": once the school fits the new number, the new number is saved.
        $reducedNote = '';

        if (isset($data['reduce_to']) && $data['reduce_to'] !== null) {
            $newSlots = (int) $data['reduce_to'];

            if ($partnerSchool->fresh()->deployedCount() <= $newSlots) {
                $partnerSchool->update(['available_slots' => $newSlots]);

                ActivityLogger::log('Updated', 'Partner Schools', "Lowered the slots of {$partnerSchool->school_name} to {$newSlots}.");

                $reducedNote = " The slots of {$partnerSchool->school_name} are now {$newSlots}.";
            } else {
                $reducedNote = " {$partnerSchool->school_name} still has more students than {$newSlots} slots, so its slots were not lowered yet.";
            }
        }

        $stillOpen = $partnerSchool->deployments()->open()->count();

        if ($stillOpen === 0) {
            return redirect()
                ->route('coordinator.partner-schools.index')
                ->with('success', "{$moved->count()} student(s) moved to {$target->school_name}. {$partnerSchool->school_name} has no students left and can now be deleted." . $reducedNote);
        }

        $stillOver = isset($data['reduce_to']) && $data['reduce_to'] !== null
            && $partnerSchool->fresh()->deployedCount() > (int) $data['reduce_to'];

        return redirect()
            ->route('coordinator.partner-schools.transfer', ['partnerSchool' => $partnerSchool] + ($stillOver ? ['reduce_to' => (int) $data['reduce_to']] : []))
            ->with('success', "{$moved->count()} student(s) moved to {$target->school_name}. {$stillOpen} still at {$partnerSchool->school_name}." . $reducedNote);
    }

    /*
    |--------------------------------------------------------------------------
    | Create / edit / delete
    |--------------------------------------------------------------------------
    */

    public function create()
    {
        return view('coordinator.partner-schools.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);

        $validated['moa_file'] = $request->file('moa_file')->store('moa_files', 'public');

        $school = PartnerSchool::create($validated);

        ActivityLogger::log(
            'Created',
            'Partner Schools',
            'Registered partner school: ' . $school->school_name
        );

        return redirect()
            ->route('coordinator.partner-schools.index')
            ->with('success', 'Partner school registered successfully.');
    }

    public function edit(PartnerSchool $partnerSchool)
    {
        return view('coordinator.partner-schools.edit', compact('partnerSchool'));
    }

    public function update(Request $request, PartnerSchool $partnerSchool)
    {
        $validated = $this->validated($request, $partnerSchool);

        if ($request->hasFile('moa_file')) {
            $oldFile = $partnerSchool->moa_file;

            $validated['moa_file'] = $request->file('moa_file')->store('moa_files', 'public');

            if ($oldFile) {
                Storage::disk('public')->delete($oldFile);
            }
        } else {
            unset($validated['moa_file']);
        }

        // Fewer slots than students deployed here: keep the old number for now and help the
        // coordinator move the students who no longer fit (the most recently deployed ones).
        $newSlots = (int) $validated['available_slots'];
        $deployed = $partnerSchool->deployedCount();
        $tooFew   = $newSlots < $deployed;

        if ($tooFew) {
            unset($validated['available_slots']);
        }

        $partnerSchool->update($validated);

        ActivityLogger::log(
            'Updated',
            'Partner Schools',
            'Updated partner school: ' . $partnerSchool->school_name
        );

        if ($tooFew) {
            $over = $deployed - $newSlots;

            return redirect()
                ->route('coordinator.partner-schools.transfer', ['partnerSchool' => $partnerSchool, 'reduce_to' => $newSlots])
                ->with('error', "{$partnerSchool->school_name} has {$deployed} deployed students, so it cannot drop to {$newSlots} slots yet. "
                    . "Your other changes were saved. Move the {$over} ticked " . ($over === 1 ? 'student' : 'students')
                    . " to another school and the slots will then be lowered to {$newSlots}.");
        }

        return redirect()
            ->route('coordinator.partner-schools.index')
            ->with('success', 'Partner school updated successfully.');
    }

    public function destroy(PartnerSchool $partnerSchool)
    {
        $open = $partnerSchool->deployments()->open()->count();

        if ($open > 0) {
            return redirect()
                ->route('coordinator.partner-schools.index')
                ->with('error', "{$partnerSchool->school_name} still has {$open} active or pending "
                    . ($open === 1 ? 'student' : 'students')
                    . '. Use "Transfer" to move them to another school first, then delete this school.');
        }

        ActivityLogger::log(
            'Deleted',
            'Partner Schools',
            'Deleted partner school: ' . $partnerSchool->school_name
        );

        $partnerSchool->delete();

        return redirect()
            ->route('coordinator.partner-schools.index')
            ->with('success', 'Partner school deleted successfully.');
    }

    /*
    |--------------------------------------------------------------------------
    | Shared by store() and update()
    |--------------------------------------------------------------------------
    */

    /**
     * The MOA PDF is required. When editing, it is only required if the
     * school has no file on record yet.
     */
    private function validated(Request $request, ?PartnerSchool $school = null): array
    {
        $needsFile = $school === null || empty($school->moa_file);

        // Clean the division: collapse extra spaces and trim.
        $division = $request->input('moa_division');
        $request->merge([
            'moa_division' => is_string($division)
                ? trim(preg_replace('/\s+/', ' ', $division))
                : null,
        ]);

        $validated = $request->validate([
            'school_name'       => ['required', 'string', 'max:255'],
            'school_type'       => ['required', Rule::in(PartnerSchool::TYPES)],

            // Filled in by the map
            'address'           => ['required', 'string', 'max:500'],
            'latitude'          => ['required', 'numeric', 'between:-90,90'],
            'longitude'         => ['required', 'numeric', 'between:-180,180'],
            'radius_meters'     => ['required', 'integer', 'min:10', 'max:1000'],

            'principal_name'    => ['required', 'string', 'max:255'],
            'contact_number'    => ['nullable', 'string', 'max:20'],
            'email'             => [
                'nullable', 'email', 'max:255',
                Rule::unique('partner_schools', 'email')->ignore($school?->id),
            ],

            'available_slots'   => ['required', 'integer', 'min:0'],

            // MOA: file, both dates and the division are required
            'moa_started_at'    => ['required', 'date'],
            'moa_expires_at'    => ['required', 'date', 'after_or_equal:moa_started_at'],
            'moa_division'      => ['required', 'string', 'max:255'],
            'moa_file'          => [$needsFile ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'school_type.in'          => 'Choose Private School, Elementary School or Secondary School.',
            'principal_name.required' => 'The principal name is required.',
            'latitude.required'       => 'Pick the school location on the map.',
            'longitude.required'      => 'Pick the school location on the map.',
            'address.required'        => 'The address is required. Search or click the map to fill it in.',
            'moa_started_at.required' => 'The MOA start date is required.',
            'moa_expires_at.required' => 'The MOA expiration date is required.',
            'moa_division.required'   => 'The Division is required.',
            'moa_division.max'        => 'The Division may not be longer than 255 characters.',
            'moa_file.required'       => 'Upload the signed MOA as a PDF.',
        ]);

        $validated['moa_started_at'] = Carbon::parse($validated['moa_started_at'])->toDateString();
        $validated['moa_expires_at'] = Carbon::parse($validated['moa_expires_at'])->toDateString();
        $validated['moa_status']     = 'active';

        return $validated;
    }
}