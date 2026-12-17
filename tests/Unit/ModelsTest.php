<?php

declare(strict_types=1);

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkClick;
use Linkxtr\Links\Models\LinkPixel;
use Tests\Support\FakeOwner;

covers([
    Link::class,
    LinkCampaign::class,
    LinkPixel::class,
    LinkClick::class,
]);

test('models resolve configured table names, casts, and relationships', function (): void {
    Config::set('laravel-links.table_names.links', 'links');
    Config::set('laravel-links.table_names.link_campaigns', 'link_campaigns');
    Config::set('laravel-links.table_names.link_pixels', 'link_pixels');
    Config::set('laravel-links.table_names.link_clicks', 'link_clicks');

    $owner = FakeOwner::query()->create(['name' => 'Acme']);

    $campaign = LinkCampaign::factory()->create([
        'tenant_id' => 'tenant-a',
        'owner_type' => FakeOwner::class,
        'owner_id' => (string) $owner->id,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
    ])->refresh();

    $link = Link::factory()->create([
        'campaign_id' => $campaign->id,
        'tenant_id' => 'tenant-a',
        'owner_type' => FakeOwner::class,
        'owner_id' => (string) $owner->id,
        'utm_params' => ['utm_source' => 'docs'],
        'expires_at' => now()->addDays(2),
        'max_clicks' => 50,
        'clicks_count' => 3,
        'qr_options' => ['size' => 300],
        'created_by' => 7,
    ])->refresh();

    $pixel = LinkPixel::factory()->create([
        'tenant_id' => 'tenant-a',
        'owner_type' => FakeOwner::class,
        'owner_id' => (string) $owner->id,
    ])->refresh();

    $link->pixels()->attach($pixel);

    $click = LinkClick::factory()->create([
        'link_id' => $link->id,
        'campaign_id' => $campaign->id,
        'tenant_id' => 'tenant-a',
        'is_robot' => true,
        'is_qr_scan' => true,
        'created_at' => now(),
    ])->refresh();

    $rawLinkCast = new Link([
        'campaign_id' => '42',
        'max_clicks' => '10',
        'clicks_count' => '3',
        'created_by' => '7',
    ]);
    $rawClickCast = new LinkClick([
        'link_id' => '11',
        'campaign_id' => '22',
    ]);

    expect($rawLinkCast->campaign_id)->toBeInt()->toBe(42)
        ->and($rawLinkCast->max_clicks)->toBeInt()->toBe(10)
        ->and($rawLinkCast->clicks_count)->toBeInt()->toBe(3)
        ->and($rawLinkCast->created_by)->toBeInt()->toBe(7)
        ->and($rawClickCast->link_id)->toBeInt()->toBe(11)
        ->and($rawClickCast->campaign_id)->toBeInt()->toBe(22)
        ->and($link->getTable())->toBe('links')
        ->and($campaign->getTable())->toBe('link_campaigns')
        ->and($pixel->getTable())->toBe('link_pixels')
        ->and($click->getTable())->toBe('link_clicks')
        ->and($link->campaign_id)->toBeInt()
        ->and($link->utm_params)->toBe(['utm_source' => 'docs'])
        ->and($link->expires_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($link->max_clicks)->toBeInt()->toBe(50)
        ->and($link->clicks_count)->toBeInt()->toBe(3)
        ->and($link->qr_options)->toBe(['size' => 300])
        ->and($link->created_by)->toBeInt()->toBe(7)
        ->and($campaign->is_active)->toBeBool()->toBeTrue()
        ->and($campaign->starts_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($campaign->ends_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($click->link_id)->toBeInt()
        ->and($click->campaign_id)->toBeInt()
        ->and($click->is_robot)->toBeBool()->toBeTrue()
        ->and($click->is_qr_scan)->toBeBool()->toBeTrue()
        ->and($click->created_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($link->campaign())->toBeInstanceOf(BelongsTo::class)
        ->and($link->pixels())->toBeInstanceOf(BelongsToMany::class)
        ->and($link->clicks())->toBeInstanceOf(HasMany::class)
        ->and($link->owner())->toBeInstanceOf(MorphTo::class)
        ->and($campaign->links())->toBeInstanceOf(HasMany::class)
        ->and($campaign->clicks())->toBeInstanceOf(HasMany::class)
        ->and($campaign->owner())->toBeInstanceOf(MorphTo::class)
        ->and($pixel->links())->toBeInstanceOf(BelongsToMany::class)
        ->and($pixel->owner())->toBeInstanceOf(MorphTo::class)
        ->and($click->link())->toBeInstanceOf(BelongsTo::class)
        ->and($click->campaign())->toBeInstanceOf(BelongsTo::class)
        ->and($link->owner?->getKey())->toBe($owner->id)
        ->and($campaign->links)->toHaveCount(1)
        ->and($campaign->clicks)->toHaveCount(1)
        ->and($pixel->links)->toHaveCount(1)
        ->and($click->link->id)->toBe($link->id)
        ->and($click->campaign?->id)->toBe($campaign->id)
        ->and($click->device_type)->toBe(DeviceType::Desktop);
});

test('link model auto populates uuid, default redirect type, status, clicks_count, and handles eager vs lazy pixels', function (): void {
    Config::set('laravel-links.default_redirect_type', 308);

    $link = Link::query()->create([
        'uuid' => '',
        'slug' => 'auto-fields',
        'destination_url' => 'https://example.com/auto',
    ]);

    $withoutDefaultRedirect = config('laravel-links');
    unset($withoutDefaultRedirect['default_redirect_type']);
    Config::set('laravel-links', $withoutDefaultRedirect);

    $fallbackRedirectLink = Link::query()->create([
        'slug' => 'fallback-redirect',
        'destination_url' => 'https://example.com/fallback',
    ]);

    $activePixel = LinkPixel::factory()->create(['is_active' => true, 'provider' => PixelProvider::Ga4, 'pixel_id' => 'G-123']);
    $inactivePixel = LinkPixel::factory()->inactive()->create();
    $link->pixels()->attach([$activePixel->id, $inactivePixel->id]);

    expect($link->getAttributes()['uuid'])->toBeString()->not->toBeEmpty()
        ->and($link->redirect_type)->toBe(RedirectType::Permanent308)
        ->and($fallbackRedirectLink->redirect_type)->toBe(RedirectType::Found302)
        ->and($link->status)->toBe(LinkStatus::Active)
        ->and($link->clicks_count)->toBe(0);

    $nullRedirect = $link->replicate();
    $nullRedirect->id = 999;
    $nullRedirect->redirect_type = null;

    expect($nullRedirect->toCachedLink()->redirectType)->toBe(302);

    $eagerLink = Link::query()->with('pixels')->findOrFail($link->id);
    $extraPixel = LinkPixel::factory()->create(['is_active' => true, 'provider' => PixelProvider::Meta, 'pixel_id' => 'M-456']);
    $link->pixels()->attach($extraPixel->id);

    $eagerCached = $eagerLink->toCachedLink();
    expect($eagerCached->pixels)->toHaveCount(1)
        ->and($eagerCached->pixels[0]->id)->toBe($activePixel->id)
        ->and($eagerCached->redirectType)->toBe(308);

    $lazyCached = $link->fresh()?->toCachedLink();
    expect($lazyCached?->pixels)->toHaveCount(2)
        ->and($lazyCached?->redirectType)->toBe(308);
});

test('model scopes filter active, expired, and tenant records cleanly', function (): void {
    $active = Link::factory()->create(['tenant_id' => 't1', 'expires_at' => now()->addHour()]);
    Link::factory()->paused()->create(['tenant_id' => 't1']);
    $expired = Link::factory()->expired()->create(['tenant_id' => 't2']);

    $activeCampaign = LinkCampaign::factory()->create([
        'tenant_id' => 't1',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
    ]);
    LinkCampaign::factory()->inactive()->create(['tenant_id' => 't1']);
    LinkCampaign::factory()->create(['tenant_id' => 't1', 'starts_at' => now()->addDay()]);
    LinkCampaign::factory()->create(['tenant_id' => 't1', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

    $activePixel = LinkPixel::factory()->create(['is_active' => true, 'tenant_id' => 't1']);
    LinkPixel::factory()->inactive()->create(['tenant_id' => 't1']);

    expect(Link::query()->active()->pluck('id')->all())->toBe([$active->id])
        ->and(Link::query()->expired()->pluck('id')->all())->toBe([$expired->id])
        ->and(Link::query()->forTenant('t1')->count())->toBe(2)
        ->and(Link::query()->forTenant(null)->count())->toBe(3)
        ->and(Link::query()->forTenant('')->count())->toBe(3)
        ->and(LinkCampaign::query()->active()->pluck('id')->all())->toBe([$activeCampaign->id])
        ->and(LinkCampaign::query()->forTenant('t1')->count())->toBe(4)
        ->and(LinkPixel::query()->active()->pluck('id')->all())->toBe([$activePixel->id]);
});

test('tenancy column configuration and integer tenant attributes resolve cleanly', function (): void {
    Config::set('laravel-links.tenancy.column', 'created_by');

    $link = Link::factory()->create(['created_by' => 42]);
    $noTenant = Link::factory()->create(['created_by' => null]);

    expect($link->resolveTenantId())->toBe('42')
        ->and($noTenant->resolveTenantId())->toBeNull()
        ->and(Link::query()->forTenant('42')->pluck('id')->all())->toBe([$link->id]);
});

test('saving and deleting links or pixels invalidates cached entries', function (): void {
    $cache = app(LinkCacheContract::class);

    $link = Link::factory()->create([
        'slug' => 'cache-flush',
        'tenant_id' => 't1',
    ]);
    $pixel = LinkPixel::factory()->create();
    $link->pixels()->attach($pixel);

    $cached = $link->toCachedLink();
    $cache->put('cache-flush', $cached);
    $cache->put('t1:cache-flush', $cached);

    $pixel->update(['name' => 'Updated Pixel']);
    expect($cache->get('cache-flush'))->toBeNull()
        ->and($cache->get('t1:cache-flush'))->toBeNull();

    $cache->put('cache-flush', $cached);
    $cache->put('t1:cache-flush', $cached);

    $pixel->delete();
    expect($cache->get('cache-flush'))->toBeNull()
        ->and($cache->get('t1:cache-flush'))->toBeNull();

    $cache->put('cache-flush', $cached);
    $cache->put('t1:cache-flush', $cached);

    $link->update(['title' => 'New Title']);
    expect($cache->get('cache-flush'))->toBeNull()
        ->and($cache->get('t1:cache-flush'))->toBeNull();

    $cache->put('cache-flush', $cached);
    $cache->put('t1:cache-flush', $cached);

    $link->delete();
    expect($cache->get('cache-flush'))->toBeNull()
        ->and($cache->get('t1:cache-flush'))->toBeNull();
});

test('auto uuid generation works for campaign and pixel models when uuid is empty string', function (): void {
    $campaign = LinkCampaign::query()->create([
        'uuid' => '',
        'name' => 'Direct Campaign',
        'slug' => 'direct-campaign',
    ]);

    $pixel = LinkPixel::query()->create([
        'uuid' => '',
        'name' => 'Direct Pixel',
        'provider' => PixelProvider::Meta,
        'pixel_id' => '999',
    ]);

    $presetCampaign = LinkCampaign::query()->create([
        'uuid' => '11111111-1111-1111-1111-111111111111',
        'name' => 'Preset Campaign',
        'slug' => 'preset-campaign',
    ]);

    $presetPixel = LinkPixel::query()->create([
        'uuid' => '22222222-2222-2222-2222-222222222222',
        'name' => 'Preset Pixel',
        'provider' => PixelProvider::Meta,
        'pixel_id' => '888',
    ]);

    expect($campaign->getAttributes()['uuid'])->toBeString()->not->toBeEmpty()
        ->and($pixel->getAttributes()['uuid'])->toBeString()->not->toBeEmpty()
        ->and($presetCampaign->uuid)->toBe('11111111-1111-1111-1111-111111111111')
        ->and($presetPixel->uuid)->toBe('22222222-2222-2222-2222-222222222222');
});

test('campaign slugs are uniquely scoped per tenant including null tenant scope', function (): void {
    expect(Schema::hasIndex('link_campaigns', 'uq_link_campaigns_tenant_slug', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('link_campaigns', ['slug'], 'unique'))->toBeFalse();

    $tenantOne = LinkCampaign::factory()->create([
        'tenant_id' => 't1',
        'name' => 'Tenant One Launch',
        'slug' => 'q4-launch',
    ]);

    $tenantTwo = LinkCampaign::factory()->create([
        'tenant_id' => 't2',
        'name' => 'Tenant Two Launch',
        'slug' => 'q4-launch',
    ]);

    $unscoped = LinkCampaign::factory()->create([
        'tenant_id' => null,
        'name' => 'Unscoped Launch',
        'slug' => 'q4-launch',
    ]);

    expect($tenantOne->id)->not->toBe($tenantTwo->id)
        ->and($unscoped->id)->not->toBe($tenantOne->id);

    expect(static fn (): LinkCampaign => LinkCampaign::factory()->create([
        'tenant_id' => 't1',
        'slug' => 'q4-launch',
    ]))->toThrow(UniqueConstraintViolationException::class);

    $otherTenantOne = LinkCampaign::factory()->create([
        'tenant_id' => 't1',
        'slug' => 'other-slug',
    ]);

    expect(static fn (): bool => $otherTenantOne->update(['slug' => 'q4-launch']))
        ->toThrow(UniqueConstraintViolationException::class);

    $unscoped->update(['name' => 'Unscoped Launch Updated']);
    expect($unscoped->refresh()->name)->toBe('Unscoped Launch Updated');

    $caughtNullDuplicate = null;

    try {
        LinkCampaign::factory()->create([
            'tenant_id' => null,
            'name' => 'Duplicate Unscoped',
            'slug' => 'q4-launch',
        ]);
    } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
        $caughtNullDuplicate = $uniqueConstraintViolationException;
    }

    expect($caughtNullDuplicate)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($caughtNullDuplicate?->getConnectionName())->toBe($unscoped->getConnection()->getName())
        ->and($caughtNullDuplicate?->getBindings())->toBe(['q4-launch'])
        ->and($caughtNullDuplicate?->getSql())->toBe('select exists(select * from link_campaigns where tenant_id is null and slug = ?)')
        ->and($caughtNullDuplicate?->getMessage())->toContain("Duplicate campaign slug 'q4-launch' for null tenant scope.");

    $directNullDuplicate = null;

    try {
        (new LinkCampaign([
            'name' => 'Direct Model Duplicate',
            'slug' => 'q4-launch',
        ]))->save();
    } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
        $directNullDuplicate = $uniqueConstraintViolationException;
    }

    expect($directNullDuplicate)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($directNullDuplicate?->getConnectionName())->toBe('default');

    $otherUnscoped = LinkCampaign::factory()->create([
        'tenant_id' => null,
        'slug' => 'another-unscoped',
    ]);

    $caughtUpdateDuplicate = null;

    try {
        $otherUnscoped->update(['slug' => 'q4-launch']);
    } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
        $caughtUpdateDuplicate = $uniqueConstraintViolationException;
    }

    expect($caughtUpdateDuplicate)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($caughtUpdateDuplicate?->getConnectionName())->toBe($otherUnscoped->getConnection()->getName());

    expect(static fn (): bool => $tenantOne->update(['tenant_id' => null]))
        ->toThrow(UniqueConstraintViolationException::class);

    $unscoped->delete();

    expect(static fn (): LinkCampaign => LinkCampaign::factory()->create([
        'tenant_id' => null,
        'slug' => 'q4-launch',
    ]))->toThrow(UniqueConstraintViolationException::class);

    expect($unscoped->restore())->toBeTrue();

    LinkCampaign::creating(static function (LinkCampaign $campaign): void {
        if ($campaign->name === 'Filament Hook Tenant Campaign' && $campaign->getAttribute('tenant_id') === null) {
            $campaign->tenant_id = 't3';
        }
    });

    $hookedTenantCampaign = LinkCampaign::factory()->create([
        'tenant_id' => null,
        'name' => 'Filament Hook Tenant Campaign',
        'slug' => 'q4-launch',
    ]);

    expect($hookedTenantCampaign->tenant_id)->toBe('t3')
        ->and($hookedTenantCampaign->slug)->toBe('q4-launch');
});
