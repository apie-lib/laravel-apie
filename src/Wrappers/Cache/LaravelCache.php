<?php

namespace Apie\LaravelApie\Wrappers\Cache;

use Illuminate\Contracts\Cache\Repository as Cache;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class LaravelCache implements CacheInterface
{
    public function __construct(
        private readonly Cache $cache,
    ) {
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    public function get(
        string $key,
        callable $callback,
        ?float $beta = null,
        ?array &$metadata = null,
    ): mixed {
        if ($beta === INF) {
            $this->cache->forget($key);
        }
        // Laravel's cache can restrict unserialize() to allowed classes (cache.serializable_classes),
        // which turns objects like Symfony\UX\Icons\Icon into __PHP_Incomplete_Class. Store a string instead.
        $generate = fn () => serialize($callback($this->createItem($key), true));
        /** @var mixed $serialized */
        $serialized = $this->cache->remember($key, now()->addMinutes(60), $generate);
        if (!is_string($serialized)) {
            // entry written by an older version of this class
            $this->cache->forget($key);
            $serialized = $this->cache->remember($key, now()->addMinutes(60), $generate);
        }

        return unserialize($serialized);
    }

    public function delete(string $key): bool
    {
        return $this->cache->forget($key);
    }

    private function createItem(string $key): ItemInterface
    {
        return new LaravelCacheItem($key);
    }
}
