<?php

namespace Dpws\SiteHealth\Check;

use Composer\InstalledVersions;
use SilverStripe\Control\Director;
use Throwable;

/**
 * Packages from "require-dev" (test runners, debug bars, code style tools) are not needed to run a site. On a live
 * site they only add code that can leak information or be abused, and some have had serious vulnerabilities when
 * they were reachable over HTTP. Deploy with `composer install --no-dev`.
 *
 * Outside a live environment they are expected, so they are only reported there.
 */
class DevPackagesCheck implements HealthCheck
{
    private const MAX_LISTED = 15;

    public function getID(): string
    {
        return 'dev_packages';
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
        $packages = $this->getDevPackages();

        if (!$packages) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_NONE', self::class . '.LABEL_NONE'),
                description: $description,
                badge: $badge,
            );
        }

        $details = [];
        foreach (array_slice($packages, 0, self::MAX_LISTED) as $package) {
            $details[] = _t(self::class . '.DETAIL_PACKAGE', self::class . '.DETAIL_PACKAGE', ['package' => $package]);
        }
        if (count($packages) > self::MAX_LISTED) {
            $details[] = _t(
                self::class . '.DETAIL_MORE',
                self::class . '.DETAIL_MORE',
                ['count' => count($packages) - self::MAX_LISTED]
            );
        }

        $live = $this->isLive();

        return new CheckResult(
            check: $this->getID(),
            status: $live ? Status::Recommended : Status::Good,
            label: $live
                ? _t(self::class . '.LABEL_LIVE', self::class . '.LABEL_LIVE', ['count' => count($packages)])
                : _t(self::class . '.LABEL_NON_LIVE', self::class . '.LABEL_NON_LIVE', ['count' => count($packages)]),
            description: $description,
            badge: $badge,
            details: $details,
        );
    }

    /**
     * Installed packages that only "require-dev" asks for.
     *
     * @return string[]
     */
    protected function getDevPackages(): array
    {
        try {
            $packages = [];
            foreach (InstalledVersions::getInstalledPackages() as $package) {
                // Replaced and provided packages have no version of their own, so they are not real installs
                if (
                    InstalledVersions::getVersion($package) !== null
                    && InstalledVersions::isInstalled($package, true)
                    && !InstalledVersions::isInstalled($package, false)
                ) {
                    $packages[] = $package;
                }
            }
            sort($packages);

            return $packages;
        } catch (Throwable) {
            return [];
        }
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }
}
