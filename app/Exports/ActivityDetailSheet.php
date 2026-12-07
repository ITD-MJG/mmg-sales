<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ActivityDetailSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    protected $activity;

    protected string $title;

    public function __construct($activity, string $title)
    {
        $this->activity = $activity;
        $this->title = $title;
    }

    public function array(): array
    {
        $activity = $this->activity;

        return [
            ['Field', 'Value'],
            ['Activity Code', $activity->activity_code ?? '-'],
            ['Date & Time', $activity->performed_at?->format('d M Y H:i') ?? '-'],
            ['Type', $activity->type],
            ['Sales Rep', $activity->user?->name ?? '-'],
            ['Customer', $activity->customer?->name ?? '-'],
            ['Contact Person', $activity->contact?->name ?? '-'],
            ['Lead Code', $activity->lead?->lead_code ?? '-'],
            ['Subject', $activity->subject],
            ['Purpose', $activity->purpose ?? '-'],
            ['Expectations', $activity->expectations ?? '-'],
            ['Targets', $activity->targets ?? '-'],
            ['Outcome', $activity->outcome ?? '-'],
            ['Stakeholder Feedback', $activity->stakeholder_feedback ?? '-'],
            ['Confidence', $activity->confidence_level.'%'],
            ['Worth Keeping', $activity->is_worth_keeping ? 'Yes' : 'No'],
            ['Next Contact Date', $activity->next_contact_date?->format('d M Y') ?? '-'],
            ['Follow Up Notes', $activity->follow_up_notes ?? '-'],
            ['Meeting Link', $activity->meeting_link ?? '-'],
            ['Messaging Platform', $activity->messaging_platform ?? '-'],
            ['Duration (Minutes)', $activity->duration_minutes ?? '-'],
            ['Started At', $activity->visit_started_at?->format('H:i') ?? '-'],
            ['Ended At', $activity->visit_ended_at?->format('H:i') ?? '-'],
            ['Location', $activity->location ?? '-'],
            ['Notes', $activity->description],
        ];
    }

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
