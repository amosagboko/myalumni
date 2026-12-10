<?php

namespace App\Http\Controllers\DirectorLinkages;

use App\Exports\DirectorLinkagesReportExport;
use App\Http\Controllers\Controller;
use App\Services\Alumni\DirectorLinkagesReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function __construct(private readonly DirectorLinkagesReportService $reports)
    {
    }

    public function index(Request $request)
    {
        $filters = $this->reports->filters($request);
        $alumni = $this->reports->tableQuery($filters)
            ->paginate(DirectorLinkagesReportService::PER_PAGE)
            ->withQueryString();

        return view('director-linkages.reports.index', [
            'alumni' => $alumni,
            'cards' => $this->reports->cards($filters),
            'filters' => $filters,
            'options' => $this->reports->options($filters),
            'reportLabel' => $this->reports->reportLabel($filters['report']),
        ]);
    }

    public function excel(Request $request)
    {
        $filters = $this->reports->filters($request);
        $query = $this->reports->tableQuery($filters);
        $generatedAt = now();

        return Excel::download(
            new DirectorLinkagesReportExport(
                $query,
                $this->reports->criteriaLabels($filters),
                $this->reports->reportLabel($filters['report']),
                $generatedAt,
                (clone $query)->reorder()->count(),
                $this->reports->totalAmount($query),
            ),
            'director-linkages-report-'.$generatedAt->format('Ymd-His').'.xlsx'
        );
    }

    public function pdf(Request $request)
    {
        $filters = $this->reports->filters($request);
        $query = $this->reports->tableQuery($filters);
        $generatedAt = now();
        $rows = $query->get();
        $filename = 'director-linkages-report-'.$generatedAt->format('Ymd-His').'.pdf';

        $pdf = app('dompdf.wrapper');
        $pdf->loadView('exports.director-linkages-report-pdf', [
            'rows' => $rows,
            'filters' => $this->reports->criteriaLabels($filters),
            'title' => $this->reports->reportLabel($filters['report']),
            'generatedAt' => $generatedAt,
            'totalAmount' => $rows->sum(fn ($row) => (float) $row->amount_paid),
            'reports' => $this->reports,
        ]);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }
}
