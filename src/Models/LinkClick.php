<?php

declare(strict_types=1);

namespace Linkxtr\Links\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Linkxtr\Links\Database\Factories\LinkClickFactory;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Models\Concerns\HasTenantScope;

/**
 * @property int $id
 * @property int $link_id
 * @property int|null $campaign_id
 * @property string|null $tenant_id
 * @property string $ip_hash
 * @property string|null $country_code
 * @property string|null $city
 * @property DeviceType $device_type
 * @property string|null $os
 * @property string|null $browser
 * @property string|null $referrer_domain
 * @property string|null $referrer_url
 * @property bool $is_robot
 * @property bool $is_qr_scan
 * @property CarbonInterface $created_at
 * @property-read Link $link
 * @property-read LinkCampaign|null $campaign
 *
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class LinkClick extends Model
{
    /** @use HasFactory<LinkClickFactory> */
    use HasFactory;

    use HasTenantScope;

    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'link_id',
        'campaign_id',
        'tenant_id',
        'ip_hash',
        'country_code',
        'city',
        'device_type',
        'os',
        'browser',
        'referrer_domain',
        'referrer_url',
        'is_robot',
        'is_qr_scan',
        'created_at',
    ];

    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-links.table_names.link_clicks', 'link_clicks');

        return $table;
    }

    /**
     * @return BelongsTo<Link, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class, 'link_id');
    }

    /**
     * @return BelongsTo<LinkCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(LinkCampaign::class, 'campaign_id');
    }

    protected static function newFactory(): LinkClickFactory
    {
        return LinkClickFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'link_id' => 'integer',
            'campaign_id' => 'integer',
            'device_type' => DeviceType::class,
            'is_robot' => 'boolean',
            'is_qr_scan' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
