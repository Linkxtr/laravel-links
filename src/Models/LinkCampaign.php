<?php

declare(strict_types=1);

namespace Linkxtr\Links\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Linkxtr\Links\Database\Factories\LinkCampaignFactory;
use Linkxtr\Links\Models\Concerns\HasOwnerRelation;
use Linkxtr\Links\Models\Concerns\HasTenantScope;
use PDOException;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $tenant_id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property bool $is_active
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 *
 * @method static Builder<static> active()
 * @method static Builder<static> forTenant(?string $tenantId)
 */
final class LinkCampaign extends Model
{
    /** @use HasFactory<LinkCampaignFactory> */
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
        'slug',
        'description',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    public function getTable(): string
    {
        /** @var string $table */
        $table = config('laravel-links.table_names.link_campaigns', 'link_campaigns');

        return $table;
    }

    /**
     * @return HasMany<Link, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(Link::class, 'campaign_id');
    }

    /**
     * @return HasMany<LinkClick, $this>
     */
    public function clicks(): HasMany
    {
        return $this->hasMany(LinkClick::class, 'campaign_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(function (Builder $subQuery) use ($now): void {
                $subQuery->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $subQuery) use ($now): void {
                $subQuery->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $now);
            });
    }

    protected static function booted(): void
    {
        self::creating(function (self $campaign): void {
            $uuid = $campaign->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $campaign->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): LinkCampaignFactory
    {
        return LinkCampaignFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Enforce unscoped slug uniqueness before insert, after creating observers set tenant_id.
     *
     * @return array<mixed, mixed>
     */
    protected function getAttributesForInsert(): array
    {
        $this->assertUniqueNullTenantSlug();

        return parent::getAttributesForInsert();
    }

    /**
     * Enforce unscoped slug uniqueness before update, after updating observers run.
     *
     * @return array<string, mixed>
     */
    protected function getDirtyForUpdate(): array
    {
        $this->assertUniqueNullTenantSlug();

        return parent::getDirtyForUpdate();
    }

    /**
     * SQLite, MySQL, and PostgreSQL treat NULL values as distinct in composite unique indexes,
     * so we enforce (tenant_id = NULL, slug) uniqueness in PHP to keep all drivers consistent.
     */
    private function assertUniqueNullTenantSlug(): void
    {
        if ($this->tenant_id !== null) {
            return;
        }

        $query = self::withTrashed();

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        if ($query->whereNull('tenant_id')->where('slug', $this->slug)->exists()) {
            $connectionName = $this->getConnectionName() ?? 'default';
            $sql = "select exists(select * from {$this->getTable()} where tenant_id is null and slug = ?)";

            throw new UniqueConstraintViolationException(
                $connectionName,
                $sql,
                [$this->slug],
                new PDOException("Duplicate campaign slug '{$this->slug}' for null tenant scope."),
            );
        }
    }
}
