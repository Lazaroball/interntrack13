<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\PartnerSchool;
use App\Services\InternReportBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/** InternTrack Reports: printable PDFs for the school year (CHED SIPP lists and annexes). */
class InternReportController extends Controller
{
    public function __construct(private InternReportBuilder $builder) {}

    /** Route prefix, menu and heading of the page. The Admin version extends this class. */
    protected function ctx(): array
    {
        return ['rp' => 'coordinator', 'navbar' => 'coordinator.partials.navbar', 'roleLabel' => 'Coordinator'];
    }

    /** GET /coordinator/intern-reports?school_year=&stage= */
    public function index(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        $placements = $this->builder->placements($year, $stage);

        return view('coordinator.intern-reports.index', [
            'year'        => $year,
            'stage'       => $stage,
            'years'       => $this->builder->schoolYears(),
            'stages'      => InternReportBuilder::STAGES,
            'internCount' => $placements->count(),
            'hteCount'    => $placements->pluck('partner_school_id')->unique()->count(),
            'moaCount'    => PartnerSchool::whereNotNull('moa_file')->count(),
            'allHtes'     => PartnerSchool::count(),
        ] + $this->ctx());
    }

    /** Report 3: list of HTEs and the student interns in each. */
    public function hteInterns(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        return $this->pdf('hte-interns', 'a4', 'portrait', "hte-and-student-interns-{$year}", [
            'groups' => $this->builder->byHte($year, $stage),
        ] + $this->meta($year, $stage, 'Report on the List of Host Training Establishments (HTEs) and Student Interns'));
    }

    /** Report 4: updated list of HTEs with MOA. */
    public function hteMoa(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        return $this->pdf('hte-moa', 'a4', 'landscape', "hte-with-moa-{$year}", [
            'schools' => $this->builder->moaList($year, $stage),
        ] + $this->meta($year, $stage, 'Updated List of Host Training Establishments (HTEs) with MOA'));
    }

    /** Report 8 (Annex B): the signed MOA files of the HTEs, as one zip. */
    public function moaFiles(Request $request)
    {
        $disk    = Storage::disk('public');
        $schools = PartnerSchool::whereNotNull('moa_file')->orderBy('school_name')->get()
            ->filter(fn ($s) => $disk->exists($s->moa_file));

        if ($schools->isEmpty()) {
            return redirect()->route($this->ctx()['rp'] . '.intern-reports.index')
                ->withErrors(['moa' => 'No MOA files are uploaded yet.']);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'moa');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);

        foreach ($schools->values() as $i => $school) {
            // Letters, digits, spaces and . _ - only, so the name is safe on every system.
            $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N} ._-]+/u', ' ', $school->school_name)));
            $name  = str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT) . ' - ' . Str::limit($clean, 80, '') . '.pdf';
            $zip->addFile($disk->path($school->moa_file), $name);
        }

        $zip->close();

        return response()->download($tmp, 'MOA-files-' . now()->format('Y-m-d') . '.zip')->deleteFileAfterSend(true);
    }

    /** Report 6: designated program internship coordinators. */
    public function coordinators(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        return $this->pdf('coordinators', 'a4', 'portrait', 'program-internship-coordinators', [
            'data' => $this->builder->coordinators(),
        ] + $this->meta($year, $stage, 'Updated List of Designated Program Internship Coordinators', false));
    }

    /** Report 9: Annex C, annual report on the implementation (landscape). */
    public function annexC(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        return $this->pdf('annex-c', 'a4', 'landscape', "annex-c-annual-report-{$year}", [
            'c' => $this->builder->annexC($year, $stage),
        ] + $this->meta($year, $stage, 'Annex C: Annual Report on the Implementation of the Student Internship Program in the Philippines (SIPP)'));
    }

    /** Report 10: Annex D, list of HTEs and student interns (landscape). */
    public function annexD(Request $request)
    {
        [$year, $stage] = $this->filters($request);

        return $this->pdf('annex-d', 'a4', 'landscape', "annex-d-hte-and-interns-{$year}", [
            'groups' => $this->builder->byHte($year, $stage),
        ] + $this->meta($year, $stage, 'Annex D: Report on the List of Host Training Establishments (HTEs) and Students Interns Participating in the Student Internship Program in the Philippines (SIPP)'));
    }

    private function filters(Request $request): array
    {
        return [
            $this->builder->cleanSchoolYear($request->query('school_year')),
            $this->builder->cleanStage($request->query('stage')),
        ];
    }

    private function meta(string $year, string $stage, string $title, bool $usesFilters = true): array
    {
        return [
            'title'       => $title,
            'schoolYear'  => $year,
            'stage'       => $stage,
            'usesFilters' => $usesFilters,
            'preparedBy'  => auth()->user()?->name,
            'generatedAt' => now(),
            'hei'         => config('ojt.hei_name'),
        ];
    }

    private function pdf(string $view, string $paper, string $orientation, string $file, array $data)
    {
        return Pdf::loadView("coordinator.intern-reports.pdf.{$view}", $data)
            ->setPaper($paper, $orientation)
            ->stream($file . '.pdf');
    }
}
