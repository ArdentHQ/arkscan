<?php

declare(strict_types=1);

use App\Services\Cache\RequestScopedCache;

it('should only run the callback once', function () {
    $calls = 0;

    $callback = function () use (&$calls) {
        $calls++;

        return 'value';
    };

    expect(RequestScopedCache::remember('key', $callback))->toBe('value');
    expect(RequestScopedCache::remember('key', $callback))->toBe('value');
    expect($calls)->toBe(1);
});

it('should keep null values', function () {
    $calls = 0;

    $callback = function () use (&$calls) {
        $calls++;

        return null;
    };

    expect(RequestScopedCache::remember('key', $callback))->toBeNull();
    expect(RequestScopedCache::remember('key', $callback))->toBeNull();
    expect($calls)->toBe(1);
});

it('should forget a value', function () {
    RequestScopedCache::remember('key', fn () => 'old');
    RequestScopedCache::remember('other', fn () => 'other');

    RequestScopedCache::forget('key');

    expect(RequestScopedCache::remember('key', fn () => 'new'))->toBe('new');
    expect(RequestScopedCache::remember('other', fn () => 'changed'))->toBe('other');
});

it('should flush all values', function () {
    RequestScopedCache::remember('key', fn () => 'old');
    RequestScopedCache::remember('other', fn () => 'other');

    RequestScopedCache::flush();

    expect(RequestScopedCache::remember('key', fn () => 'new'))->toBe('new');
    expect(RequestScopedCache::remember('other', fn () => 'changed'))->toBe('changed');
});

it('should drop the values between queued jobs', function () {
    RequestScopedCache::remember('key', fn () => 'old');

    // What the queue worker does before every job
    app()->forgetScopedInstances();

    expect(RequestScopedCache::remember('key', fn () => 'new'))->toBe('new');
});
