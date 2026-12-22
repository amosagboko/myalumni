<?php

namespace App\Exports;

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

class AlumniAssociationRegistrationExport implements FromCollection, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected int $serial = 0;

    /**
     * @param  array{total: int, count_5000: int, count_6000: int, amount_5000: float, amount_6000: float, grand_total: float}  $summary
     */
    public function __construct(
        protected Collection $rows,
        protected string $filterLabel,
        protected array $summary,
        protected Carbon $generatedAt,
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
        return 'Association Registration';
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
            'Alumni Association Registration',
            (float) $row->amount,
            $row->payment_reference,
            'Paid',
            $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : '',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A12:K12')->getFont()->setBold(true)->setColor(new Color('FFFFFFFF'));
        $sheet->getStyle('A12:K12')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('132977');
        $sheet->getStyle('A12:K12')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setCellValue('A1', 'Federal University of Lafia');
                $sheet->mergeCells('A1:K1');
                $sheet->setCellValue('A2', 'Alumni Association Registration');
                $sheet->mergeCells('A2:K2');
                $sheet->setCellValue('A3', 'Filter: '.$this->filterLabel);
                $sheet->mergeCells('A3:K3');
                $sheet->setCellValue('A4', 'Generated: '.$this->generatedAt->format('M d, Y g:i A'));
                $sheet->mergeCells('A4:K4');
                $sheet->setCellValue('A5', 'Total successful payments');
                $sheet->setCellValue('B5', $this->summary['total']);
                $sheet->setCellValue('A6', '₦5,000 payments');
                $sheet->setCellValue('B6', $this->summary['count_5000']);
                $sheet->setCellValue('A7', '₦6,000 payments');
                $sheet->setCellValue('B7', $this->summary['count_6000']);
                $sheet->setCellValue('A8', 'Total from ₦5,000 payments');
                $sheet->setCellValue('B8', $this->summary['amount_5000']);
                $sheet->setCellValue('A9', 'Total from ₦6,000 payments');
                $sheet->setCellValue('B9', $this->summary['amount_6000']);
                $sheet->setCellValue('A10', 'Grand total collected');
                $sheet->setCellValue('B10', $this->summary['grand_total']);
            },
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(12, 12 + $this->rows->count());
                $sheet->getStyle('H13:H'.$lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('B8:B10')->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('K13:K'.$lastRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DATETIME);
            },
        ];
    }
}
