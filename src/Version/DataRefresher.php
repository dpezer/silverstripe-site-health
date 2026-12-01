<?php

namespace Dpws\SiteHealth\Version;

use Psr\SimpleCache\CacheInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;

/**
 * Throws away what was cached from Packagist, endoflife.date and the SMTP test, so the next view asks again.
 *
 * One refresh asks Packagist about every installed package, so a refresh is refused for a short while after the
 * previous one.
 */
class DataRefresher
{
    use Configurable;

    /**
     * Seconds that have to pass between two refreshes.
     */
    private static int $cooldown = 60;

    private const MARKER = 'refreshed_at';

    public function __construct(private readonly ?CacheInterface $cache = null)
    {
    }

    /**
     * @return int 0 when the cached data was cleared, otherwise the seconds to wait before it can be cleared again
     */
    public function refresh(): int
    {
        $cache = $this->getCache();
        $cooldown = max(0, (int) static::config()->get('cooldown'));

        $last = $cache->get(self::MARKER);
        if (is_int($last)) {
            $wait = $last + $cooldown - $this->now();
            if ($wait > 0) {
                return $wait;
            }
        }

        // Clearing removes the marker as well, so it is written afterwards
        $cache->clear();
        if ($cooldown > 0) {
            $cache->set(self::MARKER, $this->now(), $cooldown);
        }

        return 0;
    }

    protected function now(): int
    {
        return time();
    }

    private function getCache(): CacheInterface
    {
        return $this->cache ?? Injector::inst()->get(CacheInterface::class . '.sitehealth');
    }
}
