<?php

declare(strict_types=1);

namespace App\Services\Cache;

/**
 * Used to cache values for the duration of a single request or queued job.
 *
 * It is bound as a scoped instance, so the container drops it between requests and
 * between queued jobs, and a long running worker never reuses a stale value.
 */
final class RequestScopedCache
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @param  string           $key
     * @param  \Closure():mixed $callback
     * @return mixed
     */
    public static function remember(string $key, callable $callback): mixed
    {
        $cache = self::instance();

        if (! array_key_exists($key, $cache->values)) {
            $cache->values[$key] = $callback();
        }

        return $cache->values[$key];
    }

    public static function forget(string $key): void
    {
        unset(self::instance()->values[$key]);
    }

    public static function flush(): void
    {
        self::instance()->values = [];
    }

    private static function instance(): self
    {
        return app(self::class);
    }
}
