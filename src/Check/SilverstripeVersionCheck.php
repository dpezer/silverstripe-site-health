<?php

namespace Dpws\SiteHealth\Check;

use Composer\InstalledVersions;
use Dpws\SiteHealth\Version\ReleaseData;
use Dpws\SiteHealth\Version\Versions;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Compares the installed Silverstripe packages (as Composer knows them) with the latest stable releases on
 * Packagist. A package is up to date when no newer release exists in its own major line and no newer major
 * line exists at all.
 */
class SilverstripeVersionCheck implements HealthCheck
{
    use Configurable;

    private const CURRENT = 'current';
    private const UPDATE = 'update';
    private const UNKNOWN = 'unknown';

    /**
     * Packages to compare. Ones that are not installed are skipped.
     *
     * @config
     * @var string[]
     */
    private static array $packages = ['silverstripe/framework', 'silverstripe/cms'];

    public function __construct(private readonly ?ReleaseData $releaseData = null)
    {
    }

    public function getID(): string
    {
        return 'silverstripe_version';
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
        $details = [];
        $states = [];
        foreach ((array) static::config()->get('packages') as $package) {
            $installed = $this->getInstalledVersion($package);
            if ($installed === null) {
                continue;
            }

            [$state, $detail] = $this->compare($package, $installed);
            $states[] = $state;
            $details[] = $detail;
        }

        if (in_array(self::UPDATE, $states, true)) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UPDATE', self::class . '.LABEL_UPDATE');
        } elseif (!$states || in_array(self::UNKNOWN, $states, true)) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN');
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult(
            check: $this->getID(),
            status: $status,
            label: $label,
            description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION'),
            badge: _t(self::class . '.BADGE', self::class . '.BADGE'),
            actions: [[
                'title' => _t(self::class . '.ACTION_CHANGELOGS', self::class . '.ACTION_CHANGELOGS'),
                'url' => 'https://docs.silverstripe.org/en/changelogs/',
            ]],
            details: $details,
        );
    }

    /**
     * @return array{0: string, 1: string} State and the detail line to show
     */
    private function compare(string $package, string $installed): array
    {
        $params = ['package' => $package, 'installed' => $installed];

        if (!Versions::isStable($installed)) {
            return [self::UNKNOWN, _t(self::class . '.DETAIL_UNSTABLE', self::class . '.DETAIL_UNSTABLE', $params)];
        }

        $installed = (string) Versions::normalize($installed);
        $versions = $this->getReleaseData()->getStableVersions($package);
        $latest = $versions !== null ? Versions::latest($versions) : null;
        if ($latest === null) {
            return [self::UNKNOWN, _t(self::class . '.DETAIL_UNKNOWN', self::class . '.DETAIL_UNKNOWN', $params)];
        }

        $latestInMajor = Versions::latest($versions, Versions::major($installed));
        if ($latestInMajor !== null && version_compare($latestInMajor, $installed, '>')) {
            return [
                self::UPDATE,
                _t(
                    self::class . '.DETAIL_UPDATE',
                    self::class . '.DETAIL_UPDATE',
                    $params + ['latest' => $latestInMajor]
                ),
            ];
        }

        if (Versions::major($latest) > Versions::major($installed)) {
            return [
                self::UPDATE,
                _t(
                    self::class . '.DETAIL_NEW_MAJOR',
                    self::class . '.DETAIL_NEW_MAJOR',
                    $params + ['latest' => $latest]
                ),
            ];
        }

        return [self::CURRENT, _t(self::class . '.DETAIL_CURRENT', self::class . '.DETAIL_CURRENT', $params)];
    }

    /**
     * Version of an installed package as Composer reports it (e.g. "6.3.12" or "dev-main"), null if not installed.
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
