<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Control\Director;
use SilverStripe\Control\Middleware\AllowedHostsMiddleware;
use SilverStripe\Core\Injector\Injector;

/**
 * Is SS_ALLOWED_HOSTS set, and does it say what the site means?
 *
 * Silverstripe builds links (for example in password reset emails) from the Host header of the request. Unless the
 * accepted host names are listed, anyone can send a request with their own host name and have those links point to
 * their own site (host header injection). While no list is set, Silverstripe also writes a warning to the error log
 * on every request.
 *
 * The middleware compares the Host header with the list exactly, case-sensitively: no wildcards (a lone "*" accepts
 * everything on purpose), no scheme or path, and the port has to be part of the entry when it is not 80 or 443. A
 * list with entries that cannot match is a common mistake, so those are reported too.
 *
 * The check reads what the middleware actually uses, so a list set in YAML counts as well as one from the .env file.
 */
class AllowedHostsCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'allowed_hosts';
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
        $live = $this->isLive();
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $raw = array_map('strval', $this->getAllowedHosts());
        // A trailing comma leaves an empty entry behind, which does no harm
        $hosts = array_values(array_filter($raw, static fn (string $host) => $host !== ''));

        if (!$raw) {
            return new CheckResult(
                check: $this->getID(),
                status: $live ? Status::Critical : Status::Recommended,
                label: _t(self::class . '.LABEL_NOT_SET', self::class . '.LABEL_NOT_SET'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_NOT_SET', self::class . '.DETAIL_NOT_SET')],
            );
        }

        if (!$hosts) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_NEVER_MATCH', self::class . '.LABEL_NEVER_MATCH'),
                description: $description,
                badge: $badge,
            );
        }

        if ($hosts === ['*']) {
            return new CheckResult(
                check: $this->getID(),
                status: $live ? Status::Recommended : Status::Good,
                label: _t(self::class . '.LABEL_WILDCARD', self::class . '.LABEL_WILDCARD'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_WILDCARD', self::class . '.DETAIL_WILDCARD')],
            );
        }

        $details = [_t(
            self::class . '.DETAIL_HOSTS',
            self::class . '.DETAIL_HOSTS',
            ['hosts' => implode(', ', $hosts)]
        )];

        $unmatchable = array_values(array_filter($hosts, fn (string $host) => $this->cannotMatch($host)));
        foreach ($unmatchable as $host) {
            $details[] = _t(
                self::class . '.DETAIL_UNMATCHABLE',
                self::class . '.DETAIL_UNMATCHABLE',
                ['host' => $host]
            );
        }

        if (count($unmatchable) === count($hosts)) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_NEVER_MATCH', self::class . '.LABEL_NEVER_MATCH'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        // Requests to the host the site's own base URL names have to be accepted too
        $expected = $this->expectedHostHeader($this->getBaseUrl());
        $baseUrlMissing = $expected !== null && !in_array($expected, $hosts, true);
        if ($baseUrlMissing) {
            $details[] = _t(self::class . '.DETAIL_BASE_URL', self::class . '.DETAIL_BASE_URL', ['host' => $expected]);
        }

        if ($unmatchable) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UNMATCHABLE', self::class . '.LABEL_UNMATCHABLE');
        } elseif ($baseUrlMissing) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_BASE_URL_MISSING', self::class . '.LABEL_BASE_URL_MISSING');
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, [], $details);
    }

    /**
     * Whether an entry can never equal a Host header: the match is exact, so wildcards, schemes, paths, spaces and
     * capitals (browsers send host names in lower case) all make an entry useless.
     */
    private function cannotMatch(string $host): bool
    {
        return $host !== strtolower($host)
            || str_contains($host, '*')
            || str_contains($host, '/')
            || preg_match('/\s/', $host) === 1;
    }

    /**
     * The Host header a browser sends for a URL: "example.com", or "example.com:8080" when the port is not the
     * default of the scheme. Null when the URL has no host.
     */
    private function expectedHostHeader(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $scheme = strtolower($parts['scheme'] ?? 'http');
        $default = $scheme === 'https' ? 443 : 80;

        return $port !== null && $port !== $default ? $host . ':' . $port : $host;
    }

    /**
     * What the middleware that enforces the list is configured with (SS_ALLOWED_HOSTS or YAML).
     *
     * @return string[]
     */
    protected function getAllowedHosts(): array
    {
        return (array) Injector::inst()->get(AllowedHostsMiddleware::class, true)->getAllowedHosts();
    }

    protected function getBaseUrl(): string
    {
        return (string) Director::absoluteBaseURL();
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }
}
