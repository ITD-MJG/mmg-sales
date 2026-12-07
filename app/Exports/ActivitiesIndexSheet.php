<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Hyperlink;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ActivitiesIndexSheet implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected $activities;

    protected array $sheetNames;

    public function __construct($activities, array $sheetNames)
    {
        $this->activities = $activities;
        $this->sheetNames = $sheetNames;
    }

    public function collection()
    {
        return $this->activities;
    }

    public function headings(): array
    {
        return [
            'Activity Code',
            'Date & Time',
            'Lead Code',
            'Customer Name',
        ];
    }

    public function map($activity): array
    {
        return [
            $activity->activity_code ?? '-',
            $activity->performed_at?->format('d M Y H:i') ?? '-',
            $activity->lead?->lead_code ?? '-',
            $activity->customer?->name ?? '-',
        ];
    }

    public function title(): string
    {
        return 'Activities';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $row = 2;

                foreach ($this->activities as $activity) {
                    $name = $this->sheetNames[$activity->getKey()];
                    $cell = $sheet->getCell("A{$row}");
                    $cell->setHyperlink(new Hyperlink("sheet://'{$name}'!A1"));
                    $cell->getStyle()->getFont()
                        ->setColor(new Color(Color::COLOR_BLUE))
                        ->setUnderline(true);
                    $row++;
                }
            },
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
