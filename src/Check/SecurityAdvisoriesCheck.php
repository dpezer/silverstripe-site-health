<?php

namespace Dpws\SiteHealth\Check;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Dpws\SiteHealth\Version\ReleaseData;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Looks for known security vulnerabilities in the installed Composer packages, using the same advisory
 * database as `composer audit`. Every installed package counts, not only the ones the project requires
 * directly, because a vulnerable dependency is as exploitable as a vulnerable module.
 *
 * Packages installed from a development branch cannot be matched against a version range, so they are listed
 * as not checked.
 */
class SecurityAdvisoriesCheck implements HealthCheck
{
    use Configurable;

    private const MAX_LISTED = 15;

    /**
     * Advisory IDs (PKSA-...) or CVE numbers that are known and accepted, e.g. one that does not apply to how
     * this site uses the package.
     *
     * @config
     * @var string[]
     */
    private static array $ignored_advisories = [];

    /**
     * Packages to leave out entirely.
     *
     * @config
     * @var string[]
     */
    private static array $ignored_packages = [];

    public function __construct(private readonly ?ReleaseData $releaseData = null)
    {
    }

    public function getID(): string
    {
        return 'security_advisories';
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

        $ignoredPackages = (array) static::config()->get('ignored_packages');
        $ignoredAdvisories = (array) static::config()->get('ignored_advisories');

        $checkable = [];
        $notChecked = [];
        foreach ($this->getInstalledPackages() as $package => $version) {
            if (in_array($package, $ignoredPackages, true)) {
                continue;
            }
            if ($this->isDevelopmentVersion($version)) {
                $notChecked[] = $package;
            } else {
                $checkable[$package] = $version;
            }
        }

        $advisories = $checkable ? $this->getReleaseData()->getSecurityAdvisories(array_keys($checkable)) : [];

        $found = [];
        $unavailable = 0;
        foreach ($checkable as $package => $version) {
            $list = $advisories[$package] ?? null;
            if ($list === null) {
                $unavailable++;
                continue;
            }

            foreach ($list as $advisory) {
                if (
                    in_array(
                        $advisory['advisoryId'],
                        $ignoredAdvisories,
                        true
                    ) || in_array($advisory['cve'], $ignoredAdvisories, true)
                ) {
                    continue;
                }
                if ($this->affects($version, $advisory['affectedVersions'])) {
                    $found[] = ['package' => $package, 'version' => $version, 'advisory' => $advisory];
                }
            }
        }

        $details = [];
        $actions = [];
        foreach ($found as $index => $finding) {
            if ($index >= self::MAX_LISTED) {
                $details[] = _t(
                    self::class . '.DETAIL_MORE',
                    self::class . '.DETAIL_MORE',
                    ['count' => count($found) - self::MAX_LISTED]
                );
                break;
            }

            $advisory = $finding['advisory'];
            $title = mb_substr($advisory['title'], 0, 200);
            $details[] = _t(
                self::class . ($advisory['cve'] !== null ? '.DETAIL_FOUND_CVE' : '.DETAIL_FOUND'),
                self::class . ($advisory['cve'] !== null ? '.DETAIL_FOUND_CVE' : '.DETAIL_FOUND'),
                [
                    'package' => $finding['package'],
                    'version' => $this->displayVersion($finding['version']),
                    'title' => $title,
                    'cve' => (string) $advisory['cve'],
                ]
            );
            // Only plain https links: the URL comes from an external database
            if (count($actions) < 5 && is_string($advisory['link']) && preg_match('#^https://#i', $advisory['link'])) {
                $actions[] = ['title' => $title, 'url' => $advisory['link']];
            }
        }

        $checked = count($checkable) - $unavailable;
        if ($checked > 0) {
            $details[] = _t(self::class . '.DETAIL_CHECKED', self::class . '.DETAIL_CHECKED', ['count' => $checked]);
        }
        if ($notChecked) {
            $details[] = _t(
                self::class . '.DETAIL_NOT_CHECKED',
                self::class . '.DETAIL_NOT_CHECKED',
                ['packages' => implode(', ', $notChecked)]
            );
        }
        if ($unavailable > 0) {
            $details[] = _t(
                self::class . '.DETAIL_UNAVAILABLE',
                self::class . '.DETAIL_UNAVAILABLE',
                ['count' => $unavailable]
            );
        }

        if ($found) {
            $status = Status::Critical;
            $label = _t(self::class . '.LABEL_FOUND', self::class . '.LABEL_FOUND', ['count' => count($found)]);
        } elseif ($checkable && $unavailable === count($checkable)) {
            // Nothing could be looked up: say so instead of claiming the site is free of vulnerabilities
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN');
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, $actions, $details);
    }

    /**
     * Whether an installed version falls into an advisory's affected range, e.g. "<5.4.31|>=6.0.0,<6.0.17".
     */
    private function affects(string $version, string $affectedVersions): bool
    {
        try {
            return Semver::satisfies($version, $affectedVersions);
        } catch (Throwable) {
            // A range that cannot be parsed is not proof that the site is affected
            return false;
        }
    }

    private function isDevelopmentVersion(string $version): bool
    {
        return str_starts_with($version, 'dev-') || str_ends_with($version, '-dev');
    }

    /**
     * Composer's normalised version ("6.3.12.0") is what the ranges are matched against; show the short form.
     */
    private function displayVersion(string $version): string
    {
        return (string) preg_replace('/^(\d+\.\d+\.\d+)\.0$/', '$1', $version);
    }

    /**
     * Installed packages that are not development-only, with their normalised versions.
     *
     * @return array<string, string>
     */
    protected function getInstalledPackages(): array
    {
        try {
            $root = InstalledVersions::getRootPackage()['name'] ?? null;
            $packages = [];
            foreach (InstalledVersions::getInstalledPackages() as $package) {
                $version = InstalledVersions::getVersion($package);
                // Replaced and provided packages are listed without a version of their own
                if ($package === $root || $version === null || !InstalledVersions::isInstalled($package, false)) {
                    continue;
                }
                $packages[$package] = $version;
            }
            ksort($packages);

            return $packages;
        } catch (Throwable) {
            return [];
        }
    }

    protected function getReleaseData(): ReleaseData
    {
        return $this->releaseData ?? Injector::inst()->get(ReleaseData::class);
    }
}
