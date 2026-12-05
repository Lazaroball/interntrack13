<?php

namespace App\Http\Controllers\Supervisor;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\EvaluationFormVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Supervisors edit the Internship evaluation form (one form shared by all supervisors).
 *
 *  - Editing always happens on a draft copy, so the form in use never changes while someone is typing.
 *  - Publishing:
 *      * the total may NOT be more than 100 points (below 100 is scaled to 100);
 *      * if no evaluation has used the current form yet, the current form is UPDATED in place
 *        (no new version is created);
 *      * if evaluations already used it, a new version is created so their grades never change.
 *  - An older published version can be made the form in use again ("Use this version")
 *    without copying it.
 *  - Published questions and points are never edited directly, only the name.
 *
 * Routes are inside the role:supervisor group, so only supervisors reach this.
 */
class EvaluationFormController extends Controller
{
    /** Highest total a form may have when it is published. */
    const MAX_TOTAL_POINTS = 100;

    public function index()
    {
        $current = EvaluationFormVersion::current()?->load('areas.criteria', 'publishedBy');
        $draft   = EvaluationFormVersion::draft()?->load('areas.criteria', 'createdBy');

        $history = EvaluationFormVersion::published()
            ->with('publishedBy')
            ->withCount('evaluations')
            ->latest('published_at')->latest('id')
            ->get();

        return view('supervisor.evaluation-form.index', compact('current', 'draft', 'history'));
    }

    /** Open the shared draft, creating it from the current form if there is none. */
    public function startDraft(Request $request)
    {
        DB::transaction(function () use ($request) {
            if (EvaluationFormVersion::where('status', EvaluationFormVersion::STATUS_DRAFT)->lockForUpdate()->exists()) {
                return;
            }

            $current = EvaluationFormVersion::current();

            $draft = $current
                ? $current->duplicateAsDraft($request->user()->id)
                : EvaluationFormVersion::create([
                    'name'       => 'Evaluation Form',
                    'status'     => EvaluationFormVersion::STATUS_DRAFT,
                    'created_by' => $request->user()->id,
                ]);

            ActivityLogger::log('create', 'Evaluation Form', "Started a draft of the evaluation form \"{$draft->name}\".", $draft);
        });

        return redirect()->route('supervisor.evaluation-form.draft');
    }

    public function editDraft()
    {
        $draft = EvaluationFormVersion::draft();

        if (! $draft) {
            return redirect()->route('supervisor.evaluation-form.index')
                ->with('info', 'There is no draft. Click "Edit form" to start one.');
        }

        $draft->load('areas.criteria');

        $current = EvaluationFormVersion::current();

        return view('supervisor.evaluation-form.edit', [
            'draft'          => $draft,
            'current'        => $current,
            'maxTotal'       => self::MAX_TOTAL_POINTS,
            // True when publishing will update the current form instead of creating a new version.
            'updatesInPlace' => $current
                && $draft->based_on_id === $current->id
                && ! $current->evaluations()->exists(),
        ]);
    }

    /** Save the draft, or save and publish it (action=publish). */
    public function saveDraft(Request $request)
    {
        $request->validate([
            'payload' => ['required', 'string'],
            'stamp'   => ['nullable', 'string'],
            'action'  => ['required', 'in:save,publish'],
        ]);

        $publish = $request->input('action') === 'publish';
        $data    = json_decode($request->input('payload'), true);

        if (! is_array($data)) {
            throw ValidationException::withMessages(['payload' => 'The form could not be read. Please try again.']);
        }

        $data = $this->validatePayload($data, $publish);

        $result = DB::transaction(function () use ($request, $data, $publish) {
            $draft = EvaluationFormVersion::where('status', EvaluationFormVersion::STATUS_DRAFT)
                ->lockForUpdate()->latest('id')->first();

            if (! $draft) {
                return ['status' => 'missing'];
            }

            // Another supervisor saved the draft after this page was opened.
            if ($request->filled('stamp') && $request->input('stamp') !== (string) $draft->updated_at?->timestamp) {
                return ['status' => 'stale'];
            }

            // A draft has no evaluations, so its areas and questions can simply be replaced.
            $this->replaceAreas($draft, $data['areas']);

            $draft->name = trim($data['name']);
            $draft->touch();

            if (! $publish) {
                return ['status' => 'saved', 'version' => $draft];
            }

            return $this->publish($draft, $request->user()->id);
        });

        return match ($result['status']) {
            'missing' => redirect()->route('supervisor.evaluation-form.index')
                ->with('error', 'The draft no longer exists. It may have been published or discarded by another supervisor.'),

            'stale' => redirect()->route('supervisor.evaluation-form.draft')
                ->with('error', 'Another supervisor saved this draft after you opened it. Their changes are shown below. Please make your changes again.'),

            'saved' => redirect()->route('supervisor.evaluation-form.draft')
                ->with('success', 'Draft saved. It is not used for evaluations until you publish it.'),

            default => redirect()->route('supervisor.evaluation-form.index')
                ->with('success', $this->publishedMessage($result['version'], $result['status'] === 'updated')),
        };
    }

