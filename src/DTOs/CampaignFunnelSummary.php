<?php

declare(strict_types=1);

namespace Linkxtr\Links\DTOs;

final readonly class CampaignFunnelSummary
{
    public function __construct(
        public int $campaignId,
        public string $campaignName,
        public string $campaignSlug,
        public int $totalLinks,
        public int $totalClicks,
        public int $uniqueVisitors,
        public int $qrScans,
        public int $humanClicks,
        public int $botClicks,
    ) {}
}
