<?php

namespace Apie\Tests\LaravelApie\Wrappers\Cache;

use Apie\LaravelApie\Wrappers\Cache\LaravelCacheItem;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class LaravelCacheItemTest extends TestCase
{
    public function test_it_exposes_the_key_and_behaves_as_an_unset_item(): void
    {
        $item = new LaravelCacheItem('cache-key');

        $this->assertSame('cache-key', $item->getKey());
        $this->assertNull($item->get());
        $this->assertFalse($item->isHit());
        $this->assertSame($item, $item->set('value'));
        $this->assertNull($item->get());
    }

    public function test_it_stores_absolute_and_relative_expiration_metadata(): void
    {
        $item = new LaravelCacheItem('cache-key');
        $expiration = new DateTimeImmutable('2030-01-02T03:04:05+00:00');

        $this->assertSame($item, $item->expiresAt($expiration));
        $this->assertSame($expiration->getTimestamp(), $item->getMetadata()['expiration']);

        $this->assertSame($item, $item->expiresAt(null));
        $this->assertNull($item->getMetadata()['expiration']);

        $before = time();
        $this->assertSame($item, $item->expiresAfter(60));
        $this->assertGreaterThanOrEqual($before + 60, $item->getMetadata()['expiration']);
        $this->assertLessThanOrEqual(time() + 60, $item->getMetadata()['expiration']);

        $item->expiresAfter(new DateInterval('P1D'));
        $this->assertGreaterThanOrEqual($before + 86400, $item->getMetadata()['expiration']);
        $this->assertLessThanOrEqual(time() + 86400, $item->getMetadata()['expiration']);

        $this->assertSame($item, $item->expiresAfter(null));
        $this->assertNull($item->getMetadata()['expiration']);
    }

    public function test_it_stores_tags_in_metadata(): void
    {
        $item = new LaravelCacheItem('cache-key');

        $this->assertSame($item, $item->tag('single'));
        $this->assertSame(['single'], $item->getMetadata()['tags']);

        $item->tag(['first', 'second']);
        $this->assertSame(['first', 'second'], $item->getMetadata()['tags']);
        $this->assertArrayHasKey('expiration', $item->getMetadata());
    }
}
