<?php

declare(strict_types=1);

namespace Linkxtr\Links\DTOs;

use Linkxtr\Links\Enums\PixelProvider;

final readonly class PixelPayload
{
    public function __construct(
        public int $id,
        public string $name,
        public PixelProvider $provider,
        public string $pixelId,
        public ?string $customScript = null,
    ) {}
}
