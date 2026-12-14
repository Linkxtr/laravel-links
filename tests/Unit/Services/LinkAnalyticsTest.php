<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Linkxtr\Links\DTOs\CampaignFunnelSummary;
use Linkxtr\Links\DTOs\CountryLinkMatrixRow;
use Linkxtr\Links\DTOs\DailyClicksPoint;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkClick;
use Linkxtr\Links\Services\LinkAnalytics;

covers([LinkAnalytics::class]);

test('clicksPerDay aggregates total clicks, unique visitors, and qr scans with date and link filters', function (): void {
    $analytics = app(LinkAnalytics::class);
    $linkA = Link::factory()->create(['slug' => 'a', 'tenant_id' => 't1']);
    $linkB = Link::factory()->create(['slug' => 'b', 'tenant_id' => 't2']);

    $before = CarbonImmutable::parse('2026-12-09 23:59:59');
    $day1 = CarbonImmutable::parse('2026-12-10 10:00:00');
    $day2 = CarbonImmutable::parse('2026-12-11 14:00:00');
    $after = CarbonImmutable::parse('2026-12-12 00:00:01');

    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('0', 64), 'is_qr_scan' => false, 'created_at' => $before]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('a', 64), 'is_qr_scan' => true, 'created_at' => $day1]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('b', 64), 'is_qr_scan' => true, 'created_at' => $day1->addMinutes(5)]);
    LinkClick::factory()->create(['link_id' => $linkB->id, 'tenant_id' => 't2', 'ip_hash' => str_repeat('c', 64), 'is_qr_scan' => false, 'created_at' => $day2]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('d', 64), 'is_qr_scan' => false, 'created_at' => $after]);

    $all = $analytics->clicksPerDay();
    expect($all)->toHaveCount(4)
        ->and($all[0])->toEqual(new DailyClicksPoint('2026-12-09', 1, 1, 0))
        ->and($all[1])->toEqual(new DailyClicksPoint('2026-12-10', 2, 2, 2))
        ->and($all[2])->toEqual(new DailyClicksPoint('2026-12-11', 1, 1, 0))
        ->and($all[3])->toEqual(new DailyClicksPoint('2026-12-12', 1, 1, 0));

    $filtered = $analytics->clicksPerDay(
        linkId: $linkA->id,
        from: $day1->startOfDay(),
        to: $day1->endOfDay(),
        tenantId: 't1',
    );
    expect($filtered)->toHaveCount(1)
        ->and($filtered[0])->toEqual(new DailyClicksPoint('2026-12-10', 2, 2, 2));
});

