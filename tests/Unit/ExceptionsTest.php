<?php

declare(strict_types=1);

use Linkxtr\Links\Exceptions\LinkExpiredException;
use Linkxtr\Links\Exceptions\LinkLimitReachedException;
use Linkxtr\Links\Exceptions\LinkNotFoundException;
use Linkxtr\Links\Exceptions\LinkPasswordRequiredException;

covers([
    LinkNotFoundException::class,
    LinkExpiredException::class,
    LinkLimitReachedException::class,
    LinkPasswordRequiredException::class,
]);

test('domain exceptions preserve message and extend RuntimeException', function (): void {
    expect(new LinkNotFoundException('missing'))->toBeInstanceOf(RuntimeException::class)
        ->and((new LinkNotFoundException('missing'))->getMessage())->toBe('missing')
        ->and(new LinkExpiredException('expired'))->toBeInstanceOf(RuntimeException::class)
        ->and((new LinkExpiredException('expired'))->getMessage())->toBe('expired')
        ->and(new LinkLimitReachedException('limit'))->toBeInstanceOf(RuntimeException::class)
        ->and((new LinkLimitReachedException('limit'))->getMessage())->toBe('limit')
        ->and(new LinkPasswordRequiredException('pw'))->toBeInstanceOf(RuntimeException::class)
        ->and((new LinkPasswordRequiredException('pw'))->getMessage())->toBe('pw');
});
