<?php

namespace Dpws\SiteHealth\Check;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use DateTimeImmutable;
use Dpws\SiteHealth\Version\ReleaseData;
use Dpws\SiteHealth\Version\Versions;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Checks the PHP version running this request in two ways:
 * - does it satisfy what Silverstripe requires (the "php" constraint in the framework's composer.json)?
 * - does its release branch still receive security fixes (endoflife.date)?
 */
class PhpVersionCheck implements HealthCheck
{
    use Configurable;

    /**
     * Installed package whose composer.json "require.php" constraint has to be met.
     *
     * @config
     */
    private static string $requirement_package = 'silverstripe/framework';

    /**
     * Recommend an upgrade when the PHP branch reaches end of life within this many days.
     *
     * @config
     */
    private static int $eol_warning_days = 180;

    /**
     * PHP branches the Silverstripe documentation lists as supported, per framework version. The framework's
     * composer.json only has a lower bound (^8.3), so this is where the upper bound comes from. The highest
     * entry at or below the installed framework version applies, so "6.2" also covers 6.3 until a newer
     * entry is added.
     *
     * @config
     * @var array<string, string[]>
     */
    private static array $supported_php = [
        '5.0' => ['8.1', '8.2'],
        '5.2' => ['8.1', '8.2', '8.3'],
        '6.0' => ['8.3', '8.4'],
        '6.2' => ['8.3', '8.4', '8.5'],
    ];

    public function __construct(private readonly ?ReleaseData $releaseData = null)
    {
    }

    public function getID(): string
    {
        return 'php_version';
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
        $version = $this->getPhpVersion();
        $branch = Versions::major($version) . '.' . Versions::minor($version);
        $package = (string) static::config()->get('requirement_package');
        $requirement = $this->getPhpRequirement($package);
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $actions = [
            [
                'title' => _t(self::class . '.ACTION_REQUIREMENTS', self::class . '.ACTION_REQUIREMENTS'),
                'url' => 'https://docs.silverstripe.org/en/6/getting_started/server_requirements/',
            ],
            [
                'title' => _t(self::class . '.ACTION_SUPPORTED_VERSIONS', self::class . '.ACTION_SUPPORTED_VERSIONS'),
                'url' => 'https://www.php.net/supported-versions.php',
            ],
        ];
        $details = [
            _t(self::class . '.DETAIL_INSTALLED', self::class . '.DETAIL_INSTALLED', [
                'version' => $version,
                'sapi' => PHP_SAPI,
            ]),
        ];

        if ($requirement !== null) {
            $details[] = _t(self::class . '.DETAIL_REQUIREMENT', self::class . '.DETAIL_REQUIREMENT', [
                'package' => $package,
                'requirement' => $requirement,
            ]);

            if (!$this->meetsRequirement($version, $requirement)) {
                return new CheckResult(
                    check: $this->getID(),
                    status: Status::Critical,
                    label: _t(
                        self::class . '.LABEL_REQUIREMENT_FAILED',
                        self::class . '.LABEL_REQUIREMENT_FAILED',
                        ['version' => $version]
                    ),
                    description: _t(
                        self::class . '.DESCRIPTION_REQUIREMENT_FAILED',
                        self::class . '.DESCRIPTION_REQUIREMENT_FAILED',
                        ['package' => $package, 'requirement' => $requirement]
                    ),
                    badge: $badge,
                    actions: $actions,
                    details: $details,
                );
            }
        }

        $status = Status::Good;
        $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD', ['version' => $version]);
        $description = _t(self::class . '.DESCRIPTION_GOOD', self::class . '.DESCRIPTION_GOOD');

        $frameworkVersion = $this->getFrameworkVersion($package);
        $supported = $frameworkVersion !== null ? $this->supportedBranches($frameworkVersion) : null;
        if ($supported !== null) {
            $details[] = _t(self::class . '.DETAIL_SUPPORTED', self::class . '.DETAIL_SUPPORTED', [
                'framework' => Versions::major($frameworkVersion) . '.' . Versions::minor($frameworkVersion),
                'branches' => implode(', ', $supported),
            ]);

            if (!in_array($branch, $supported, true)) {
                $status = Status::Recommended;
                $label = _t(self::class . '.LABEL_UNSUPPORTED', self::class . '.LABEL_UNSUPPORTED', [
                    'branch' => $branch,
                    'framework' => Versions::major($frameworkVersion) . '.' . Versions::minor($frameworkVersion),
                ]);
                $description = _t(self::class . '.DESCRIPTION_UNSUPPORTED', self::class . '.DESCRIPTION_UNSUPPORTED');
            }
        }

        $cycles = $this->getReleaseData()->getCycles('php');
        if ($cycles === null) {
            $details[] = _t(self::class . '.DETAIL_SUPPORT_UNKNOWN', self::class . '.DETAIL_SUPPORT_UNKNOWN');

            return new CheckResult($this->getID(), $status, $label, $description, $badge, $actions, $details);
        }

        $eol = null;
        foreach ($cycles as $cycle) {
            if ($cycle['cycle'] === $branch) {
                $eol = $cycle['eol'];
            }
        }

        if (is_string($eol)) {
            $details[] = _t(self::class . '.DETAIL_EOL', self::class . '.DETAIL_EOL', [
                'branch' => $branch,
                'date' => $eol,
            ]);

            $daysLeft = $this->daysUntil($eol);
            if ($daysLeft < 0) {
                $status = Status::Critical;
                $label = _t(self::class . '.LABEL_EOL', self::class . '.LABEL_EOL', ['branch' => $branch]);
                $description = _t(self::class . '.DESCRIPTION_EOL', self::class . '.DESCRIPTION_EOL');
            } elseif ($status === Status::Good && $daysLeft <= (int) static::config()->get('eol_warning_days')) {
                $status = Status::Recommended;
                $label = _t(self::class . '.LABEL_EOL_SOON', self::class . '.LABEL_EOL_SOON', [
                    'branch' => $branch,
                    'date' => $eol,
                ]);
                $description = _t(self::class . '.DESCRIPTION_EOL_SOON', self::class . '.DESCRIPTION_EOL_SOON');
            }
        }

        $newest = $this->newestBranch($cycles);
        if ($newest !== null && version_compare($newest, $branch, '>')) {
            $details[] = _t(self::class . '.DETAIL_NEWEST', self::class . '.DETAIL_NEWEST', ['branch' => $newest]);
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, $actions, $details);
    }

    /**
     * @return string[]|null Supported PHP branches for this framework version, null if the table has no entry
     */
    private function supportedBranches(string $frameworkVersion): ?array
    {
        $minor = Versions::major($frameworkVersion) . '.' . Versions::minor($frameworkVersion);
        $table = (array) static::config()->get('supported_php');

        $best = null;
        foreach (array_keys($table) as $from) {
            $from = (string) $from;
            if (version_compare($from, $minor, '<=') && ($best === null || version_compare($from, $best, '>'))) {
                $best = $from;
            }
        }

        return $best !== null ? array_map('strval', (array) $table[$best]) : null;
    }

    /**
     * @param array<int, array{cycle: string}> $cycles
     */
    private function newestBranch(array $cycles): ?string
    {
        $newest = null;
        foreach ($cycles as $cycle) {
            if (
                preg_match(
                    '/^\d+\.\d+$/',
                    $cycle['cycle']
                ) && ($newest === null || version_compare($cycle['cycle'], $newest, '>'))
            ) {
                $newest = $cycle['cycle'];
            }
        }

        return $newest;
    }

    private function daysUntil(string $date): int
    {
        $target = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($target === false) {
            return PHP_INT_MAX;
        }

        return (int) $this->today()->diff($target)->format('%r%a');
    }

    private function meetsRequirement(string $version, string $requirement): bool
    {
        try {
            return Semver::satisfies($version, $requirement);
        } catch (Throwable) {
            // A constraint we cannot parse is no reason to claim the requirement is not met
            return true;
        }
    }

    /**
     * Plain major.minor.patch, without distro suffixes like "-1+ubuntu22.04".
     */
    protected function getPhpVersion(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
    }

    /**
     * The "php" constraint of an installed package, e.g. "^8.3".
     */
    protected function getPhpRequirement(string $package): ?string
    {
        try {
            if (!InstalledVersions::isInstalled($package)) {
                return null;
            }
            $path = InstalledVersions::getInstallPath($package);
            $file = $path !== null ? $path . '/composer.json' : null;
            if ($file === null || !is_file($file)) {
                return null;
            }
            $requirement = json_decode((string) file_get_contents($file), true)['require']['php'] ?? null;

            return is_string($requirement) ? $requirement : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Installed stable version of the framework (e.g. "6.3.12"), null if it is not installed or a dev branch.
     */
    protected function getFrameworkVersion(string $package): ?string
    {
        try {
            $version = InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
        } catch (Throwable) {
            return null;
        }

        return $version !== null ? Versions::normalize($version) : null;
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
