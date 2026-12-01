<?php

namespace Dpws\SiteHealth\Version;

/**
 * Small helpers for plain release versions such as "6.3.12", "v1.6" or "1.2.3.4".
 */
final class Versions
{
    private const STABLE = '/^v?(\d+(?:\.\d+){1,3})$/';

    public static function isStable(string $version): bool
    {
        return self::normalize($version) !== null;
    }

    /**
     * Removes the "v" prefix and pads to at least three parts ("v1.6" becomes "1.6.0"), because
     * version_compare() considers "1.6" older than "1.6.0".
     *
     * @return string|null Null for anything that is not a plain release (dev branches, alphas, betas, RCs)
     */
    public static function normalize(string $version): ?string
    {
        if (!preg_match(self::STABLE, $version, $matches)) {
            return null;
        }

        $parts = explode('.', $matches[1]);
        while (count($parts) < 3) {
            $parts[] = '0';
        }

        return implode('.', $parts);
    }

    /**
     * Keeps only plain releases (drops dev branches, alphas, betas, release candidates), normalized.
     *
     * @param string[] $versions
     * @return string[]
     */
    public static function stable(array $versions): array
    {
        $stable = [];
        foreach ($versions as $version) {
            $normalized = self::normalize((string) $version);
            if ($normalized !== null) {
                $stable[$normalized] = $normalized;
            }
        }

        return array_values($stable);
    }

    /**
     * Highest of the given stable versions, optionally restricted to one major (and minor) line.
     *
     * @param string[] $versions
     */
    public static function latest(array $versions, ?int $major = null, ?int $minor = null): ?string
    {
        $latest = null;
        foreach (self::stable($versions) as $version) {
            if ($major !== null && self::major($version) !== $major) {
                continue;
            }
            if ($minor !== null && self::minor($version) !== $minor) {
                continue;
            }
            if ($latest === null || version_compare($version, $latest, '>')) {
                $latest = $version;
            }
        }

        return $latest;
    }

    public static function major(string $version): int
    {
        return (int) explode('.', ltrim($version, 'v'))[0];
    }

    public static function minor(string $version): int
    {
        return (int) (explode('.', ltrim($version, 'v'))[1] ?? 0);
    }
}
