<?php

declare(strict_types=1);

namespace Linkxtr\Links\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkClick;

final class ProcessLinkClickJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{
     *     link_id: int,
     *     slug: string,
     *     campaign_id: ?int,
     *     tenant_id: ?string,
     *     max_clicks: ?int,
     *     ip_hash: string,
     *     ip_address: ?string,
     *     user_agent: ?string,
     *     headers: array<string, mixed>,
     *     referrer: ?string,
     *     is_qr_scan: bool,
     *     clicked_at: string
     * }  $payload
     */
    public function __construct(
        public array $payload,
    ) {}

    public function handle(
        GeoDetectorContract $geoDetector,
        DeviceDetectorContract $deviceDetector,
        LinkCacheContract $linkCache,
    ): void {
        $geo = $geoDetector->detect($this->payload['headers'], $this->payload['ip_address']);
        $device = $deviceDetector->detect($this->payload['user_agent'] ?? '');
        $referrerDomain = $this->extractReferrerDomain($this->payload['referrer']);

        DB::transaction(function () use ($geo, $device, $referrerDomain): void {
            LinkClick::query()->create([
                'link_id' => $this->payload['link_id'],
                'campaign_id' => $this->payload['campaign_id'],
                'tenant_id' => $this->payload['tenant_id'],
                'ip_hash' => $this->payload['ip_hash'],
                'country_code' => $geo->countryCode,
                'city' => $geo->city,
                'device_type' => $device->deviceType->value,
                'os' => $device->os,
                'browser' => $device->browser,
                'referrer_domain' => $referrerDomain,
                'referrer_url' => $this->payload['referrer'],
                'is_robot' => $device->isRobot,
                'is_qr_scan' => $this->payload['is_qr_scan'],
                'created_at' => $this->payload['clicked_at'],
            ]);

            Link::query()
                ->where('id', $this->payload['link_id'])
                ->increment('clicks_count');
        });

        if ($this->payload['max_clicks'] !== null) {
            $linkCache->forget($this->payload['slug']);

            $tenantId = $this->payload['tenant_id'];
            if ($tenantId !== null && $tenantId !== '') {
                $linkCache->forget($tenantId.':'.$this->payload['slug']);
            }
        }
    }

    private function extractReferrerDomain(?string $referrer): ?string
    {
        if ($referrer === null) {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : null;
    }
}
