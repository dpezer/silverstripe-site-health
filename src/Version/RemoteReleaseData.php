<?php

namespace Dpws\SiteHealth\Version;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Release information from Packagist (the same metadata Composer uses) and endoflife.date.
 *
 * Only package names are sent. Nothing about this site, its URL or its users leaves the server. Results are
 * cached, and failures are cached briefly too so an offline server does not retry on every page load.
 */
class RemoteReleaseData implements ReleaseData, ReportsDataAge
{
    use Configurable;

    /**
     * Only what a Composer package name can look like may end up in a URL.
     */
    private const PACKAGE_NAME = '#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9]([_.-]?[a-z0-9]+)*$#';

    /**
     * @config
     */
    private static string $packagist_url = 'https://repo.packagist.org/p2/%s.json';

    /**
     * @config
     */
    private static string $cycles_url = 'https://endoflife.date/api/%s.json';

    /**
     * @config
     */
    private static string $advisories_url = 'https://packagist.org/api/security-advisories/';

    /**
     * Packages per advisories request.
     *
     * @config
     */
    private static int $advisories_chunk_size = 40;

    /**
     * Seconds a successful response is reused.
     *
     * @config
     */
    private static int $cache_lifetime = 43200;

    /**
     * Seconds to wait before asking again after a failed request.
     *
     * @config
     */
    private static int $failure_lifetime = 300;

    /**
     * Seconds before a request is given up on, so a slow network cannot stall the CMS.
     *
     * @config
     */
    private static int $timeout = 5;

    /**
     * Requests in flight at the same time when many packages are looked up.
     *
     * @config
     */
    private static int $concurrency = 10;

    private ?ClientInterface $client;

    private ?CacheInterface $cache;

    /**
     * When the oldest information used in this request was fetched, and whether any of it has no known time (cached
     * before the time was recorded).
     */
    private ?int $oldest = null;

    private bool $unknownAge = false;

    private ?LoggerInterface $logger;

    public function __construct(
        ?ClientInterface $client = null,
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null
    ) {
        $this->client = $client;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    public function getStableVersions(string $package): ?array
    {
        return $this->getStableVersionsFor([$package])[$package];
    }

    public function getStableVersionsFor(array $packages): array
    {
        $cache = $this->getCache();
        $result = [];
        $urls = [];

        foreach (array_unique($packages) as $package) {
            $result[$package] = null;
            if (!preg_match(self::PACKAGE_NAME, $package)) {
                continue;
            }

            $cached = $cache->get($this->packagistCacheKey($package));
            if (is_array($cached)) {
                $this->seen($cached);
                $result[$package] = $cached['data'];
            } else {
                $urls[$package] = sprintf((string) static::config()->get('packagist_url'), $package);
            }
        }

        foreach ($this->fetchAll($urls) as $package => $json) {
            $entries = $json['packages'][$package] ?? null;
            $result[$package] = is_array($entries) ? Versions::stable(array_column($entries, 'version')) : null;
            $this->store($this->packagistCacheKey($package), $result[$package]);
        }

        return $result;
    }

    public function getSecurityAdvisories(array $packages): array
    {
        $cache = $this->getCache();
        $result = [];
        $uncached = [];

        foreach (array_unique($packages) as $package) {
            $result[$package] = null;
            if (!preg_match(self::PACKAGE_NAME, $package)) {
                continue;
            }

            $cached = $cache->get($this->advisoryCacheKey($package));
            if (is_array($cached)) {
                $this->seen($cached);
                $result[$package] = $cached['data'];
            } else {
                $uncached[] = $package;
            }
        }

        // The API takes many packages per request, but the URL has to stay short enough for every server
        $chunks = array_chunk($uncached, max(1, (int) static::config()->get('advisories_chunk_size')));
        $urls = [];
        foreach ($chunks as $index => $chunk) {
            $urls['advisories-' . $index] = (string) static::config()->get('advisories_url')
                . '?' . http_build_query(['packages' => $chunk]);
        }

        foreach ($this->fetchAll($urls) as $key => $json) {
            $chunk = $chunks[(int) substr((string) $key, strlen('advisories-'))];
            $advisories = is_array($json) && isset($json['advisories']) && is_array($json['advisories'])
                ? $json['advisories']
                : null;

            foreach ($chunk as $package) {
                // The API only lists packages that have advisories, so a missing one is a clean one
                $result[$package] = $advisories === null ? null : $this->reduceAdvisories($advisories[$package] ?? []);
                $this->store($this->advisoryCacheKey($package), $result[$package]);
            }
        }

        return $result;
    }

    /**
     * Keeps only what is needed to match and show an advisory, so cached entries stay small.
     *
     * @return array<int, array<string, string|null>> Keys: advisoryId, title, link, cve, affectedVersions, severity
     */
    private function reduceAdvisories(mixed $advisories): array
    {
        $reduced = [];
        foreach (is_array($advisories) ? $advisories : [] as $advisory) {
            if (!is_array($advisory) || !isset($advisory['advisoryId'], $advisory['affectedVersions'])) {
                continue;
            }

            $reduced[] = [
                'advisoryId' => (string) $advisory['advisoryId'],
                'title' => (string) ($advisory['title'] ?? $advisory['advisoryId']),
                'link' => isset($advisory['link']) && is_string($advisory['link']) ? $advisory['link'] : null,
                'cve' => isset($advisory['cve']) && is_string($advisory['cve']) ? $advisory['cve'] : null,
                'affectedVersions' => (string) $advisory['affectedVersions'],
                'severity' => isset($advisory['severity']) && is_string($advisory['severity'])
                    ? $advisory['severity']
                    : null,
            ];
        }

        return $reduced;
    }

    public function getCycles(string $product): ?array
    {
        // The product ends up in a URL
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $product)) {
            return null;
        }

