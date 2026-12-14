<?php

declare(strict_types=1);

namespace Linkxtr\Links\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Linkxtr\Links\Models\LinkCampaign;

/**
 * @extends Factory<LinkCampaign>
 */
final class LinkCampaignFactory extends Factory
{
    protected $model = LinkCampaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'name' => 'Campaign '.Str::upper(Str::random(4)),
            'slug' => 'camp-'.Str::lower(Str::random(8)),
            'description' => null,
            'utm_source' => 'newsletter',
            'utm_medium' => 'email',
            'utm_campaign' => 'launch',
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
