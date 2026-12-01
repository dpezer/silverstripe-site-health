<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Version\ReleaseData;
use SilverStripe\Dev\TestOnly;

class FakeReleaseData implements ReleaseData, TestOnly
{
    /**
     * @param array<string, string[]>|null $versions Stable versions per package, null for "could not be retrieved"
     * @param array<string, array<int, array{cycle: string, eol: string|false, support: string|false}>|null> $cycles
     *        Release cycles per product (e.g. "php"); a missing or null product counts as "could not be retrieved"
     * @param array<string, array<int, array<string, mixed>>|null> $advisories Advisories per package; packages that
     *        are missing count as "could not be retrieved", an empty list as "no advisories"
     */
    public function __construct(
        private readonly ?array $versions = [],
        private readonly array $cycles = [],
        private readonly array $advisories = [],
    ) {
    }

    public function getStableVersions(string $package): ?array
    {
        return $this->versions[$package] ?? null;
    }

    public function getStableVersionsFor(array $packages): array
    {
        $result = [];
        foreach ($packages as $package) {
            $result[$package] = $this->getStableVersions($package);
        }

        return $result;
    }

    public function getSecurityAdvisories(array $packages): array
    {
        $result = [];
        foreach ($packages as $package) {
            $result[$package] = $this->advisories[$package] ?? null;
        }

        return $result;
    }

    public function getCycles(string $product): ?array
    {
        return $this->cycles[$product] ?? null;
    }
}