    public function discardDraft()
    {
        $draft = EvaluationFormVersion::draft();

        if ($draft) {
            ActivityLogger::log('delete', 'Evaluation Form', "Discarded the draft evaluation form \"{$draft->name}\".", $draft);
            $draft->delete();
        }

        return redirect()->route('supervisor.evaluation-form.index')
            ->with('success', 'Draft discarded. The published form was not changed.');
    }

    public function show(EvaluationFormVersion $version)
    {
        if ($version->isDraft()) {
            return redirect()->route('supervisor.evaluation-form.draft');
        }

        $version->load('areas.criteria', 'publishedBy')->loadCount('evaluations');

        return view('supervisor.evaluation-form.show', compact('version'));
    }

    /** Only the name of a published version can change. */
    public function rename(Request $request, EvaluationFormVersion $version)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $old = $version->name;
        $version->update(['name' => trim($data['name'])]);

        ActivityLogger::log('update', 'Evaluation Form', "Renamed the evaluation form \"{$old}\" to \"{$version->name}\".", $version);

        return back()->with('success', 'Form name updated.');
    }

    /**
     * Make an older published version the form in use again, without copying it.
     * Evaluations already started keep the form they were started with.
     */
    public function activate(Request $request, EvaluationFormVersion $version)
    {
        abort_unless($version->isPublished(), 404);

        if ($version->isCurrent()) {
            return back()->with('info', "\"{$version->name}\" is already the form in use.");
        }

        if ($version->totalPoints() > self::MAX_TOTAL_POINTS) {
            return back()->with('error', sprintf(
                '"%s" adds up to %s points, which is more than %d. It cannot be used again. Edit the form instead.',
                $version->name, $version->totalPoints() + 0, self::MAX_TOTAL_POINTS
            ));
        }

        $version->forceFill([
            'published_at' => $this->nextPublishedAt(),
            'published_by' => $request->user()->id,
        ])->save();

        ActivityLogger::log('update', 'Evaluation Form', "Made the evaluation form \"{$version->name}\" the form in use again.", $version);

        return redirect()->route('supervisor.evaluation-form.index')
            ->with('success', "\"{$version->name}\" is the form in use again. New evaluations will use it; evaluations already started keep their form.");
    }

    /* ------------------------------------------------------------------------ */

    /**
     * Publish the draft. Call inside a transaction.
     *  - Current form not used by any evaluation yet -> update it in place, delete the draft.
     *  - Otherwise -> the draft becomes a new published version.
     */
    private function publish(EvaluationFormVersion $draft, int $userId): array
    {
        $current = EvaluationFormVersion::published()
            ->latest('published_at')->latest('id')
            ->lockForUpdate()
            ->first();

        $reuse = $current
            && $draft->based_on_id === $current->id
            && ! $current->evaluations()->exists();

        if ($reuse) {
            $draft->load('areas.criteria');

            $this->replaceAreas($current, $draft->toEditorArray()['areas']);

            $current->forceFill([
                'name'         => $draft->name,
                'published_at' => $this->nextPublishedAt(),
                'published_by' => $userId,
            ])->save();

            $draft->delete();

            ActivityLogger::log('publish', 'Evaluation Form', "Updated the evaluation form \"{$current->name}\" (not used by any evaluation yet).", $current);

            return ['status' => 'updated', 'version' => $current->fresh('areas.criteria')];
        }

        $draft->forceFill([
            'status'       => EvaluationFormVersion::STATUS_PUBLISHED,
            'published_at' => $this->nextPublishedAt(),
            'published_by' => $userId,
        ])->save();

        ActivityLogger::log('publish', 'Evaluation Form', "Published a new version of the evaluation form \"{$draft->name}\".", $draft);

        return ['status' => 'published', 'version' => $draft->fresh('areas.criteria')];
    }

    /**
     * The form in use is the published version with the newest published_at.
     * The database keeps whole seconds, so make sure the new time is always
     * later than the current form's, even when two actions happen in the same second.
     */
    private function nextPublishedAt(): \Illuminate\Support\Carbon
    {
        $at        = now()->startOfSecond();
        $currentAt = EvaluationFormVersion::current()?->published_at;

        return $currentAt && $currentAt->gte($at) ? $currentAt->copy()->addSecond() : $at;
    }

    /** Delete a version's areas and questions and create them again from editor data. */
    private function replaceAreas(EvaluationFormVersion $version, array $areas): void
    {
        $version->areas()->delete(); // questions are deleted with their area (cascade)

        foreach (array_values($areas) as $i => $area) {
            $newArea = $version->areas()->create([
                'title'      => trim((string) $area['title']),
                'sort_order' => $i + 1,
                'max_score'  => (float) $area['max_score'],
            ]);

            foreach (array_values($area['criteria'] ?? []) as $j => $c) {
                $newArea->criteria()->create([
                    'text'       => trim((string) $c['text']),
                    'sort_order' => $j + 1,
                ]);
            }
        }

        $version->unsetRelation('areas');
    }

    private function publishedMessage(EvaluationFormVersion $version, bool $updated): string
    {
        $message = $updated
            ? "\"{$version->name}\" is updated. No evaluation had used it yet, so no new version was needed."
            : "\"{$version->name}\" is published as a new version. New evaluations will use it; evaluations already started keep their form.";

        if ($version->isScaled()) {
            $message .= sprintf(' Its points add up to %s, so supervisor totals are scaled to 100.', $version->totalPoints() + 0);
        }

        return $message;
    }

    /**
     * Drafts may be incomplete. Publishing needs a name, at least one area,
     * every area needs a title, a max score and at least one question,
     * and the total may not be more than 100 points.
     */
    private function validatePayload(array $data, bool $publish): array
    {
        $rules = [
            'name'                    => ['required', 'string', 'max:255'],
            'areas'                   => [$publish ? 'required' : 'present', 'array', 'max:50'],
            'areas.*.title'           => [$publish ? 'required' : 'nullable', 'string', 'max:255'],
            'areas.*.max_score'       => [$publish ? 'required' : 'nullable', 'numeric', $publish ? 'gt:0' : 'min:0', 'max:1000'],
            'areas.*.criteria'        => [$publish ? 'required' : 'present', 'array', 'max:100'],
            'areas.*.criteria.*.text' => [$publish ? 'required' : 'nullable', 'string', 'max:2000'],
        ];

        $messages = [
            'name.required'                    => 'Give the form a name.',
            'areas.required'                   => 'Add at least one area before publishing.',
            'areas.*.title.required'           => 'Every area needs a title.',
            'areas.*.max_score.required'       => 'Every area needs a max score per question.',
            'areas.*.max_score.gt'             => 'The max score per question must be more than 0.',
            'areas.*.criteria.required'        => 'Every area needs at least one question.',
            'areas.*.criteria.*.text.required' => 'A question is empty. Type it or remove it.',
        ];

        $validator = Validator::make($data, $rules, $messages);

        // Publishing is refused when the points go over 100.
        $validator->after(function ($v) use ($data, $publish) {
            if (! $publish) {
                return;
            }

            $total = 0.0;
            foreach ((array) ($data['areas'] ?? []) as $area) {
                $total += count((array) ($area['criteria'] ?? [])) * (float) ($area['max_score'] ?? 0);
            }
            $total = round($total, 2);

            if ($total > self::MAX_TOTAL_POINTS) {
                $v->errors()->add('areas', sprintf(
                    'The form adds up to %s points. It cannot be published above %d points. Lower the max scores or remove questions.',
                    $total + 0, self::MAX_TOTAL_POINTS
                ));
            }
        });

        $validated = $validator->validate();

        foreach ($validated['areas'] as &$area) {
            $area['title']     = $area['title'] ?? '';
            $area['max_score'] = $area['max_score'] ?? 0;
            $area['criteria']  = array_map(fn ($c) => ['text' => $c['text'] ?? ''], $area['criteria'] ?? []);
        }

        return $validated;
    }
}