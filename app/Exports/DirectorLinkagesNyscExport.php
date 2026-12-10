<?php

namespace App\Exports;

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

class DirectorLinkagesNyscExport implements FromQuery, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    /**
     * @param  array<string, string>  $filters
     */
    public function __construct(
        protected Builder $query,
        protected array $filters,
        protected Carbon $generatedAt,
        protected int $recordCount,
    ) {}

    public function query()
    {
        return $this->query;
    }

    public function startCell(): string
    {
        return 'A6';
    }

    public function title(): string
    {
        return 'Director Linkages';
    }

    public function headings(): array
    {
        return ['Matric', 'Name', 'Email', 'GSM', 'Status'];
    }

    public function map($row): array
    {
        return [
            $row->matric_number,
            $row->report_name ?: '—',
            $row->report_email ?: '—',
            $row->phone_number ?: '—',
            (int) $row->nysc_completed === 1 ? 'Completed' : 'Pending',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A6:E6')->getFont()->setBold(true)->setColor(new Color('FFFFFFFF'));
        $sheet->getStyle('A6:E6')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('132977');
        $sheet->getStyle('A6:E6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setCellValue('A1', 'Federal University of Lafia');
                $sheet->mergeCells('A1:E1');
                $sheet->setCellValue('A2', 'Director Linkages');
                $sheet->mergeCells('A2:E2');
                $sheet->setCellValue('A3', 'Generated: '.$this->generatedAt->format('M d, Y g:i A'));
                $sheet->mergeCells('A3:E3');
                $criteria = collect($this->filters)
                    ->map(fn (string $value, string $label) => $label.': '.$value)
                    ->implode('  |  ');
                $sheet->setCellValue('A4', 'Criteria: '.$criteria);
                $sheet->mergeCells('A4:E4');
                $sheet->setCellValue('A5', 'Records: '.$this->recordCount);
                $sheet->mergeCells('A5:E5');
            },
        ];
    }
}
