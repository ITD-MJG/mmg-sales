<?php

namespace App\DTOs;

use App\Services\PrincipalScopeService;
use App\Services\SalesScopeService;
use Carbon\Carbon;

readonly class ReportFilterData
{
    public function __construct(
        public Carbon $startDate,
        public Carbon $endDate,
        public ?int $userId = null,
        public ?int $territoryId = null,
        public ?int $principalId = null,
        public ?int $distributorId = null,
        public ?int $customerId = null,
        public ?int $customerGroupId = null,
        public ?int $segmentId = null,
        public ?int $subSegmentId = null,
        public ?int $itemId = null,
        public ?int $leadId = null,
        public ?string $leadStatus = null,
        public ?string $leadSource = null,
        public ?string $leadPriority = null,
        public ?string $leadConfidence = null,
        public ?string $cdNcdType = null,
        public array $userIds = [],
        public ?array $principalIds = null,
        public ?array $salesUserIds = null,
    ) {}

    public function getPrimaryDateRangeLabel(): string
    {
        if ($this->startDate->isSameMonth($this->endDate)) {
            return $this->startDate->translatedFormat('F Y');
        }

        return "{$this->startDate->format('d M Y')} - {$this->endDate->format('d M Y')}";
    }

    public function toCacheKey(): string
    {
        return md5(serialize($this));
    }

    /**
     * `$principalIds` defaults to the signed-in Marketing user's assigned
     * principals, so every report and widget inherits the ceiling without
     * each call site resolving it. `$salesUserIds` does the same for the Sales
     * department's own book: the signed-in viewer's, or null for the whole
     * company.
     */
    public static function fromArray(array $data, ?array $principalIds = null): self
    {
        if ($principalIds === null && PrincipalScopeService::appliesTo(auth()->user())) {
            $principalIds = PrincipalScopeService::principalIds(auth()->user());
        }

        $month = filled($data['month'] ?? null) ? (int) $data['month'] : null;
        $year = filled($data['year'] ?? null) ? (int) $data['year'] : null;

        if ($month !== null && $year !== null) {
            // The dashboards select one month; widgets still get a date range.
            $startDate = Carbon::create($year, $month, 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();
        } elseif ($year !== null) {
            // A year on its own is the whole year.
            $startDate = Carbon::create($year, 1, 1)->startOfYear();
            $endDate = $startDate->copy()->endOfYear();
        } elseif ($month !== null) {
            // A month on its own falls in the current year.
            $startDate = Carbon::create(now()->year, $month, 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();
        } else {
            // No period chosen: the current year, which is what a reader assumes
            // a dashboard number means when no period is named.
            $startDate = Carbon::parse($data['start_date'] ?? now()->startOfYear());
            $endDate = Carbon::parse($data['end_date'] ?? now()->endOfYear());
        }

        return new self(
            startDate: $startDate,
            endDate: $endDate,
            userId: $data['user_id'] ?? null,
            territoryId: $data['territory_id'] ?? null,
            principalId: $data['principal_id'] ?? null,
            distributorId: $data['distributor_id'] ?? null,
            customerId: $data['customer_id'] ?? null,
            customerGroupId: $data['customer_group_id'] ?? null,
            segmentId: $data['segment_id'] ?? null,
            subSegmentId: $data['sub_segment_id'] ?? null,
            itemId: $data['item_id'] ?? null,
            leadId: $data['lead_id'] ?? null,
            leadStatus: $data['lead_status'] ?? null,
            leadSource: $data['lead_source'] ?? null,
            leadPriority: $data['lead_priority'] ?? null,
            leadConfidence: $data['lead_confidence'] ?? null,
            cdNcdType: $data['cd_ncd_type'] ?? null,
            userIds: $data['user_ids'] ?? [],
            principalIds: $principalIds,
            salesUserIds: SalesScopeService::userIds(),
        );
    }
}
