<?php

declare(strict_types=1);

namespace Linkxtr\Links\DTOs;

use Carbon\Carbon;
use Linkxtr\Links\Enums\LinkStatus;

final readonly class CachedLink
{
    /**
     * @param  array<string, string|null>|null  $utmParams
     * @param  list<PixelPayload>  $pixels
     */
    public function __construct(
        public int $id,
        public string $uuid,
        public string $slug,
        public string $destinationUrl,
        public ?array $utmParams,
        public string $status,
        public int $redirectType,
        public ?int $expiresAtTimestamp,
        public ?int $maxClicks,
        public int $clicksCount,
        public ?string $passwordHash,
        public ?int $campaignId = null,
        public ?string $tenantId = null,
        public array $pixels = [],
    ) {}

    public function isActive(): bool
    {
        return $this->status === LinkStatus::Active->value;
    }

    public function isExpired(): bool
    {
        return $this->expiresAtTimestamp !== null && $this->expiresAtTimestamp <= Carbon::now()
            ->getTimestamp();
    }

    public function isLimitReached(): bool
    {
        return $this->maxClicks !== null && $this->clicksCount >= $this->maxClicks;
    }

    public function isPasswordProtected(): bool
    {
        return $this->passwordHash !== null && $this->passwordHash !== '';
    }

    public function hasPixels(): bool
    {
        return $this->pixels !== [];
    }
}
