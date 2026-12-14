<?php

declare(strict_types=1);

namespace Linkxtr\Links\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkClick;

/**
 * @extends Factory<LinkClick>
 */
final class LinkClickFactory extends Factory
{
    protected $model = LinkClick::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'link_id' => Link::factory(),
            'campaign_id' => null,
            'tenant_id' => null,
            'ip_hash' => hash('sha256', (string) Str::uuid()),
            'country_code' => 'US',
            'city' => 'San Francisco',
            'device_type' => DeviceType::Desktop,
            'os' => 'macOS',
            'browser' => 'Chrome',
            'referrer_domain' => 'google.com',
            'referrer_url' => 'https://google.com/search?q=linkxtr',
            'is_robot' => false,
            'is_qr_scan' => false,
            'created_at' => now(),
        ];
    }

    public function qrScan(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_qr_scan' => true,
        ]);
    }

    public function bot(): static
    {
        return $this->state(fn (array $attributes): array => [
            'device_type' => DeviceType::Bot,
            'os' => null,
            'browser' => null,
            'is_robot' => true,
        ]);
    }
}
