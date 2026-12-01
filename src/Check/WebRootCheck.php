<?php

namespace Dpws\SiteHealth\Check;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Promise\Utils;
use Psr\SimpleCache\CacheInterface;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;

/**
 * The Silverstripe 6 server requirements say the web server's document root has to be the project's public/
 * folder. If it is the project root (or a parent of it), .env, composer.json, vendor/ and the rest of the
 * project can be requested over HTTP.
 *
 * This looks at the document root the web server reports for the current request, so it can only judge web
 * requests, not the command line.
 *
 * A document root that contains the project is critical, unless a request over HTTP shows that the files cannot be
 * downloaded (an .htaccess file in the project folder often forwards everything to public/). Then it is only a
 * recommendation, because the protection depends on rewrite rules that not every web server applies. The request is
 * a HEAD request, so the content of a file such as .env is never transferred. It goes to the address of the site
 * itself and the result is kept for a few minutes.
 */
class WebRootCheck implements HealthCheck
{
    use Configurable;

    /**
     * Switches the request over HTTP off. A document root that contains the project is then always critical.
     *
     * @config
     */
    private static bool $probe = true;

    /**
     * Files that exist in a project and must never be downloadable, relative to the project folder. Only the ones
     * that exist are requested.
     *
     * @config
     */
    private static array $probe_files = [
        '.env',
        'composer.json',
        'composer.lock',
        'vendor/autoload.php',
        '.git/config',
    ];

    /**
     * Seconds to wait for the site to answer.
     *
     * @config
     */
    private static int $probe_timeout = 3;

    /**
     * Seconds a conclusive result is reused ("Check again" clears it sooner).
     *
     * @config
     */
    private static int $probe_lifetime = 600;

    /**
     * Seconds a result is reused when a request did not get a clear answer.
     *
     * @config
     */
    private static int $probe_failure_lifetime = 120;

    public function __construct(
        private readonly ?ClientInterface $client = null,
        private readonly ?CacheInterface $cache = null
    ) {
    }

    public function getID(): string
    {
        return 'web_root';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SECURITY;
    }

    public function run(): CheckResult
    {
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $documentRoot = $this->normalise($this->getDocumentRoot());
        $public = $this->normalise($this->getPublicPath());

        if ($documentRoot === null || $public === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN'),
                description: $description,
            );
        }

