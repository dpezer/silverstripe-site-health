<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Control\Director;

/**
 * Is the site served over HTTPS? Over plain HTTP, logins, session cookies and everything a visitor submits can be
 * read and changed on the way.
 *
 * Silverstripe only knows about HTTPS when the request says so. Behind a proxy or load balancer that ends HTTPS,
 * it has to be told to trust the proxy (SS_TRUSTED_PROXY_IPS), otherwise it treats every request as plain HTTP
 * and generates http:// links.
 *
 * Plain HTTP is fine on a development machine, so it is only reported elsewhere. From the command line there is no
 * request, so the scheme of the configured base URL decides.
 */
class HttpsCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'https';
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
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');
        $environment = $this->getEnvironmentType();
        $baseUrl = strtolower($this->getBaseUrl());

        if ($this->isHttps()) {
            // The request is secure, but Silverstripe may still build http:// links from a base URL set that way
            if (str_starts_with($baseUrl, 'http://')) {
                return new CheckResult(
                    check: $this->getID(),
                    status: Status::Recommended,
                    label: _t(self::class . '.LABEL_MIXED', self::class . '.LABEL_MIXED'),
                    description: $description,
                    badge: $badge,
                    details: [_t(self::class . '.DETAIL_BASE_URL_HTTP', self::class . '.DETAIL_BASE_URL_HTTP')],
                );
            }

            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
                description: $description,
                badge: $badge,
            );
        }

        if ($this->proxySaysHttps()) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_PROXY', self::class . '.LABEL_PROXY'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_PROXY', self::class . '.DETAIL_PROXY')],
            );
        }

        $status = match ($environment) {
            'live' => Status::Critical,
            'dev' => Status::Good,
            default => Status::Recommended,
        };

        return new CheckResult(
            check: $this->getID(),
            status: $status,
            label: $environment === 'dev'
                ? _t(self::class . '.LABEL_NOT_REQUIRED', self::class . '.LABEL_NOT_REQUIRED')
                : _t(self::class . '.LABEL_NOT_HTTPS', self::class . '.LABEL_NOT_HTTPS'),
            description: $description,
            badge: $badge,
        );
    }

    /**
     * True when the proxy in front of the site reports an HTTPS connection even though Silverstripe did not see one.
     */
    private function proxySaysHttps(): bool
    {
        return strtolower((string) $this->getServerVar('HTTP_X_FORWARDED_PROTO')) === 'https'
            || strtolower((string) $this->getServerVar('HTTP_X_FORWARDED_SSL')) === 'on'
            || strtolower((string) $this->getServerVar('HTTP_FRONT_END_HTTPS')) === 'on';
    }

    protected function isHttps(): bool
    {
        if (Director::is_cli()) {
            return str_starts_with(strtolower($this->getBaseUrl()), 'https://');
        }

        return Director::is_https();
    }

    protected function getBaseUrl(): string
    {
        return (string) Director::absoluteBaseURL();
    }

    protected function getEnvironmentType(): string
    {
        return Director::get_environment_type();
    }

    protected function getServerVar(string $name): ?string
    {
        $value = $_SERVER[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
