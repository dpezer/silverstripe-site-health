<?php

namespace Dpws\SiteHealth\Check;

use DateTimeImmutable;
use Dpws\SiteHealth\Version\ReleaseData;
use Dpws\SiteHealth\Version\Versions;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DB;
use Throwable;

/**
 * Checks the database server version against the Silverstripe requirement (MySQL 8.0 or newer) and against
 * the vendor's end of life dates.
 *
 * The version comes from the connection that is already open (DB::get_conn()->getVersion(), which reads the
 * server version the connection reported when it was opened). This check runs no SQL.
 */
class DatabaseVersionCheck implements HealthCheck
{
    use Configurable;

    /**
     * Minimum server version per product, from the Silverstripe 6 server requirements. The documentation names
     * no minimum for MariaDB, PostgreSQL or the other community supported databases.
     *
     * @config
     * @var array<string, string>
     */
    private static array $minimum_versions = [
        'mysql' => '8.0.0',
    ];

    /**
     * Products whose end of life dates are looked up on endoflife.date, by product as detected here.
     *
     * @config
     * @var array<string, string>
     */
    private static array $eol_products = [
        'mysql' => 'mysql',
        'mariadb' => 'mariadb',
        'postgresql' => 'postgresql',
    ];

    /**
     * Recommend an upgrade when the server's release line reaches end of life within this many days.
     *
     * @config
     */
    private static int $eol_warning_days = 180;

    public function __construct(private readonly ?ReleaseData $releaseData = null)
    {
    }

    public function getID(): string
    {
        return 'database_version';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::DATABASE;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $server = $this->getServerInfo();
        $parsed = $server !== null ? self::parseServer($server['server'], $server['version']) : null;
        if ($parsed === null || $parsed['version'] === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN'),
                description: $description,
                badge: $badge,
            );
        }

        $product = $parsed['product'];
        $version = $parsed['version'];
        $name = self::displayName($product);
        $params = ['product' => $name, 'version' => $version];
        $details = [_t(self::class . '.DETAIL_INSTALLED', self::class . '.DETAIL_INSTALLED', $params)];

        $minimum = (array) static::config()->get('minimum_versions');
        $required = isset($minimum[$product]) ? Versions::normalize((string) $minimum[$product]) : null;
        if ($required !== null) {
            $details[] = _t(self::class . '.DETAIL_REQUIREMENT', self::class . '.DETAIL_REQUIREMENT', [
                'product' => $name,
                'minimum' => $required,
            ]);

            if (version_compare($version, $required, '<')) {
                return new CheckResult(
                    check: $this->getID(),
                    status: Status::Critical,
                    label: _t(
                        self::class . '.LABEL_BELOW_MINIMUM',
                        self::class . '.LABEL_BELOW_MINIMUM',
                        $params + ['minimum' => $required]
                    ),
                    description: $description,
                    badge: $badge,
                    details: $details,
                );
            }
        }

        $status = Status::Good;
        $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD', $params);

        $slug = ((array) static::config()->get('eol_products'))[$product] ?? null;
        if ($slug !== null) {
            $cycles = $this->getReleaseData()->getCycles((string) $slug);
            if ($cycles === null) {
                $details[] = _t(self::class . '.DETAIL_SUPPORT_UNKNOWN', self::class . '.DETAIL_SUPPORT_UNKNOWN');
            } else {
                [$cycle, $eol] = $this->findCycle($cycles, $version);
                if (is_string($eol)) {
                    $cycleParams = ['product' => $name, 'cycle' => $cycle, 'date' => $eol];
                    $details[] = _t(self::class . '.DETAIL_EOL', self::class . '.DETAIL_EOL', $cycleParams);

                    $daysLeft = $this->daysUntil($eol);
                    if ($daysLeft < 0) {
                        // Recommended rather than critical: an upgrade of the database server needs planning
                        $status = Status::Recommended;
                        $label = _t(self::class . '.LABEL_EOL', self::class . '.LABEL_EOL', $cycleParams);
                    } elseif ($daysLeft <= (int) static::config()->get('eol_warning_days')) {
                        $status = Status::Recommended;
                        $label = _t(self::class . '.LABEL_EOL_SOON', self::class . '.LABEL_EOL_SOON', $cycleParams);
                    }
                }
            }
        }

        return new CheckResult(
            check: $this->getID(),
            status: $status,
            label: $label,
            description: $description,
            badge: $badge,
            details: $details,
        );
    }

    /**
     * Works out which database product and version a connection reports.
     *
     * @param string $server What DB::get_conn()->getDatabaseServer() returns, e.g. "mysql" or "postgresql"
     * @param string $reported What DB::get_conn()->getVersion() returns, e.g. "8.0.36-0ubuntu0.22.04.1",
     *        "5.5.5-10.11.6-MariaDB-log" (mysqli prefixes MariaDB with a replication compatibility "5.5.5-")
     * @return array{product: string, version: string|null} Version is null when none can be read from the string
     */
    public static function parseServer(string $server, string $reported): array
    {
        $reported = trim($reported);
        $product = strtolower(trim($server));

        if (stripos($reported, 'mariadb') !== false) {
            $product = 'mariadb';
            $reported = (string) preg_replace('/^5\.5\.5-/', '', $reported);
        }

        $version = preg_match('/\d+(?:\.\d+){1,3}/', $reported, $matches) ? Versions::normalize($matches[0]) : null;

        return ['product' => $product, 'version' => $version];
    }

    public static function displayName(string $product): string
    {
        return match ($product) {
            'mysql' => 'MySQL',
            'mariadb' => 'MariaDB',
            'postgresql' => 'PostgreSQL',
            'sqlite', 'sqlite3' => 'SQLite',
            'mssql' => 'SQL Server',
            default => ucfirst($product),
        };
    }

    /**
     * The release line the version belongs to: "8.0" for MySQL 8.0.36, "16" for PostgreSQL 16.2. The longest
     * matching cycle wins.
     *
     * @param array<int, array{cycle: string, eol: string|false}> $cycles
     * @return array{0: string, 1: string|false|null} Cycle name and its end of life date
     */
    private function findCycle(array $cycles, string $version): array
    {
        $best = [null, null];
        foreach ($cycles as $cycle) {
            $name = $cycle['cycle'];
            $matches = $version === $name || str_starts_with($version, $name . '.');
            if ($matches && ($best[0] === null || strlen($name) > strlen($best[0]))) {
                $best = [$name, $cycle['eol']];
            }
        }

        return $best;
    }

    private function daysUntil(string $date): int
    {
        $target = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($target === false) {
            return PHP_INT_MAX;
        }

        return (int) $this->today()->diff($target)->format('%r%a');
    }

    /**
     * @return array{server: string, version: string}|null Null when there is no database connection
     */
    protected function getServerInfo(): ?array
    {
        try {
            $connection = DB::get_conn();

            return [
                'server' => (string) $connection->getDatabaseServer(),
                'version' => (string) $connection->getVersion(),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    protected function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today');
    }

    protected function getReleaseData(): ReleaseData
    {
        return $this->releaseData ?? Injector::inst()->get(ReleaseData::class);
    }
}
