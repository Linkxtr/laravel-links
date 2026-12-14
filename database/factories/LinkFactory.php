<?php

declare(strict_types=1);

namespace Linkxtr\Links\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;

/**
 * @extends Factory<Link>
 */
final class LinkFactory extends Factory
{
    protected $model = Link::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'campaign_id' => null,
            'slug' => Str::lower(Str::random(8)),
            'destination_url' => 'https://example.com/'.Str::random(5),
            'title' => null,
            'utm_params' => null,
            'status' => LinkStatus::Active,
            'redirect_type' => RedirectType::Found302,
            'expires_at' => null,
            'max_clicks' => null,
            'clicks_count' => 0,
            'password_hash' => null,
            'qr_options' => null,
            'created_by' => null,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LinkStatus::Paused,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LinkStatus::Archived,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subDay(),
        ]);
    }

    public function limitReached(int $limit = 10): static
    {
        return $this->state(fn (array $attributes): array => [
            'max_clicks' => $limit,
            'clicks_count' => $limit,
        ]);
    }

    public function withPassword(string $password = 'secret123'): static
    {
        return $this->state(fn (array $attributes): array => [
            'password_hash' => Hash::make($password),
        ]);
    }

    public function forCampaign(?LinkCampaign $campaign = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'campaign_id' => $campaign instanceof LinkCampaign ? $campaign->id : LinkCampaign::factory(),
        ]);
    }
}
