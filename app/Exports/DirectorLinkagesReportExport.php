<?php

namespace App\Exports;

use App\Services\Alumni\DirectorLinkagesReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\BeforeSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DirectorLinkagesReportExport implements FromQuery, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $serial = 0;

    /**
     * @param  array<string, string>  $filters
     */
    public function __construct(
        protected Builder $query,
        protected array $filters,
        protected string $title,
        protected Carbon $generatedAt,
        protected int $recordCount,
        protected float $totalAmount,
    ) {}

    public function query()
    {
        return $this->query;
    }

    public function startCell(): string
    {
        return 'A8';
    }

    public function title(): string
    {
        return 'Director Linkages';
    }

    public function headings(): array
    {
        return [
            'S/No.',
            'Matriculation Number',
            'Full Name',
            'Email',
            'Phone Number',
            'Programme',
            'Category',
            'Amount Paid (₦)',
            'NYSC Onboarding Status',
        ];
    }

    public function map($row): array
    {
        $this->serial++;
        $reports = app(DirectorLinkagesReportService::class);

        return [
            $this->serial,
            $row->matric_number,
            $row->report_name ?: '—',
            $row->report_email ?: '—',
            $row->phone_number ?: '—',
            $row->programme ?: '—',
            $reports->categoryLabel($row->report_category_slug, $row->report_category_name),
            number_format((float) $row->amount_paid, 2),
            (int) $row->nysc_completed === 1 ? 'Completed' : 'Pending',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A8:I8')->getFont()->setBold(true)->setColor(new Color('FFFFFFFF'));
        $sheet->getStyle('A8:I8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('132977');
        $sheet->getStyle('A8:I8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setCellValue('A1', 'Federal University of Lafia');
                $sheet->mergeCells('A1:I1');
                $sheet->setCellValue('A2', $this->title);
                $sheet->mergeCells('A2:I2');
                $sheet->setCellValue('A3', 'Generated: '.$this->generatedAt->format('M d, Y g:i A'));
                $sheet->mergeCells('A3:I3');
                $sheet->setCellValue('A4', 'Criteria: '.$this->filtersLine());
                $sheet->mergeCells('A4:I4');
                $sheet->setCellValue('A5', 'Records: '.$this->recordCount);
                $sheet->mergeCells('A5:I5');
                $sheet->setCellValue('A6', 'Total amount paid: ₦'.number_format($this->totalAmount, 2));
                $sheet->mergeCells('A6:I6');
            },
        ];
    }

    protected function filtersLine(): string
    {
        return collect($this->filters)
            ->map(fn (string $value, string $label) => $label.': '.$value)
            ->implode('  |  ');
    }
}
