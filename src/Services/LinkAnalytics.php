<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Linkxtr\Links\DTOs\CampaignFunnelSummary;
use Linkxtr\Links\DTOs\CountryLinkMatrixRow;
use Linkxtr\Links\DTOs\DailyClicksPoint;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkClick;
use stdClass;

final class LinkAnalytics
{
    /**
     * Aggregate clicks, unique visitors, and QR scans grouped by calendar day (YYYY-MM-DD).
     *
     * @return Collection<int, DailyClicksPoint>
     */
    public function clicksPerDay(
        ?int $linkId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        $query = LinkClick::applyTenantFilter(LinkClick::query(), $tenantId)
            ->when($linkId !== null, static fn (Builder $builder): Builder => $builder->where('link_id', $linkId))
            ->when($from instanceof CarbonInterface, static fn (Builder $builder): Builder => $builder->where('created_at', '>=', $from))
            ->when($to instanceof CarbonInterface, static fn (Builder $builder): Builder => $builder->where('created_at', '<=', $to))
            ->orderBy('created_at');

        /** @var Collection<int, LinkClick> $clicks */
        $clicks = $query->get(['created_at', 'ip_hash', 'is_qr_scan']);

        /** @var array<string, int> $totals */
        $totals = [];
        /** @var array<string, array<string, string>> $visitors */
        $visitors = [];
        /** @var array<string, int> $qrCounts */
        $qrCounts = [];

        foreach ($clicks as $click) {
            $date = $click->created_at->toDateString();
            $totals[$date] = ($totals[$date] ?? 0) + 1;
            $visitors[$date][$click->ip_hash] = $click->ip_hash;

            if ($click->is_qr_scan) {
                $qrCounts[$date] = ($qrCounts[$date] ?? 0) + 1;
            }
        }

        $points = [];
        foreach ($totals as $date => $total) {
            $points[] = new DailyClicksPoint(
                date: $date,
                totalClicks: $total,
                uniqueVisitors: count($visitors[$date]),
                qrScans: $qrCounts[$date] ?? 0,
            );
        }

        return new Collection($points);
    }

    /**
     * Aggregate clicks and unique visitors by country code and link.
     *
     * @return Collection<int, CountryLinkMatrixRow>
     */
    public function countryByLinkMatrix(
        ?int $linkId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        /** @var string $clicksTable */
        $clicksTable = config('laravel-links.table_names.link_clicks', 'link_clicks');
        /** @var string $linksTable */
        $linksTable = config('laravel-links.table_names.links', 'links');

        $tenancyColumn = $this->resolveTenancyColumn();

        $colCountry = $clicksTable.'.country_code';
        $colLinkId = $clicksTable.'.link_id';
        $colSlug = $linksTable.'.slug';

        $query = DB::table($clicksTable)
            ->join($linksTable, $linksTable.'.id', '=', $colLinkId)
            ->select([$colCountry, $colLinkId, $colSlug])
            ->selectRaw('COUNT(*) as total_clicks, COUNT(DISTINCT ip_hash) as unique_visitors')
            ->groupBy($colCountry, $colLinkId, $colSlug)
            ->orderByDesc('total_clicks')
            ->orderBy($colLinkId)
            ->orderBy($colCountry);

        if ($linkId !== null) {
            $query->where($clicksTable.'.link_id', $linkId);
        }

        if ($from instanceof CarbonInterface) {
            $query->where($clicksTable.'.created_at', '>=', $from);
        }

        if ($to instanceof CarbonInterface) {
            $query->where($clicksTable.'.created_at', '<=', $to);
        }

        if ($tenantId !== null && $tenantId !== '') {
            $query->where($clicksTable.'.'.$tenancyColumn, $tenantId);
        }

        return $query->get()->map(static function (stdClass $row): CountryLinkMatrixRow {
            /** @var string|null $rawCountry */
            $rawCountry = $row->country_code;
            $countryCode = is_string($rawCountry) && $rawCountry !== '' ? $rawCountry : 'UNKNOWN';

            /** @var int|string $rawLinkId */
            $rawLinkId = $row->link_id;
            /** @var string $slug */
            $slug = $row->slug;
            /** @var int|string $rawTotal */
            $rawTotal = $row->total_clicks;
            /** @var int|string $rawUnique */
            $rawUnique = $row->unique_visitors;

            return new CountryLinkMatrixRow(
                countryCode: $countryCode,
                linkId: intval($rawLinkId),
                slug: $slug,
                totalClicks: intval($rawTotal),
                uniqueVisitors: intval($rawUnique),
            );
        })->values();
    }

