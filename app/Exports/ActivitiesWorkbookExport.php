<?php

namespace App\Exports;

use App\Models\Activity;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ActivitiesWorkbookExport implements WithMultipleSheets
{
    protected $query;

    public function __construct($query = null)
    {
        $this->query = $query ?? Activity::query();
    }

    public function sheets(): array
    {
        $activities = (clone $this->query)
            ->with(['user', 'customer', 'contact', 'lead'])
            ->reorder()
            ->orderByDesc('activity_code')
            ->get();

        $sheetNames = [];
        $usedNames = [];

        foreach ($activities as $activity) {
            $name = $this->sheetName($activity->activity_code, $usedNames);
            $sheetNames[$activity->getKey()] = $name;
            $usedNames[strtolower($name)] = true;
        }

        $sheets = [new ActivitiesIndexSheet($activities, $sheetNames)];

        foreach ($activities as $activity) {
            $sheets[] = new ActivityDetailSheet($activity, $sheetNames[$activity->getKey()]);
        }

        return $sheets;
    }

    protected function sheetName(?string $code, array $usedNames): string
    {
        $name = trim((string) $code);
        $name = $name === '' ? 'Activity' : preg_replace('/[\\\\\/?*\[\]:]/', '-', $name);
        $name = substr($name, 0, 31);

        if (! isset($usedNames[strtolower($name)])) {
            return $name;
        }

        $suffix = 2;

        while (isset($usedNames[strtolower(substr($name, 0, 31 - strlen((string) $suffix) - 1).'-'.$suffix)])) {
            $suffix++;
        }

        return substr($name, 0, 31 - strlen((string) $suffix) - 1).'-'.$suffix;
    }
}
