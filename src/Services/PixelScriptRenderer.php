<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\PixelProvider;

final class PixelScriptRenderer
{
    /**
     * Render XSS-safe HTML script tags for a list of retargeting pixels.
     *
     * @param  list<PixelPayload>  $pixels
     */
    public function renderAll(array $pixels, ?bool $allowCustomScripts = null): string
    {
        $allowCustom = $allowCustomScripts ?? (bool) config('laravel-links.pixels.allow_custom_scripts', false);

        $chunks = [];

        foreach ($pixels as $pixel) {
            $rendered = $this->render($pixel, $allowCustom);
            if ($rendered !== '') {
                $chunks[] = $rendered;
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * Render a single retargeting pixel payload.
     */
    public function render(PixelPayload $pixel, ?bool $allowCustomScripts = null): string
    {
        $allowCustom = $allowCustomScripts ?? (bool) config('laravel-links.pixels.allow_custom_scripts', false);

        return match ($pixel->provider) {
            PixelProvider::Meta => $this->renderMeta($pixel->pixelId),
            PixelProvider::TikTok => $this->renderTikTok($pixel->pixelId),
            PixelProvider::Ga4 => $this->renderGa4($pixel->pixelId),
            PixelProvider::Snapchat => $this->renderSnapchat($pixel->pixelId),
            PixelProvider::Custom => $this->renderCustom($pixel->customScript, $allowCustom),
        };
    }

    private function renderMeta(string $pixelId): string
    {
        $jsId = $this->encodeJs($pixelId);
        $urlId = e(rawurlencode($pixelId));

        return <<<HTML
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init', {$jsId});
fbq('track', 'PageView');
</script>
<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={$urlId}&amp;ev=PageView&amp;noscript=1" alt=""></noscript>
HTML;
    }

    private function renderTikTok(string $pixelId): string
    {
        $jsId = $this->encodeJs($pixelId);

        return <<<HTML
<script>
!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript";o.async=!0;o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};
ttq.load({$jsId});
ttq.page();
}(window,document,'ttq');
</script>
HTML;
    }

    private function renderGa4(string $measurementId): string
    {
        $jsId = $this->encodeJs($measurementId);
        $urlId = e(rawurlencode($measurementId));

        return <<<HTML
<script async src="https://www.googletagmanager.com/gtag/js?id={$urlId}"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', {$jsId});
</script>
HTML;
    }

    private function renderSnapchat(string $pixelId): string
    {
        $jsId = $this->encodeJs($pixelId);

        return <<<HTML
<script>
(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script';var r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,'https://sc-static.net/scevent.min.js');
snaptr('init', {$jsId});
snaptr('track', 'PAGE_VIEW');
</script>
HTML;
    }

    private function renderCustom(?string $customScript, bool $allowCustom): string
    {
        if (! $allowCustom || $customScript === null) {
            return '';
        }

        return trim($customScript);
    }

    private function encodeJs(string $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );
    }
}
