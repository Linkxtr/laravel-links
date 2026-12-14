<?php

declare(strict_types=1);

namespace Linkxtr\Links\DTOs;

final readonly class CountryLinkMatrixRow
{
    public function __construct(
        public string $countryCode,
        public int $linkId,
        public string $slug,
        public int $totalClicks,
        public int $uniqueVisitors,
    ) {}
}
