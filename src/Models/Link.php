<?php

declare(strict_types=1);

namespace Linkxtr\Links\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Database\Factories\LinkFactory;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Models\Concerns\HasOwnerRelation;
use Linkxtr\Links\Models\Concerns\HasTenantScope;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $tenant_id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property int|null $campaign_id
 * @property string $slug
 * @property string $destination_url
 * @property string|null $title
 * @property array<string, string|null>|null $utm_params
 * @property LinkStatus $status
 * @property RedirectType|null $redirect_type
 * @property CarbonInterface|null $expires_at
 * @property int|null $max_clicks
 * @property int $clicks_count
 * @property string|null $password_hash
 * @property array<string, mixed>|null $qr_options
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property-read LinkCampaign|null $campaign
 * @property-read Collection<int, LinkPixel> $pixels
 *
 * @method static Builder<static> active()
 * @method static Builder<static> expired()
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class Link extends Model
{
    /** @use HasFactory<LinkFactory> */
    use HasFactory;

    use HasOwnerRelation;
    use HasTenantScope;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'tenant_id',
        'owner_type',
        'owner_id',
        'campaign_id',
        'slug',
        'destination_url',
        'title',
        'utm_params',
        'status',
        'redirect_type',
        'expires_at',
        'max_clicks',
        'clicks_count',
        'password_hash',
        'qr_options',
        'created_by',
    ];

    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-links.table_names.links', 'links');

        return $table;
    }

    /**
     * @return BelongsTo<LinkCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(LinkCampaign::class, 'campaign_id');
    }

    /**
     * @return BelongsToMany<LinkPixel, $this>
     */
    public function pixels(): BelongsToMany
    {
        /** @var string $pivotTable */
        $pivotTable = config('laravel-links.table_names.link_pixel', 'link_pixel');

        return $this->belongsToMany(LinkPixel::class, $pivotTable, 'link_id', 'link_pixel_id')
            ->withTimestamps();
    }

    /**
     * @return HasMany<LinkClick, $this>
     */
    public function clicks(): HasMany
    {
        return $this->hasMany(LinkClick::class, 'link_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('status', LinkStatus::Active->value)
            ->where(function (Builder $subQuery): void {
                $subQuery->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpired(Builder $query): Builder
    {
        /** @var Builder<self> $expiredQuery */
        $expiredQuery = $query
            ->where('expires_at', '<=', now())
            ->whereNotNull('expires_at');

        return $expiredQuery;
    }

    public function toCachedLink(): CachedLink
    {
        $activePixels = $this->relationLoaded('pixels')
            ? $this->pixels->filter(static fn (LinkPixel $pixel): bool => $pixel->is_active)
            : $this->pixels()->where('is_active', true)->get();

        /** @var list<PixelPayload> $pixelPayloads */
        $pixelPayloads = $activePixels
            ->values()
            ->map(static fn (LinkPixel $pixel): PixelPayload => $pixel->toPayload())
            ->all();

        return new CachedLink(
            id: $this->id,
            uuid: $this->uuid,
            slug: $this->slug,
            destinationUrl: $this->destination_url,
            utmParams: $this->utm_params,
            status: $this->status->value,
            redirectType: ($this->redirect_type ?? RedirectType::Found302)->value,
            expiresAtTimestamp: $this->expires_at?->getTimestamp(),
            maxClicks: $this->max_clicks,
            clicksCount: $this->clicks_count,
            passwordHash: $this->password_hash,
            campaignId: $this->campaign_id,
            tenantId: $this->resolveTenantId(),
            pixels: $pixelPayloads,
        );
    }

    protected static function booted(): void
    {
        self::creating(function (self $link): void {
            $uuid = $link->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $link->uuid = (string) Str::uuid();
            }

            if ($link->redirect_type === null) {
                $defaultType = config('laravel-links.default_redirect_type');
                $link->redirect_type = (is_int($defaultType) ? RedirectType::tryFrom($defaultType) : null) ?? RedirectType::Found302;
            }

            if ($link->getAttribute('status') === null) {
                $link->status = LinkStatus::Active;
            }

            if ($link->getAttribute('clicks_count') === null) {
                $link->clicks_count = 0;
            }
        });

        self::saved(function (self $link): void {
            $link->flushCache();
        });

        self::deleted(function (self $link): void {
            $link->flushCache();
        });
    }

    protected static function newFactory(): LinkFactory
    {
        return LinkFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'utm_params' => 'array',
            'status' => LinkStatus::class,
            'redirect_type' => RedirectType::class,
            'expires_at' => 'datetime',
            'max_clicks' => 'integer',
            'clicks_count' => 'integer',
            'qr_options' => 'array',
            'created_by' => 'integer',
        ];
    }

    private function flushCache(): void
    {
        /** @var LinkCacheContract $cache */
        $cache = app(LinkCacheContract::class);
        $cache->forget($this->slug);

        $tenantId = $this->resolveTenantId();
        if ($tenantId !== null) {
            $cache->forget($tenantId.':'.$this->slug);
        }
    }
}
