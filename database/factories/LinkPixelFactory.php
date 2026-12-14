<?php

declare(strict_types=1);

namespace Linkxtr\Links\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\LinkPixel;

/**
 * @extends Factory<LinkPixel>
 */
final class LinkPixelFactory extends Factory
{
    protected $model = LinkPixel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'name' => 'Pixel '.Str::upper(Str::random(4)),
            'provider' => PixelProvider::Meta,
            'pixel_id' => '123456789012345',
            'custom_script' => null,
            'is_active' => true,
        ];
    }

    public function tiktok(string $pixelId = 'TT12345678'): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider' => PixelProvider::TikTok,
            'pixel_id' => $pixelId,
        ]);
    }

    public function ga4(string $measurementId = 'G-XXXXXXXXXX'): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider' => PixelProvider::Ga4,
            'pixel_id' => $measurementId,
        ]);
    }

    public function snapchat(string $pixelId = 'snap-1234-5678'): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider' => PixelProvider::Snapchat,
            'pixel_id' => $pixelId,
        ]);
    }

    public function custom(string $script = '<script>window.__customPixel = true;</script>'): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider' => PixelProvider::Custom,
            'pixel_id' => 'custom-'.Str::lower(Str::random(6)),
            'custom_script' => $script,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
