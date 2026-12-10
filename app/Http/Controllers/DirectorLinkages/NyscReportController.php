<?php

namespace App\Http\Controllers\DirectorLinkages;

use App\Exports\DirectorLinkagesNyscExport;
use App\Http\Controllers\Controller;
use App\Services\Alumni\DirectorLinkagesReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class NyscReportController extends Controller
{
    public function __construct(private readonly DirectorLinkagesReportService $reports)
    {
    }

    public function index(Request $request)
    {
        $filters = $this->reports->nyscRosterFilters($request);

        return view('director-linkages.report.index', [
            'alumni' => $this->reports->nyscRosterQuery($filters)
                ->paginate(DirectorLinkagesReportService::PER_PAGE)
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function excel(Request $request)
    {
        $filters = $this->reports->nyscRosterFilters($request);
        $query = $this->reports->nyscRosterQuery($filters);
        $generatedAt = now();

        return Excel::download(
            new DirectorLinkagesNyscExport(
                $query,
                $this->reports->nyscRosterCriteria($filters),
                $generatedAt,
                (clone $query)->count(),
            ),
            'director-linkages-'.$generatedAt->format('Ymd-His').'.xlsx'
        );
    }

    public function pdf(Request $request)
    {
        $filters = $this->reports->nyscRosterFilters($request);
        $generatedAt = now();
        $rows = $this->reports->nyscRosterQuery($filters)->get();
        $filename = 'director-linkages-'.$generatedAt->format('Ymd-His').'.pdf';

        $pdf = app('dompdf.wrapper');
        $pdf->loadView('exports.director-linkages-nysc-pdf', [
            'rows' => $rows,
            'filters' => $this->reports->nyscRosterCriteria($filters),
            'generatedAt' => $generatedAt,
        ]);
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }
}
