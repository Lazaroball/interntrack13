<?php

namespace App\Http\Controllers\Supervisor;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\CtFormVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Supervisors edit the Field Study evaluation form (the one the Cooperating Teacher fills in
 * and the Principal signs). It works like the Internship evaluation form:
 *
 *  - One form shared by all supervisors. Editing always happens on a draft copy.
 *  - Publishing: if no teacher used the form in use yet, it is UPDATED in place (no new version);
 *    if forms were already filled with it, the draft becomes a NEW version, so signed forms never change.
 *  - An older published version can be made the form in use again ("Use this version").
 *  - Published questions and points are never edited directly, only the name.
 *  - The points must add up to exactly 100, because the total is the student's school grade.
 */
class CtFormEditorController extends Controller
{
    public function index()
    {
        // The first time, the paper form is published as the starting form.
        CtFormVersion::currentOrDefault();

        $current = CtFormVersion::current()?->load('publishedBy');
        $draft   = CtFormVersion::draft()?->load('createdBy');

        $history = CtFormVersion::published()
            ->with('publishedBy')
            ->withCount('evaluations')
            ->latest('published_at')->latest('id')
            ->get();

        return view('supervisor.field-study-forms.template.index', compact('current', 'draft', 'history'));
    }

    public function startDraft(Request $request)
    {
        DB::transaction(function () use ($request) {
            if (CtFormVersion::where('status', CtFormVersion::STATUS_DRAFT)->lockForUpdate()->exists()) {
                return;
            }

            $draft = CtFormVersion::currentOrDefault()->duplicateAsDraft($request->user()->id);

            ActivityLogger::log('create', 'Field Study Evaluation Form', "Started a draft of the Field Study evaluation form \"{$draft->name}\".", $draft);
        });

        return redirect()->route('supervisor.field-study-forms.template.draft');
    }

    public function editDraft()
    {
        $draft = CtFormVersion::draft();

        if (! $draft) {
            return redirect()->route('supervisor.field-study-forms.template')
                ->with('info', 'There is no draft. Click "Edit form" to start one.');
        }

        $current = CtFormVersion::current();

        return view('supervisor.field-study-forms.template.edit', [
            'draft'          => $draft,
            'current'        => $current,
            'total'          => CtFormVersion::TOTAL_POINTS,
            'updatesInPlace' => $current && $draft->based_on_id === $current->id && ! $current->evaluations()->exists(),
        ]);
    }

    /** Save the draft, or save and publish it (action=publish). */
    public function saveDraft(Request $request)
    {
        $request->validate(['action' => ['required', 'in:save,publish'], 'stamp' => ['nullable', 'string']]);

        $publish = $request->input('action') === 'publish';
        $data    = $this->validated($request, $publish);

        $result = DB::transaction(function () use ($request, $data, $publish) {
            $draft = CtFormVersion::where('status', CtFormVersion::STATUS_DRAFT)->lockForUpdate()->latest('id')->first();

            if (! $draft) {
                return ['status' => 'missing'];
            }

            // Another supervisor saved the draft after this page was opened.
            if ($request->filled('stamp') && $request->input('stamp') !== (string) $draft->updated_at?->timestamp) {
                return ['status' => 'stale'];
            }

            $draft->replaceContent($data['content']);
            $draft->forceFill(['name' => trim($data['name'])])->save();
            $draft->touch();

            return $publish ? $this->publish($draft, $request->user()->id) : ['status' => 'saved'];
        });

        return match ($result['status']) {
            'missing' => redirect()->route('supervisor.field-study-forms.template')
                ->with('error', 'The draft no longer exists. It may have been published or discarded by another supervisor.'),
            'stale' => redirect()->route('supervisor.field-study-forms.template.draft')
                ->with('error', 'Another supervisor saved this draft after you opened it. Their changes are shown below. Please make your changes again.'),
            'saved' => redirect()->route('supervisor.field-study-forms.template.draft')
                ->with('success', 'Draft saved. It is not used by teachers until you publish it.'),
            default => redirect()->route('supervisor.field-study-forms.template')
                ->with('success', $result['status'] === 'updated'
                    ? "\"{$result['version']->name}\" is updated. No teacher had used it yet, so no new version was needed."
                    : "\"{$result['version']->name}\" is published as a new version. Teachers use it from now on; forms already filled keep their version."),
        };
    }

    public function discardDraft()
    {
        if ($draft = CtFormVersion::draft()) {
            ActivityLogger::log('delete', 'Field Study Evaluation Form', "Discarded the draft Field Study evaluation form \"{$draft->name}\".", $draft);
            $draft->delete();
        }

        return redirect()->route('supervisor.field-study-forms.template')
            ->with('success', 'Draft discarded. The published form was not changed.');
    }

    public function show(CtFormVersion $version)
    {
        if ($version->isDraft()) {
            return redirect()->route('supervisor.field-study-forms.template.draft');
        }

        $version->load('criteria', 'publishedBy')->loadCount('evaluations');

        return view('supervisor.field-study-forms.template.show', compact('version'));
    }

    /** Only the name of a published version can change. */
    public function rename(Request $request, CtFormVersion $version)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $old = $version->name;
        $version->update(['name' => trim($data['name'])]);

        ActivityLogger::log('update', 'Field Study Evaluation Form', "Renamed the Field Study evaluation form \"{$old}\" to \"{$version->name}\".", $version);

