<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Services\PixelScriptRenderer;

covers([PixelScriptRenderer::class]);

test('renderer renders all built-in retargeting pixels with XSS-safe JSON hex escaping', function (): void {
    $renderer = new PixelScriptRenderer;
    $maliciousId = '</script><script>alert("xss")</script>&\'';

    $meta = $renderer->render(new PixelPayload(1, 'Meta', PixelProvider::Meta, $maliciousId));
    $tiktok = $renderer->render(new PixelPayload(2, 'TikTok', PixelProvider::TikTok, $maliciousId));
    $ga4 = $renderer->render(new PixelPayload(3, 'GA4', PixelProvider::Ga4, $maliciousId));
    $snap = $renderer->render(new PixelPayload(4, 'Snap', PixelProvider::Snapchat, $maliciousId));

    expect($meta)->toContain('fbq(\'init\', "\u003C\/script\u003E')
        ->and($meta)->not->toContain('alert("xss")</script>')
        ->and($meta)->toContain('https://www.facebook.com/tr?id=')
        ->and($tiktok)->toContain('ttq.load("\u003C\/script\u003E')
        ->and($ga4)->toContain('https://www.googletagmanager.com/gtag/js?id=')
        ->and($ga4)->toContain('gtag(\'config\', "\u003C\/script\u003E')
        ->and($snap)->toContain('snaptr(\'init\', "\u003C\/script\u003E');
});

test('custom pixel script only renders when allow_custom_scripts is enabled', function (): void {
    $renderer = new PixelScriptRenderer;
    $custom = new PixelPayload(5, 'Custom', PixelProvider::Custom, 'c-1', '  <script>console.log(1);</script>  ');
    $emptyCustom = new PixelPayload(6, 'Empty', PixelProvider::Custom, 'c-2');

    Config::set('laravel-links.pixels', []);
    expect($renderer->render($custom))->toBe('')
        ->and($renderer->renderAll([$custom]))->toBe('');

    Config::set('laravel-links.pixels.allow_custom_scripts', 1);
    expect($renderer->render($custom))->toBe('<script>console.log(1);</script>')
        ->and($renderer->renderAll([$custom]))->toBe('<script>console.log(1);</script>')
        ->and($renderer->renderAll([$custom], false))->toBe('')
        ->and($renderer->render($emptyCustom))->toBe('')
        ->and($renderer->render($custom, false))->toBe('');
});

test('renderAll skips empty outputs and joins rendered scripts with newlines', function (): void {
    Config::set('laravel-links.pixels.allow_custom_scripts', false);
    $renderer = new PixelScriptRenderer;

    $output = $renderer->renderAll([
        new PixelPayload(1, 'Custom', PixelProvider::Custom, 'c-1', '<script>x</script>'),
        new PixelPayload(2, 'Meta', PixelProvider::Meta, '111'),
        new PixelPayload(3, 'Snap', PixelProvider::Snapchat, '222'),
    ]);

    expect($output)->not->toContain('<script>x</script>')
        ->and($output)->not->toStartWith("\n")
        ->and($output)->toContain("fbq('init', \"111\")")
        ->and($output)->toContain("snaptr('init', \"222\")")
        ->and($output)->toContain("\n");
});
