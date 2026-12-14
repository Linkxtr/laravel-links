<?php

declare(strict_types=1);

namespace Linkxtr\Links\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Database\Factories\LinkPixelFactory;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Models\Concerns\HasOwnerRelation;
use Linkxtr\Links\Models\Concerns\HasTenantScope;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $tenant_id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $name
 * @property PixelProvider $provider
 * @property string $pixel_id
 * @property string|null $custom_script
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 *
 * @method static Builder<static> active()
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class LinkPixel extends Model
{
    /** @use HasFactory<LinkPixelFactory> */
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
        'name',
        'provider',
        'pixel_id',
        'custom_script',
        'is_active',
    ];

    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-links.table_names.link_pixels', 'link_pixels');

        return $table;
    }

    /**
     * @return BelongsToMany<Link, $this>
     */
    public function links(): BelongsToMany
    {
        /** @var string $pivotTable */
        $pivotTable = config('laravel-links.table_names.link_pixel', 'link_pixel');

        return $this->belongsToMany(Link::class, $pivotTable, 'link_pixel_id', 'link_id')
            ->withTimestamps();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function toPayload(): PixelPayload
    {
        return new PixelPayload(
            id: $this->id,
            name: $this->name,
            provider: $this->provider,
            pixelId: $this->pixel_id,
            customScript: $this->custom_script,
        );
    }

    protected static function booted(): void
    {
        self::creating(function (self $pixel): void {
            $uuid = $pixel->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $pixel->uuid = (string) Str::uuid();
            }
        });

        self::saved(function (self $pixel): void {
            $pixel->flushRelatedLinkCaches();
        });

        self::deleted(function (self $pixel): void {
            $pixel->flushRelatedLinkCaches();
        });
    }

    protected static function newFactory(): LinkPixelFactory
    {
        return LinkPixelFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PixelProvider::class,
            'is_active' => 'boolean',
        ];
    }

    private function flushRelatedLinkCaches(): void
    {
        /** @var LinkCacheContract $cache */
        $cache = app(LinkCacheContract::class);

        $this->links()->get()->each(static function (Link $link) use ($cache): void {
            $cache->forget($link->slug);

            $tenantId = $link->resolveTenantId();
            if ($tenantId !== null) {
                $cache->forget($tenantId.':'.$link->slug);
            }
        });
    }
}
