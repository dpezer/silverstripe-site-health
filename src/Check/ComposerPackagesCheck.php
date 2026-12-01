<?php

namespace Dpws\SiteHealth\Check;

use Composer\InstalledVersions;
use Dpws\SiteHealth\Version\ReleaseData;
use Dpws\SiteHealth\Version\Versions;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Compares the packages the project requires directly (the "require" section of its composer.json, the
 * equivalent of WordPress "plugins") with the latest stable releases on Packagist.
 *
 * Only a newer release within the installed major version counts as an update, because that is what
 * `composer update` can install. A newer major version is listed for information.
 */
class ComposerPackagesCheck implements HealthCheck
{
    use Configurable;

    /**
     * Packages to leave out, e.g. private ones that are not on Packagist.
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
        return 'composer_packages';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::CMS;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');
        $actions = [[
            'title' => _t(self::class . '.ACTION_UPDATING', self::class . '.ACTION_UPDATING'),
            'url' => 'https://getcomposer.org/doc/03-cli.md#update-u-upgrade',
        ]];

        $requirements = $this->getDirectRequirements();
        if ($requirements === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_NO_REQUIREMENTS', self::class . '.LABEL_NO_REQUIREMENTS'),
                description: _t(
                    self::class . '.DESCRIPTION_NO_REQUIREMENTS',
                    self::class . '.DESCRIPTION_NO_REQUIREMENTS'
                ),
                badge: $badge,
            );
        }

        $comparable = [];
        $notCompared = [];
        $ignored = (array) static::config()->get('ignored_packages');
        foreach ($requirements as $package) {
            $installed = $this->getInstalledVersion($package);
            if ($installed === null || in_array($package, $ignored, true)) {
                continue;
            }

            $normalized = Versions::normalize($installed);
            if ($normalized !== null) {
                $comparable[$package] = $normalized;
            } else {
                $notCompared[] = $package . ' ' . $installed;
            }
        }

        $latest = $comparable ? $this->getReleaseData()->getStableVersionsFor(array_keys($comparable)) : [];

        $details = [];
        $majors = [];
        $unavailable = [];
        $current = 0;
        $updates = 0;
        foreach ($comparable as $package => $installed) {
            $versions = $latest[$package] ?? null;
            if ($versions === null) {
                $unavailable[] = $package;
                continue;
            }

            $params = ['package' => $package, 'installed' => $installed];
            $latestInMajor = Versions::latest($versions, Versions::major($installed));
            $newest = Versions::latest($versions);
            if ($latestInMajor !== null && version_compare($latestInMajor, $installed, '>')) {
                $updates++;
                $details[] = _t(
                    self::class . '.DETAIL_UPDATE',
                    self::class . '.DETAIL_UPDATE',
                    $params + ['latest' => $latestInMajor]
                );
            } elseif ($newest !== null && Versions::major($newest) > Versions::major($installed)) {
                $current++;
                $majors[] = _t(
                    self::class . '.DETAIL_NEW_MAJOR',
                    self::class . '.DETAIL_NEW_MAJOR',
                    $params + ['latest' => $newest]
                );
            } else {
                $current++;
            }
        }

        $details = array_merge($details, $majors);
        if ($current) {
            $details[] = _t(self::class . '.DETAIL_CURRENT', self::class . '.DETAIL_CURRENT', ['count' => $current]);
        }
        if ($notCompared) {
            $details[] = _t(
                self::class . '.DETAIL_NOT_COMPARED',
                self::class . '.DETAIL_NOT_COMPARED',
                ['packages' => implode(', ', $notCompared)]
            );
        }
        if ($unavailable) {
            $details[] = _t(
                self::class . '.DETAIL_UNAVAILABLE',
                self::class . '.DETAIL_UNAVAILABLE',
                ['packages' => implode(', ', $unavailable)]
            );
        }

        if ($updates) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UPDATES', self::class . '.LABEL_UPDATES');
        } elseif ($comparable && count($unavailable) === count($comparable)) {
            // Nothing could be looked up at all: say so instead of claiming everything is fine
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN');
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, $actions, $details);
    }

    /**
     * Names of the packages in the "require" section of the project's composer.json, without platform
     * requirements such as php or ext-intl. Null when the file cannot be read.
     *
     * @return string[]|null
     */
    protected function getDirectRequirements(): ?array
    {
        $file = BASE_PATH . '/composer.json';
        if (!is_file($file)) {
            return null;
        }

        try {
            $require = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['require'] ?? [];
        } catch (Throwable) {
            return null;
        }

        return array_values(array_filter(
            array_keys((array) $require),
            static fn ($name) => (bool) preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', (string) $name)
        ));
    }

    /**
     * Version of an installed package as Composer reports it (e.g. "3.1.2" or "dev-main"), null if not installed.
     */
    protected function getInstalledVersion(string $package): ?string
    {
        try {
            return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function getReleaseData(): ReleaseData
    {
        return $this->releaseData ?? Injector::inst()->get(ReleaseData::class);
    }
}
