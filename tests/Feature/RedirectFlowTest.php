<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Http\Controllers\RedirectController;
use Linkxtr\Links\Jobs\ProcessLinkClickJob;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkClick;
use Linkxtr\Links\Models\LinkPixel;

covers([RedirectController::class]);

test('missing slug returns 404 and inactive, expired, or limit-reached links return 410', function (): void {
    $this->get('/l/does-not-exist')->assertNotFound();

    Link::factory()->paused()->create(['slug' => 'paused-slug']);
    $this->get('/l/paused-slug')->assertStatus(410);

    Link::factory()->archived()->create(['slug' => 'archived-slug']);
    $this->get('/l/archived-slug')->assertStatus(410);

    Link::factory()->expired()->create(['slug' => 'expired-slug']);
    $this->get('/l/expired-slug')->assertStatus(410);

    Link::factory()->limitReached(3)->create(['slug' => 'limited-slug']);
    $this->get('/l/limited-slug')->assertStatus(410);
});

test('redirects with configured status codes, merges UTMs, logs click, and attributes QR scans', function (RedirectType $type): void {
    Config::set('laravel-links.privacy.ip_hash_salt', 'custom-privacy-salt');

    $campaign = LinkCampaign::factory()->create();
    $link = Link::factory()->forCampaign($campaign)->create([
        'slug' => 'redir-'.$type->value,
        'destination_url' => 'https://target.example.com/landing?ref=email',
        'utm_params' => ['utm_source' => 'linkxtr', 'utm_campaign' => 'wave2'],
        'redirect_type' => $type,
    ]);

    $response = $this->withHeaders([
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120.0.0.0',
        'Referer' => 'https://news.ycombinator.com/item?id=1',
        'CF-IPCountry' => 'DE',
        'CF-IPCity' => 'Munich',
    ])->get('/l/redir-'.$type->value.'?src=qr');

    $response->assertStatus($type->value)
        ->assertRedirect('https://target.example.com/landing?ref=email&utm_source=linkxtr&utm_campaign=wave2');

    $click = LinkClick::query()->firstOrFail();
    expect($click->link_id)->toBe($link->id)
        ->and($click->campaign_id)->toBe($campaign->id)
        ->and($click->country_code)->toBe('DE')
        ->and($click->city)->toBe('Munich')
        ->and($click->referrer_domain)->toBe('news.ycombinator.com')
        ->and($click->is_qr_scan)->toBeTrue()
        ->and($click->ip_hash)->toHaveLength(64)
        ->and($link->refresh()->clicks_count)->toBe(1);
})->with([
    '301 permanent' => [RedirectType::Permanent301],
    '302 found' => [RedirectType::Found302],
    '307 temporary' => [RedirectType::Temporary307],
    '308 permanent' => [RedirectType::Permanent308],
]);

test('click job respects custom queue connection, queue name, and salt fallbacks', function (): void {
    Carbon::setTestNow('2026-12-14 12:00:00');
    Queue::fake();

    Config::set('laravel-links.privacy.ip_hash_salt', '');
    Config::set('laravel-links.queue.connection', 'sync');
    Config::set('laravel-links.queue.name', 'analytics');

    Link::factory()->create([
        'slug' => 'queued-slug',
        'destination_url' => 'https://example.com/queued',
    ]);

    $this->withHeaders(['User-Agent' => 'TestAgent/1.0'])
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->get('/l/queued-slug')
        ->assertRedirect('https://example.com/queued');

    Queue::assertPushedOn('analytics', ProcessLinkClickJob::class, function (ProcessLinkClickJob $job): bool {
        $expectedHash = hash_hmac('sha256', '203.0.113.5', config('app.key').'-2026-12');

        return $job->connection === 'sync'
            && $job->payload['slug'] === 'queued-slug'
            && $job->payload['user_agent'] === 'TestAgent/1.0'
            && $job->payload['ip_hash'] === $expectedHash
            && $job->payload['ip_address'] === '203.0.113.5'
            && $job->payload['is_qr_scan'] === false
            && is_array($job->payload['headers']);
    });

    Config::set('laravel-links.queue.connection', '');
    Config::set('laravel-links.queue.name', '');
    Config::set('app.key', '');

    $this->withoutMiddleware()
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->get('/l/queued-slug')
        ->assertRedirect('https://example.com/queued');

    Queue::assertPushed(ProcessLinkClickJob::class, function (ProcessLinkClickJob $job): bool {
        $expectedHash = hash_hmac('sha256', '127.0.0.1', 'laravel-links-default-salt-2026-12');

        return $job->connection === null
            && $job->queue === null
            && $job->payload['ip_hash'] === $expectedHash;
    });

    Carbon::setTestNow();
});

