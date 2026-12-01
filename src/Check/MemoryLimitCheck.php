<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Core\Config\Configurable;

/**
 * The Silverstripe 6 server requirements ask for a PHP memory_limit of at least 48M.
 */
class MemoryLimitCheck implements HealthCheck
{
    use Configurable;

    /**
     * @config
     */
    private static string $minimum = '48M';

    public function getID(): string
    {
        return 'memory_limit';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SERVER;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $limit = $this->getMemoryLimit();
        $minimum = (string) static::config()->get('minimum');
        $bytes = self::toBytes($limit);
        $params = ['limit' => $limit, 'minimum' => $minimum];

        if ($bytes === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN', $params),
                description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION', $params),
                badge: $badge,
            );
        }

        // -1 means unlimited, which is always enough
        if ($bytes !== -1 && $bytes < (self::toBytes($minimum) ?? 0)) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_TOO_LOW', self::class . '.LABEL_TOO_LOW', $params),
                description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION', $params),
                badge: $badge,
            );
        }

        return new CheckResult(
            check: $this->getID(),
            status: Status::Good,
            label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD', $params),
            description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION', $params),
            badge: $badge,
        );
    }

    /**
     * Converts php.ini shorthand ("128M", "1G", "512K", "-1") to bytes. -1 stays -1 (unlimited).
     *
     * @return int|null Null when the value cannot be interpreted
     */
    public static function toBytes(string $value): ?int
    {
        if (!preg_match('/^\s*(-?\d+)\s*([kmg]?)\s*$/i', $value, $matches)) {
            return null;
        }

        $number = (int) $matches[1];
        if ($number < 0) {
            return -1;
        }

        return $number * match (strtolower($matches[2])) {
            'k' => 1024,
            'm' => 1024 ** 2,
            'g' => 1024 ** 3,
            default => 1,
        };
    }

    protected function getMemoryLimit(): string
    {
        return (string) ini_get('memory_limit');
    }
}
