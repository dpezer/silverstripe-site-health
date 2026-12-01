<?php

namespace Dpws\SiteHealth\Version;

/**
 * Where the latest release information comes from. The default implementation asks Packagist and
 * endoflife.date; replace it through Injector to use a mirror or to work offline.
 */
interface ReleaseData
{
    /**
     * Stable releases of a Composer package, e.g. ['6.3.12', '6.3.11', ...] in no particular order.
     *
     * @return string[]|null Null when the information could not be retrieved
     */
    public function getStableVersions(string $package): ?array;

    /**
     * Same as {@link getStableVersions()} for many packages at once, so implementations can fetch them concurrently.
     *
     * @param string[] $packages
     * @return array<string, string[]|null> Keyed by package name, null where it could not be retrieved
     */
    public function getStableVersionsFor(array $packages): array;

    /**
     * Known security advisories of Composer packages, from the database `composer audit` uses. Advisories cover
     * every affected version range ever published, so the caller still has to match them against the installed
     * version.
     *
     * @param string[] $packages
     * @return array<string, array<int, array<string, string|null>>|null>
     *         Each advisory has the keys advisoryId, title, link, cve, affectedVersions and severity.
     *         Keyed by package name. An empty list means "no advisories", null means "could not be retrieved".
     */
    public function getSecurityAdvisories(array $packages): array;

    /**
     * Release cycles of a product with their support dates, by endoflife.date product name
     * (e.g. "php", "mysql", "mariadb", "postgresql").
     *
     * @return array<int, array{cycle: string, eol: string|false, support: string|false}>|null
     *         Null when the information could not be retrieved. Dates are Y-m-d, false means "not set".
     */
    public function getCycles(string $product): ?array;
}
