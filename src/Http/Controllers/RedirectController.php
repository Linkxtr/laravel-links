<?php

declare(strict_types=1);

namespace Linkxtr\Links\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\Exceptions\LinkExpiredException;
use Linkxtr\Links\Exceptions\LinkLimitReachedException;
use Linkxtr\Links\Exceptions\LinkNotFoundException;
use Linkxtr\Links\Exceptions\LinkPasswordRequiredException;
use Linkxtr\Links\Jobs\ProcessLinkClickJob;
use Linkxtr\Links\Services\LinkRedirectionEngine;
use Linkxtr\Links\Services\PixelScriptRenderer;

final class RedirectController extends Controller
{
    public function __construct(
        private readonly LinkRedirectionEngine $engine,
        private readonly PixelScriptRenderer $pixelRenderer,
    ) {}

    public function redirect(string $slug, Request $request): RedirectResponse|Response
    {
        try {
            $cachedLink = $this->engine->resolveBySlug($slug);
            $destinationUrl = $this->engine->resolveDestinationUrl($cachedLink, $request);
        } catch (LinkNotFoundException $exception) {
            abort(404, $exception->getMessage());
        } catch (LinkExpiredException|LinkLimitReachedException $exception) {
            abort(410, $exception->getMessage());
        } catch (LinkPasswordRequiredException) {
            return $this->passwordChallengeResponse($slug, null);
        }

        $this->dispatchClickLoggingJob($cachedLink, $request);

        if ($cachedLink->hasPixels()) {
            $pixelsHtml = $this->pixelRenderer->renderAll($cachedLink->pixels);

            if ($pixelsHtml !== '') {
                /** @var int $configuredDelay */
                $configuredDelay = config('laravel-links.pixels.delay_ms', 250);
                $delayMs = max(0, $configuredDelay);
                $refreshSeconds = max(1, (int) ceil($delayMs / 1000));

                return response()->view('laravel-links::pixel-bridge', [
                    'destinationUrl' => $destinationUrl,
                    'pixelsHtml' => $pixelsHtml,
                    'delayMs' => $delayMs,
                    'refreshSeconds' => $refreshSeconds,
                ], 200);
            }
        }

        return redirect()->away($destinationUrl, $cachedLink->redirectType);
    }

    public function verifyPassword(string $slug, Request $request): RedirectResponse|Response
    {
        try {
            $cachedLink = $this->engine->resolveBySlug($slug);
        } catch (LinkNotFoundException $linkNotFoundException) {
            abort(404, $linkNotFoundException->getMessage());
        }

        if (! $cachedLink->isActive() || $cachedLink->isExpired()) {
            abort(410, 'This short link has expired or is inactive.');
        }

        if ($cachedLink->isLimitReached()) {
            abort(410, 'This short link has reached its maximum click limit.');
        }

        $password = $request->input('password');
        if (! is_string($password) || ! $this->engine->verifyPassword($cachedLink, $password)) {
            return $this->passwordChallengeResponse($slug, 'Invalid password.');
        }

        $request->session()->put($this->engine->passwordSessionKey($cachedLink->uuid), true);

        return redirect()->route('laravel-links.redirect', ['slug' => $slug]);
    }

    private function passwordChallengeResponse(string $slug, ?string $error): Response
    {
        return response()->view('laravel-links::password-challenge', [
            'slug' => $slug,
            'actionUrl' => route('laravel-links.password.verify', ['slug' => $slug]),
            'error' => $error,
        ], 403);
    }

    private function dispatchClickLoggingJob(CachedLink $cachedLink, Request $request): void
    {
        /** @var array<string, mixed> $headers */
        $headers = $request->headers->all();

        $referrer = $request->header('referer');
        $referrerUrl = is_string($referrer) ? $referrer : null;

        $job = new ProcessLinkClickJob([
            'link_id' => $cachedLink->id,
            'slug' => $cachedLink->slug,
            'campaign_id' => $cachedLink->campaignId,
            'tenant_id' => $cachedLink->tenantId,
            'max_clicks' => $cachedLink->maxClicks,
            'ip_hash' => $this->buildIpHash($request),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'headers' => $headers,
            'referrer' => $referrerUrl,
            'is_qr_scan' => $this->engine->isQrScan($request),
            'clicked_at' => now()->toIso8601String(),
        ]);

        $queueConnection = config('laravel-links.queue.connection');
        if (is_string($queueConnection) && $queueConnection !== '') {
            $job->onConnection($queueConnection);
        }

        $queueName = config('laravel-links.queue.name');
        if (is_string($queueName) && $queueName !== '') {
            $job->onQueue($queueName);
        }

        dispatch($job);
    }

    private function buildIpHash(Request $request): string
    {
        $configuredSalt = config('laravel-links.privacy.ip_hash_salt');
        $appKey = config('app.key');

        $baseSalt = is_string($configuredSalt) && $configuredSalt !== ''
            ? $configuredSalt
            : (is_string($appKey) && $appKey !== '' ? $appKey : 'laravel-links-default-salt');

        $monthlySalt = $baseSalt.'-'.Carbon::now()
            ->format('Y-m');
        $clientIp = $request->ip() ?? '127.0.0.1';

        return hash_hmac('sha256', $clientIp, $monthlySalt);
    }
}