test('countryByLinkMatrix aggregates and sorts clicks and unique visitors by country and link', function (): void {
    Config::set('laravel-links.tenancy.column', '');
    $analytics = app(LinkAnalytics::class);

    $linkA = Link::factory()->create(['slug' => 'alpha', 'tenant_id' => 't1']);
    $linkB = Link::factory()->create(['slug' => 'beta', 'tenant_id' => 't1']);
    $linkC = Link::factory()->create(['slug' => 'gamma', 'tenant_id' => 't2']);

    $before = CarbonImmutable::parse('2026-12-11 23:59:59');
    $now = CarbonImmutable::parse('2026-12-12 09:00:00');
    $after = CarbonImmutable::parse('2026-12-13 00:00:01');

    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => 'US', 'ip_hash' => str_repeat('1', 64), 'created_at' => $before]);
    LinkClick::factory()->create(['link_id' => $linkB->id, 'tenant_id' => 't1', 'country_code' => 'US', 'ip_hash' => str_repeat('5', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => 'US', 'ip_hash' => str_repeat('1', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => 'US', 'ip_hash' => str_repeat('2', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't2', 'country_code' => 'US', 'ip_hash' => str_repeat('9', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => 'CA', 'ip_hash' => str_repeat('3', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => null, 'ip_hash' => str_repeat('4', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => '', 'ip_hash' => str_repeat('7', 64), 'created_at' => $now]);
    LinkClick::factory()->create(['link_id' => $linkA->id, 'tenant_id' => 't1', 'country_code' => 'FR', 'ip_hash' => str_repeat('8', 64), 'created_at' => $after]);
    LinkClick::factory()->create(['link_id' => $linkC->id, 'tenant_id' => 't2', 'country_code' => 'EG', 'ip_hash' => str_repeat('6', 64), 'created_at' => $after]);

    $all = $analytics->countryByLinkMatrix();
    expect($all)->toHaveCount(7)
        ->and($all[0])->toEqual(new CountryLinkMatrixRow('US', $linkA->id, 'alpha', 4, 3))
        ->and($all[1])->toEqual(new CountryLinkMatrixRow('UNKNOWN', $linkA->id, 'alpha', 1, 1))
        ->and($all[2])->toEqual(new CountryLinkMatrixRow('UNKNOWN', $linkA->id, 'alpha', 1, 1))
        ->and($all[3])->toEqual(new CountryLinkMatrixRow('CA', $linkA->id, 'alpha', 1, 1))
        ->and($all[4])->toEqual(new CountryLinkMatrixRow('FR', $linkA->id, 'alpha', 1, 1))
        ->and($all[5])->toEqual(new CountryLinkMatrixRow('US', $linkB->id, 'beta', 1, 1))
        ->and($all[6])->toEqual(new CountryLinkMatrixRow('EG', $linkC->id, 'gamma', 1, 1));

    Config::set('laravel-links.tenancy.column', 'tenant_id');
    $scoped = $analytics->countryByLinkMatrix(
        linkId: $linkA->id,
        from: $now->startOfDay(),
        to: $now->endOfDay(),
        tenantId: 't1',
    );
    expect($scoped)->toHaveCount(4)
        ->and($scoped[0])->toEqual(new CountryLinkMatrixRow('US', $linkA->id, 'alpha', 2, 2))
        ->and($scoped[1])->toEqual(new CountryLinkMatrixRow('UNKNOWN', $linkA->id, 'alpha', 1, 1))
        ->and($scoped[2])->toEqual(new CountryLinkMatrixRow('UNKNOWN', $linkA->id, 'alpha', 1, 1))
        ->and($scoped[3])->toEqual(new CountryLinkMatrixRow('CA', $linkA->id, 'alpha', 1, 1));

    Config::set('laravel-links.tenancy.column', '');
    expect($analytics->countryByLinkMatrix(tenantId: 't1'))->toHaveCount(6);

    Config::set('laravel-links.tenancy.column', 'country_code');
    expect($analytics->countryByLinkMatrix(tenantId: 'US'))->toHaveCount(2);

    Config::set('laravel-links.tenancy.column', 123);
    expect($analytics->countryByLinkMatrix(tenantId: 't1'))->toHaveCount(6)
        ->and($analytics->countryByLinkMatrix(tenantId: ''))->toHaveCount(7);
});

test('campaignFunnelComparison summarizes campaign links, human vs bot clicks, and qr scans with date filtering', function (): void {
    $analytics = app(LinkAnalytics::class);

    $camp1 = LinkCampaign::factory()->create(['name' => 'Spring', 'slug' => 'spring', 'tenant_id' => 't1']);
    $camp2 = LinkCampaign::factory()->create(['name' => 'Winter', 'slug' => 'winter', 'tenant_id' => 't1']);
    LinkCampaign::factory()->create(['name' => 'OtherTenant', 'slug' => 'other', 'tenant_id' => 't2']);

    $link1 = Link::factory()->create(['campaign_id' => $camp1->id, 'tenant_id' => 't1']);
    $link2 = Link::factory()->create(['campaign_id' => $camp1->id, 'tenant_id' => 't1']);
    $link3 = Link::factory()->create(['campaign_id' => $camp2->id, 'tenant_id' => 't1']);

    $t = CarbonImmutable::parse('2026-12-14 12:00:00');
    LinkClick::factory()->create(['link_id' => $link1->id, 'campaign_id' => $camp1->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('z', 64), 'is_qr_scan' => true, 'is_robot' => false, 'created_at' => $t->subDay()]);
    LinkClick::factory()->create(['link_id' => $link1->id, 'campaign_id' => $camp1->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('a', 64), 'is_qr_scan' => true, 'is_robot' => false, 'created_at' => $t]);
    LinkClick::factory()->create(['link_id' => $link2->id, 'campaign_id' => $camp1->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('b', 64), 'is_qr_scan' => true, 'is_robot' => true, 'created_at' => $t]);
    LinkClick::factory()->create(['link_id' => $link2->id, 'campaign_id' => $camp1->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('e', 64), 'is_qr_scan' => false, 'is_robot' => true, 'created_at' => $t]);
    LinkClick::factory()->create(['link_id' => $link1->id, 'campaign_id' => $camp1->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('a', 64), 'is_qr_scan' => false, 'is_robot' => false, 'created_at' => $t]);
    LinkClick::factory()->create(['link_id' => $link3->id, 'campaign_id' => $camp2->id, 'tenant_id' => 't1', 'ip_hash' => str_repeat('c', 64), 'is_qr_scan' => false, 'is_robot' => true, 'created_at' => $t->addDay()]);

    $unfiltered = $analytics->campaignFunnelComparison();
    expect($unfiltered)->toHaveCount(3)
        ->and($unfiltered[0])->toEqual(new CampaignFunnelSummary($camp1->id, 'Spring', 'spring', 2, 5, 4, 3, 3, 2));

    $comparison = $analytics->campaignFunnelComparison(
        from: $t->startOfDay(),
        to: $t->endOfDay(),
        tenantId: 't1',
    );

    expect($comparison)->toHaveCount(2)
        ->and($comparison[0])->toEqual(new CampaignFunnelSummary($camp1->id, 'Spring', 'spring', 2, 4, 3, 2, 2, 2))
        ->and($comparison[1])->toEqual(new CampaignFunnelSummary($camp2->id, 'Winter', 'winter', 1, 0, 0, 0, 0, 0));
});
