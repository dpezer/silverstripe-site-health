<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Version\DataRefresher;
use Psr\SimpleCache\CacheInterface;
use SilverStripe\Core\Config\Config;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

class DataRefresherTest extends HealthTestCase
{
    private function createRefresher(CacheInterface $cache, int &$now): DataRefresher
    {
        return new class ($cache, $now) extends DataRefresher {
            public function __construct(CacheInterface $cache, private int &$now)
            {
                parent::__construct($cache);
            }

            protected function now(): int
            {
                return $this->now;
            }
        };
    }

    private function createCache(): CacheInterface
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('packagist_abc', ['data' => ['1.0.0'], 'at' => 1], 3600);
        $cache->set('cycles_php', ['data' => [], 'at' => 1], 3600);

        return $cache;
    }

    public function testItClearsWhatWasCached(): void
    {
        $cache = $this->createCache();
        $now = 1000;

        $this->assertSame(0, $this->createRefresher($cache, $now)->refresh());

        $this->assertFalse($cache->has('packagist_abc'));
        $this->assertFalse($cache->has('cycles_php'));
    }

    public function testASecondRefreshInTheCooldownIsRefusedAndKeepsWhatWasFetchedSince(): void
    {
        Config::modify()->set(DataRefresher::class, 'cooldown', 60);
        $cache = $this->createCache();
        $now = 1000;
        $refresher = $this->createRefresher($cache, $now);
        $refresher->refresh();
        $cache->set('packagist_new', ['data' => ['2.0.0'], 'at' => 1010], 3600);

        $now = 1020;
        $wait = $refresher->refresh();

        $this->assertSame(40, $wait, 'seconds left of the cooldown');
        $this->assertTrue($cache->has('packagist_new'), 'a refused refresh clears nothing');
    }

    public function testItWorksAgainOnceTheCooldownHasPassed(): void
    {
        Config::modify()->set(DataRefresher::class, 'cooldown', 60);
        $cache = $this->createCache();
        $now = 1000;
        $refresher = $this->createRefresher($cache, $now);
        $refresher->refresh();
        $cache->set('packagist_new', ['data' => ['2.0.0'], 'at' => 1010], 3600);

        $now = 1061;

        $this->assertSame(0, $refresher->refresh());
        $this->assertFalse($cache->has('packagist_new'));
    }

    public function testACooldownOfZeroAllowsEveryRefresh(): void
    {
        Config::modify()->set(DataRefresher::class, 'cooldown', 0);
        $cache = $this->createCache();
        $now = 1000;
        $refresher = $this->createRefresher($cache, $now);

        $this->assertSame(0, $refresher->refresh());
        $this->assertSame(0, $refresher->refresh());
    }

    public function testTheMarkerIsNotLeftBehindWithoutACooldown(): void
    {
        Config::modify()->set(DataRefresher::class, 'cooldown', 0);
        $cache = $this->createCache();
        $now = 1000;

        $this->createRefresher($cache, $now)->refresh();

        $this->assertFalse($cache->has('refreshed_at'));
    }
}
