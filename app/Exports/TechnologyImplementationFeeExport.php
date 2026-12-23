<?php

namespace App\Exports;

use App\Services\Alumni\TechnologyImplementationFeeReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TechnologyImplementationFeeExport implements FromCollection, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $serial = 0;

    /**
     * @param  array{total: int, count_part_time: int, count_full_time: int, amount_part_time: float, amount_full_time: float, grand_total: float}  $summary
     */
    public function __construct(
        protected Collection $rows,
        protected string $filterLabel,
        protected array $summary,
        protected Carbon $generatedAt,
        protected Collection $exceptions,
        protected TechnologyImplementationFeeReport $report,
    ) {}

    public function collection()
    {
        return $this->rows;
    }

    public function startCell(): string
    {
        return 'A12';
    }

    public function title(): string
    {
        return 'Technology Implementation';
    }

    public function headings(): array
    {
        return [
            'S/No.',
            'Matriculation Number',
            'Full Name',
            'Faculty',
            'Department',
            'Programme',
            'Category',
            'Payment Title',
            'Amount Paid',
            'Transaction Reference',
            'Payment Status',
            'Payment Date and Time',
        ];
    }

    public function map($row): array
    {
        $this->serial++;

        return [
            $this->serial,
            $row->matric_number,
            $row->full_name ?: '—',
            $row->faculty ?: '—',
            $row->department ?: '—',
            $row->programme ?: '—',
            $this->report->categoryLabel($row->category_slug),
            $row->payment_title ?: TechnologyImplementationFeeReport::TITLE,
            (float) $row->amount,
            $row->payment_reference,
            'Paid',
            $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : '',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A12:L12')->getFont()->setBold(true)->setColor(new Color('FFFFFFFF'));
        $sheet->getStyle('A12:L12')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('132977');
        $sheet->getStyle('A12:L12')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setCellValue('A1', 'Federal University of Lafia');
                $sheet->mergeCells('A1:L1');
                $sheet->setCellValue('A2', TechnologyImplementationFeeReport::TITLE);
                $sheet->mergeCells('A2:L2');
                $sheet->setCellValue('A3', 'Filter: '.$this->filterLabel);
                $sheet->mergeCells('A3:L3');
                $sheet->setCellValue('A4', 'Generated: '.$this->generatedAt->format('M d, Y g:i A'));
                $sheet->mergeCells('A4:L4');
                $sheet->setCellValue('A5', 'Total successful payments');
                $sheet->setCellValue('B5', $this->summary['total']);
                $sheet->setCellValue('A6', 'Part-time payments');
                $sheet->setCellValue('B6', $this->summary['count_part_time']);
                $sheet->setCellValue('A7', 'Full-time payments');
                $sheet->setCellValue('B7', $this->summary['count_full_time']);
                $sheet->setCellValue('A8', 'Total from Part-time alumni');
                $sheet->setCellValue('B8', $this->summary['amount_part_time']);
                $sheet->setCellValue('A9', 'Total from Full-time alumni');
                $sheet->setCellValue('B9', $this->summary['amount_full_time']);
                $sheet->setCellValue('A10', 'Grand total collected');
                $sheet->setCellValue('B10', $this->summary['grand_total']);
            },
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(12, 12 + $this->rows->count());
                $sheet->getStyle('I13:I'.$lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('B8:B10')->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('L13:L'.$lastRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DATETIME);

                if ($this->exceptions->isEmpty()) {
                    return;
                }

                $start = $lastRow + 2;
                $sheet->setCellValue('A'.$start, 'Unclassified payments');
                $sheet->setCellValue('A'.($start + 1), 'Matriculation Number');
                $sheet->setCellValue('B'.($start + 1), 'Full Name');
                $sheet->setCellValue('C'.($start + 1), 'Category');
                $sheet->setCellValue('D'.($start + 1), 'Amount Paid');
                $sheet->setCellValue('E'.($start + 1), 'Transaction Reference');
                $sheet->setCellValue('F'.($start + 1), 'Payment Date and Time');

                foreach ($this->exceptions->values() as $index => $row) {
                    $line = $start + 2 + $index;
                    $sheet->setCellValue('A'.$line, $row->matric_number);
                    $sheet->setCellValue('B'.$line, $row->full_name ?: '—');
                    $sheet->setCellValue('C'.$line, $row->category_name ?: 'Missing category');
                    $sheet->setCellValue('D'.$line, (float) $row->amount);
                    $sheet->setCellValue('E'.$line, $row->payment_reference);
                    $sheet->setCellValue('F'.$line, $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : '');
                }
            },
        ];
    }
}