test('pixel bridge renders active retargeting scripts with meta refresh and delay clamping', function (): void {
    Config::set('laravel-links.pixels', ['allow_custom_scripts' => false]);

    $link = Link::factory()->create([
        'slug' => 'pixel-bridge',
        'destination_url' => 'https://shop.example.com/product?id=99&tag=<xss>',
        'utm_params' => ['utm_source' => 'meta'],
    ]);

    $meta = LinkPixel::factory()->create(['provider' => PixelProvider::Meta, 'pixel_id' => '987654321']);
    $tiktok = LinkPixel::factory()->tiktok('TT-999')->create();
    $ga4 = LinkPixel::factory()->ga4('G-999')->create();
    $snap = LinkPixel::factory()->snapchat('SNAP-999')->create();
    $custom = LinkPixel::factory()->custom('<script>window.__blocked=1;</script>')->create();

    $link->pixels()->attach([$meta->id, $tiktok->id, $ga4->id, $snap->id, $custom->id]);

    $defaultResponse = $this->get('/l/pixel-bridge');
    $defaultResponse->assertOk()
        ->assertViewHas('delayMs', fn (mixed $v): bool => $v === 250)
        ->assertViewHas('refreshSeconds', fn (mixed $v): bool => $v === 1)
        ->assertSee('fbq(\'init\', "987654321")', false)
        ->assertSee('ttq.load("TT-999")', false)
        ->assertSee('gtag(\'config\', "G-999")', false)
        ->assertSee('snaptr(\'init\', "SNAP-999")', false)
        ->assertDontSee('window.__blocked=1', false)
        ->assertSee('<meta http-equiv="refresh" content="1;url=', false);

    Config::set('laravel-links.pixels.delay_ms', -100);
    $this->get('/l/pixel-bridge')
        ->assertOk()
        ->assertViewHas('delayMs', fn (mixed $v): bool => $v === 0)
        ->assertViewHas('refreshSeconds', fn (mixed $v): bool => $v === 1);

    Config::set('laravel-links.pixels.delay_ms', 1000);
    $this->get('/l/pixel-bridge')
        ->assertOk()
        ->assertViewHas('delayMs', fn (mixed $v): bool => $v === 1000)
        ->assertViewHas('refreshSeconds', fn (mixed $v): bool => $v === 1);

    Config::set('laravel-links.pixels.delay_ms', 1001);
    $this->get('/l/pixel-bridge')
        ->assertOk()
        ->assertViewHas('delayMs', fn (mixed $v): bool => $v === 1001)
        ->assertViewHas('refreshSeconds', fn (mixed $v): bool => $v === 2)
        ->assertSee('<meta http-equiv="refresh" content="2;url=', false);
});

test('link with only blocked custom pixel bypasses pixel bridge and redirects directly', function (): void {
    Config::set('laravel-links.pixels.allow_custom_scripts', false);

    $link = Link::factory()->create([
        'slug' => 'blocked-custom-only',
        'destination_url' => 'https://example.com/direct',
    ]);
    $custom = LinkPixel::factory()->custom()->create();
    $link->pixels()->attach($custom);

    $this->get('/l/blocked-custom-only')->assertRedirect('https://example.com/direct');
});

test('password protected link challenges visitors and unlocks on valid password', function (): void {
    Link::factory()->withPassword('open-sesame')->create([
        'slug' => 'secret-link',
        'destination_url' => 'https://example.com/vault',
    ]);

    Link::factory()->expired()->withPassword('open-sesame')->create([
        'slug' => 'expired-secret',
    ]);

    Link::factory()->limitReached(1)->withPassword('open-sesame')->create([
        'slug' => 'limited-secret',
    ]);

    $this->post('/l/missing-secret/verify', ['password' => 'open-sesame'])->assertNotFound();
    $this->post('/l/expired-secret/verify', ['password' => 'open-sesame'])->assertStatus(410);
    $this->post('/l/limited-secret/verify', ['password' => 'open-sesame'])->assertStatus(410);

    $this->get('/l/secret-link')
        ->assertStatus(403)
        ->assertSee('Password Required');

    $this->post('/l/secret-link/verify', [])
        ->assertStatus(403)
        ->assertSee('Invalid password.');

    $this->post('/l/secret-link/verify', ['password' => 'wrong'])
        ->assertStatus(403)
        ->assertSee('Invalid password.');

    $this->post('/l/secret-link/verify', ['password' => 'open-sesame'])
        ->assertRedirect('/l/secret-link');

    $this->get('/l/secret-link')
        ->assertRedirect('https://example.com/vault');
});

test('migration down drops all five package tables cleanly', function (): void {
    $migration = require __DIR__.'/../../database/migrations/create_laravel_links_tables.php.stub';
    $migration->down();

    expect(Schema::hasTable('link_clicks'))->toBeFalse()
        ->and(Schema::hasTable('link_pixel'))->toBeFalse()
        ->and(Schema::hasTable('link_pixels'))->toBeFalse()
        ->and(Schema::hasTable('links'))->toBeFalse()
        ->and(Schema::hasTable('link_campaigns'))->toBeFalse();
});