    /**
     * Compare campaign performance across all campaigns including human vs bot and QR attribution.
     *
     * @return Collection<int, CampaignFunnelSummary>
     */
    public function campaignFunnelComparison(
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?string $tenantId = null,
    ): Collection {
        /** @var Collection<int, LinkCampaign> $campaigns */
        $campaigns = LinkCampaign::applyTenantFilter(LinkCampaign::query(), $tenantId)
            ->withCount('links')
            ->orderBy('id')
            ->get();

        $clicksQuery = LinkClick::applyTenantFilter(LinkClick::query(), $tenantId)
            ->when($from instanceof CarbonInterface, static fn (Builder $builder): Builder => $builder->where('created_at', '>=', $from))
            ->when($to instanceof CarbonInterface, static fn (Builder $builder): Builder => $builder->where('created_at', '<=', $to))
            ->whereNotNull('campaign_id');

        /** @var Collection<int, LinkClick> $clicks */
        $clicks = $clicksQuery->get(['campaign_id', 'ip_hash', 'is_robot', 'is_qr_scan']);

        /** @var array<int, int> $totals */
        $totals = [];
        /** @var array<int, array<string, string>> $visitors */
        $visitors = [];
        /** @var array<int, int> $qrCounts */
        $qrCounts = [];
        /** @var array<int, int> $humanCounts */
        $humanCounts = [];
        /** @var array<int, int> $botCounts */
        $botCounts = [];

        foreach ($clicks as $click) {
            /** @var int $campaignId */
            $campaignId = $click->campaign_id;
            $totals[$campaignId] = ($totals[$campaignId] ?? 0) + 1;
            $visitors[$campaignId][$click->ip_hash] = $click->ip_hash;

            if ($click->is_qr_scan) {
                $qrCounts[$campaignId] = ($qrCounts[$campaignId] ?? 0) + 1;
            }

            if ($click->is_robot) {
                $botCounts[$campaignId] = ($botCounts[$campaignId] ?? 0) + 1;
            } else {
                $humanCounts[$campaignId] = ($humanCounts[$campaignId] ?? 0) + 1;
            }
        }

        return $campaigns->map(static function (LinkCampaign $campaign) use ($totals, $visitors, $qrCounts, $humanCounts, $botCounts): CampaignFunnelSummary {
            /** @var int|string $rawLinksCount */
            $rawLinksCount = $campaign->getAttribute('links_count');

            return new CampaignFunnelSummary(
                campaignId: $campaign->id,
                campaignName: $campaign->name,
                campaignSlug: $campaign->slug,
                totalLinks: intval($rawLinksCount),
                totalClicks: $totals[$campaign->id] ?? 0,
                uniqueVisitors: count($visitors[$campaign->id] ?? []),
                qrScans: $qrCounts[$campaign->id] ?? 0,
                humanClicks: $humanCounts[$campaign->id] ?? 0,
                botClicks: $botCounts[$campaign->id] ?? 0,
            );
        })->sortByDesc('totalClicks')->values();
    }

    private function resolveTenancyColumn(): string
    {
        $configured = config('laravel-links.tenancy.column');

        return is_string($configured) && $configured !== '' ? $configured : 'tenant_id';
    }
}