        if ($documentRoot === $public) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
                description: $description,
            );
        }

        $details = [
            _t(
                self::class . '.DETAIL_DOCUMENT_ROOT',
                self::class . '.DETAIL_DOCUMENT_ROOT',
                ['path' => $documentRoot]
            ),
            _t(self::class . '.DETAIL_PUBLIC', self::class . '.DETAIL_PUBLIC', ['path' => $public]),
        ];

        // The document root contains public/, so everything next to it (.env, vendor, ...) is inside the web root
        if (!str_starts_with($public, $documentRoot . '/')) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_DIFFERENT', self::class . '.LABEL_DIFFERENT'),
                description: $description,
                details: $details,
            );
        }

        return $this->judgeExposedProject($documentRoot, $description, $details);
    }

    /**
     * The document root contains the project: find out whether its files can really be downloaded.
     *
     * @param string[] $details
     */
    private function judgeExposedProject(string $documentRoot, string $description, array $details): CheckResult
    {
        $exposed = new CheckResult(
            check: $this->getID(),
            status: Status::Critical,
            label: _t(self::class . '.LABEL_EXPOSES_PROJECT', self::class . '.LABEL_EXPOSES_PROJECT'),
            description: $description,
            details: $details,
        );

        $outcome = $this->probe($documentRoot);
        if ($outcome === null) {
            // Not a web request, no file to ask for, or switched off: it is not known, so it stays critical
            return $exposed;
        }

        $line = static fn (string $key, string $path, mixed $status): string => _t(
            self::class . '.' . $key,
            self::class . '.' . $key,
            ['path' => '/' . $path, 'status' => (string) $status]
        );

        $reachable = array_filter($outcome, static fn (array $r) => $r['result'] === 'reachable');
        if ($reachable) {
            foreach ($reachable as $path => $r) {
                $details[] = $line('DETAIL_REACHABLE', $path, $r['status']);
            }

            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_FILES_REACHABLE', self::class . '.LABEL_FILES_REACHABLE'),
                description: $description,
                details: $details,
            );
        }

        if (array_filter($outcome, static fn (array $r) => $r['result'] === 'unknown')) {
            $details[] = _t(self::class . '.DETAIL_NOT_TESTED', self::class . '.DETAIL_NOT_TESTED');

            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_EXPOSES_PROJECT', self::class . '.LABEL_EXPOSES_PROJECT'),
                description: $description,
                details: $details,
            );
        }

        foreach ($outcome as $path => $r) {
            $details[] = $line('DETAIL_BLOCKED', $path, $r['status']);
        }

        return new CheckResult(
            check: $this->getID(),
            status: Status::Recommended,
            label: _t(self::class . '.LABEL_PROTECTED', self::class . '.LABEL_PROTECTED'),
            description: _t(self::class . '.DESCRIPTION_PROTECTED', self::class . '.DESCRIPTION_PROTECTED'),
            details: $details,
        );
    }

    /**
     * Asks the site for the files of the project, or reuses an answer from a few minutes ago.
     *
     * @return array<string, array{result: string, status: int|null}>|null Keyed by the path of the file relative to
     *         the document root. "result" is reachable, blocked or unknown. Null when nothing can be asked.
     */
    private function probe(string $documentRoot): ?array
    {
        $origin = static::config()->get('probe') ? $this->getOrigin() : null;
        $files = $this->getProbeFiles($documentRoot);
        if ($origin === null || !$files) {
            return null;
        }

        $cache = $this->getCache();
        $key = 'web_root_probe_' . sha1($origin . "\n" . implode("\n", array_keys($files)));
        $cached = $cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $outcome = [];
        foreach ($this->request($origin, array_keys($files)) as $path => $response) {
            $outcome[$path] = $this->classify($response, $files[$path]);
        }

        $conclusive = !array_filter($outcome, static fn (array $r) => $r['result'] === 'unknown');
        $cache->set(
            $key,
            $outcome,
            (int) static::config()->get($conclusive ? 'probe_lifetime' : 'probe_failure_lifetime')
        );

        return $outcome;
    }

    /**
     * @param array{status: int, type: string, length: int|null}|null $response Null when the request failed
     * @param int|false $size Size of the file on disk
     * @return array{result: string, status: int|null}
     */
    private function classify(?array $response, int|false $size): array
    {
        if ($response === null) {
            return ['result' => 'unknown', 'status' => null];
        }

        $status = $response['status'];
        // A server that does not answer HEAD, or fails, says nothing about the file
        if ($status >= 500 || $status === 405) {
            return ['result' => 'unknown', 'status' => $status];
        }

        if ($status >= 200 && $status < 300) {
            // A page of the site that is shown for every address is not the file: it is HTML and not as large
            $isFile = ($size !== false && $response['length'] === $size)
                || !str_starts_with(strtolower($response['type']), 'text/html');

            return ['result' => $isFile ? 'reachable' : 'blocked', 'status' => $status];
        }

        return ['result' => 'blocked', 'status' => $status];
    }

    /**
     * HEAD requests for all the paths at once. The content of a file is never transferred.
     *
     * @param string[] $paths Relative to the document root
     * @return array<string, array{status: int, type: string, length: int|null}|null> Null where a request failed
     */
    protected function request(string $origin, array $paths): array
    {
        $timeout = max(1, (int) static::config()->get('probe_timeout'));
        $client = $this->client ?? new Client();

        $promises = [];
        foreach ($paths as $path) {
            // Redirects are not followed: a redirect is not the file. The certificate is not verified because only
            // the status of the site's own address is read, and local sites often have a self-signed one.
            $promises[$path] = $client->requestAsync('HEAD', $origin . '/' . $path, [
                'timeout' => $timeout,
                'connect_timeout' => $timeout,
                'http_errors' => false,
                'allow_redirects' => false,
                'verify' => false,
                'headers' => ['User-Agent' => 'silverstripe-site-health'],
            ]);
        }

        $responses = [];
        foreach (Utils::settle($promises)->wait() as $path => $settled) {
            $responses[$path] = null;
            if ($settled['state'] === 'fulfilled') {
                $response = $settled['value'];
                $length = $response->getHeaderLine('Content-Length');
                $responses[$path] = [
                    'status' => $response->getStatusCode(),
                    'type' => $response->getHeaderLine('Content-Type'),
                    'length' => ctype_digit($length) ? (int) $length : null,
                ];
            }
        }

        return $responses;
    }

    /**
     * Files of the project that exist, as the path a browser would ask for under this document root, with their size.
     *
     * @return array<string, int|false>
     */
    private function getProbeFiles(string $documentRoot): array
    {
        $project = $this->normalise($this->getProjectPath());
        if ($project === null) {
            return [];
        }

        if ($project === $documentRoot) {
            $prefix = '';
        } elseif (str_starts_with($project, $documentRoot . '/')) {
            $prefix = substr($project, strlen($documentRoot) + 1) . '/';
        } else {
            // The project folder is not inside the document root, so its files are not served
            return [];
        }

        $files = [];
        foreach ((array) static::config()->get('probe_files') as $relative) {
            $relative = ltrim((string) $relative, '/');
            if ($relative !== '' && is_file($project . '/' . $relative)) {
                $files[$prefix . $relative] = filesize($project . '/' . $relative);
            }
        }

        return $files;
    }

    /**
     * The address of the site (scheme, host and port), or null where no request can be made: on the command line.
     */
    protected function getOrigin(): ?string
    {
        if (Director::is_cli()) {
            return null;
        }

        $parts = parse_url(Director::absoluteBaseURL());
        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    protected function getProjectPath(): string
    {
        return BASE_PATH;
    }

    private function getCache(): CacheInterface
    {
        return $this->cache ?? Injector::inst()->get(CacheInterface::class . '.sitehealth');
    }

    /**
     * Resolves symlinks (a "current" release link, MAMP aliases ...) so equal folders compare as equal.
     */
    private function normalise(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $real = realpath($path);

        return $real === false ? null : rtrim(str_replace('\\', '/', $real), '/');
    }

    protected function getDocumentRoot(): ?string
    {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? null;

        return is_string($root) ? $root : null;
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }
}