        return back()->with('success', 'Form name updated.');
    }

    /** Make an older published version the form in use again, without copying it. */
    public function activate(Request $request, CtFormVersion $version)
    {
        abort_unless($version->isPublished(), 404);

        if ($version->isCurrent()) {
            return back()->with('info', "\"{$version->name}\" is already the form in use.");
        }

        $version->forceFill(['published_at' => $this->nextPublishedAt(), 'published_by' => $request->user()->id])->save();

        ActivityLogger::log('update', 'Field Study Evaluation Form', "Made the Field Study evaluation form \"{$version->name}\" the form in use again.", $version);

        return redirect()->route('supervisor.field-study-forms.template')
            ->with('success', "\"{$version->name}\" is the form in use again. Teachers use it from now on; forms already filled keep their version.");
    }

    /* ------------------------------------------------------------------------ */

    /** Call inside a transaction. Unused current form -> update it in place; otherwise a new version. */
    private function publish(CtFormVersion $draft, int $userId): array
    {
        $current = CtFormVersion::published()->latest('published_at')->latest('id')->lockForUpdate()->first();

        $reuse = $current && $draft->based_on_id === $current->id && ! $current->evaluations()->exists();

        if ($reuse) {
            $draft->load('criteria');
            $current->replaceContent($draft->toEditorArray());
            $current->forceFill(['name' => $draft->name, 'published_at' => $this->nextPublishedAt(), 'published_by' => $userId])->save();
            $draft->delete();

            ActivityLogger::log('publish', 'Field Study Evaluation Form', "Updated the Field Study evaluation form \"{$current->name}\" (not used by any teacher yet).", $current);

            return ['status' => 'updated', 'version' => $current];
        }

        $draft->forceFill(['status' => CtFormVersion::STATUS_PUBLISHED, 'published_at' => $this->nextPublishedAt(), 'published_by' => $userId])->save();

        ActivityLogger::log('publish', 'Field Study Evaluation Form', "Published a new version of the Field Study evaluation form \"{$draft->name}\".", $draft);

        return ['status' => 'published', 'version' => $draft];
    }

    /** The database keeps whole seconds: make sure the new time is later than the form in use. */
    private function nextPublishedAt(): \Illuminate\Support\Carbon
    {
        $at        = now()->startOfSecond();
        $currentAt = CtFormVersion::current()?->published_at;

        return $currentAt && $currentAt->gte($at) ? $currentAt->copy()->addSecond() : $at;
    }

    /** A draft may be unfinished. Publishing needs everything filled in and exactly 100 points. */
    private function validated(Request $request, bool $publish): array
    {
        $req = $publish ? 'required' : 'nullable';

        $v = Validator::make($request->all(), [
            'name'                      => ['required', 'string', 'max:255'],
            'title'                     => [$req, 'string', 'max:150'],
            'subtitle'                  => ['nullable', 'string', 'max:150'],
            'direction'                 => ['nullable', 'string', 'max:1000'],
            'principal_heading'         => [$req, 'string', 'max:100'],
            'teacher_signature_label'   => [$req, 'string', 'max:150'],
            'principal_signature_label' => [$req, 'string', 'max:150'],
            'criteria'                  => [$publish ? 'required' : 'present', 'array', 'max:' . CtFormVersion::MAX_CRITERIA],
            'criteria.*.section'        => ['nullable', 'string', 'max:150'],
            'criteria.*.name'           => [$req, 'string', 'max:150'],
            'criteria.*.description'    => ['nullable', 'string', 'max:1000'],
            'criteria.*.points'         => [$req, 'integer', 'min:' . ($publish ? 1 : 0), 'max:100'],
        ], [
            'name.required'               => 'Give the form a name.',
            'criteria.required'           => 'Add at least one row before publishing.',
            'criteria.*.name.required'    => 'Every row needs a name.',
            'criteria.*.points.required'  => 'Every row needs its points.',
            'criteria.*.points.integer'   => 'Points must be whole numbers.',
            'title.required'              => 'The form needs a title.',
            'teacher_signature_label.required'   => 'The teacher signature label is empty.',
            'principal_heading.required'         => 'The principal heading is empty.',
            'principal_signature_label.required' => 'The principal signature label is empty.',
        ]);

        $v->after(function ($v) use ($request, $publish) {
            if (! $publish) {
                return;
            }

            $sum = collect($request->input('criteria', []))->sum(fn ($c) => (int) ($c['points'] ?? 0));

            if ($sum !== CtFormVersion::TOTAL_POINTS) {
                $v->errors()->add('criteria', "The points add up to {$sum}. They must add up to " . CtFormVersion::TOTAL_POINTS . ' before publishing, because the total is the student\'s school grade.');
            }
        });

        $d = $v->validate();

        return [
            'name'    => $d['name'],
            'content' => [
                'title'                     => (string) ($d['title'] ?? ''),
                'subtitle'                  => $d['subtitle'] ?? null,
                'direction'                 => $d['direction'] ?? null,
                'principal_heading'         => (string) ($d['principal_heading'] ?? ''),
                'teacher_signature_label'   => (string) ($d['teacher_signature_label'] ?? ''),
                'principal_signature_label' => (string) ($d['principal_signature_label'] ?? ''),
                'criteria'                  => array_values($d['criteria'] ?? []),
            ],
        ];
    }
}
