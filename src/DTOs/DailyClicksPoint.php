<?php

declare(strict_types=1);

namespace Linkxtr\Links\DTOs;

final readonly class DailyClicksPoint
{
    public function __construct(
        public string $date,
        public int $totalClicks,
        public int $uniqueVisitors,
        public int $qrScans,
    ) {}
}