        $cache = $this->getCache();
        $key = 'cycles_' . $product;
        $cached = $cache->get($key);
        if (is_array($cached)) {
            $this->seen($cached);

            return $cached['data'];
        }

        $json = $this->fetchAll([$product => sprintf(
            (string) static::config()->get('cycles_url'),
            $product
        )])[$product];
        $cycles = [];
        foreach ($json ?? [] as $row) {
            if (is_array($row) && isset($row['cycle'])) {
                $cycles[] = [
                    'cycle' => (string) $row['cycle'],
                    'eol' => $this->asDate($row['eol'] ?? false),
                    'support' => $this->asDate($row['support'] ?? false),
                ];
            }
        }

        $data = $cycles ?: null;
        $this->store($key, $data);

        return $data;
    }

    /**
     * Requests all URLs concurrently. Anything that fails (offline, 404, rate limited, malformed JSON ...) is
     * simply "unknown".
     *
     * @param array<string, string> $urls
     * @return array<string, array|null> Decoded JSON per key, null where the request failed
     */
    private function fetchAll(array $urls): array
    {
        $results = array_fill_keys(array_keys($urls), null);
        if (!$urls) {
            return $results;
        }

        $timeout = (int) static::config()->get('timeout');
        $requests = static function () use ($urls) {
            foreach ($urls as $key => $url) {
                yield $key => new Request(
                    'GET',
                    $url,
                    ['Accept' => 'application/json', 'User-Agent' => 'silverstripe-site-health']
                );
            }
        };

        $failures = [];
        $pool = new Pool($this->getClient(), $requests(), [
            'concurrency' => max(1, (int) static::config()->get('concurrency')),
            'options' => ['timeout' => $timeout, 'connect_timeout' => $timeout],
            'fulfilled' => static function (
                ResponseInterface $response,
                string|int $key
            ) use (
                &$results,
                &$failures
): void {
                try {
                    $json = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
                    $results[$key] = is_array($json) ? $json : null;
                } catch (JsonException $e) {
                    $failures[$key] = $e->getMessage();
                }
            },
            'rejected' => static function (mixed $reason, string|int $key) use (&$failures): void {
                $failures[$key] = $reason instanceof Throwable ? $reason->getMessage() : (string) $reason;
            },
        ]);

        try {
            $pool->promise()->wait();
        } catch (Throwable $e) {
            // Whatever was not fetched stays null
            $failures['pool'] = $e->getMessage();
        }

        if ($failures) {
            $this->logFailures($failures);
        }

        return $results;
    }

    /**
     * One log line per batch, so an offline server does not flood the log. The messages hold the URL and the
     * client's error, never anything from this site.
     *
     * @param array<string|int, string> $failures
     */
    private function logFailures(array $failures): void
    {
        $lines = [];
        foreach ($failures as $key => $message) {
            $lines[] = sprintf('%s: %s', $key, mb_substr($message, 0, 300));
        }

        try {
            $this->getLogger()->warning(sprintf(
                'Site health could not retrieve release data (%d): %s',
                count($failures),
                implode(' | ', $lines)
            ));
        } catch (Throwable) {
            // Logging must never break the screen
        }
    }

    private function store(string $key, ?array $data): void
    {
        $entry = ['data' => $data, 'at' => time()];
        $this->getCache()->set(
            $key,
            $entry,
            (int) static::config()->get($data === null ? 'failure_lifetime' : 'cache_lifetime')
        );
        $this->seen($entry);
    }

    public function getOldestDataTimestamp(): ?int
    {
        return $this->unknownAge ? null : $this->oldest;
    }

    /**
     * Notes how old an entry is. A failure that was remembered is not information, so it does not count.
     *
     * @param array{data: mixed, at?: int} $entry
     */
    private function seen(array $entry): void
    {
        if (($entry['data'] ?? null) === null) {
            return;
        }

        $at = $entry['at'] ?? null;
        if (!is_int($at)) {
            $this->unknownAge = true;

            return;
        }

        $this->oldest = $this->oldest === null ? $at : min($this->oldest, $at);
    }

    private function packagistCacheKey(string $package): string
    {
        return 'packagist_' . sha1($package);
    }

    private function advisoryCacheKey(string $package): string
    {
        return 'advisories_' . sha1($package);
    }

    private function asDate(mixed $value): string|false
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : false;
    }

    private function getClient(): ClientInterface
    {
        return $this->client ??= new Client();
    }

    private function getLogger(): LoggerInterface
    {
        return $this->logger ??= Injector::inst()->get(LoggerInterface::class);
    }

    private function getCache(): CacheInterface
    {
        return $this->cache ??= Injector::inst()->get(CacheInterface::class . '.sitehealth');
    }
}
