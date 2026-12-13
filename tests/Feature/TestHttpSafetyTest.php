<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

test('feature tests block an unexpected HTTP request before transport', function (): void {
    $request = Http::setHandler(static fn (): never => throw new LogicException('HTTP transport was reached.'));

    expect(fn () => $request->get('https://example.invalid/unexpected'))
        ->toThrow(StrayRequestException::class);
});

test('an explicitly faked HTTP endpoint still responds and records requests', function (): void {
    $url = 'https://example.invalid/expected';
    Http::fake([$url => Http::response(['accepted' => true], 202)]);

    $response = Http::post($url);

    expect($response->status())->toBe(202)
        ->and($response->json('accepted'))->toBeTrue();
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === $url);
});
