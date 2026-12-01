<?php

namespace Dpws\SiteHealth\Info\Provider;

use Composer\InstalledVersions;
use Dpws\SiteHealth\Info\InfoField;
use Throwable;

/**
 * The Composer packages that make up the site, the equivalent of the plugin lists of WordPress Site Health. Every
 * package is listed once, in the first group that fits: development only, required directly by the project,
 * Silverstripe modules and themes, everything else.
 */
class PackagesProvider extends AbstractProvider
{
    /**
     * Composer package types that mark a Silverstripe module, theme or recipe.
     *
     * @var string[]
     */
    private const SILVERSTRIPE_TYPES = [
        'silverstripe-vendormodule',
        'silverstripe-module',
        'silverstripe-theme',
        'silverstripe-recipe',
    ];

    public function getSections(): array
    {
        $direct = $this->getDirectRequirements();
        $silverstripe = $this->getPackagesOfTypes(self::SILVERSTRIPE_TYPES);

        $groups = [
            'packages-direct' => [],
            'packages-silverstripe' => [],
            'packages-other' => [],
            'packages-dev' => [],
        ];
        foreach ($this->getInstalledPackages() as $name => $installed) {
            if ($installed['dev']) {
                $group = 'packages-dev';
            } elseif (in_array($name, $direct, true)) {
                $group = 'packages-direct';
            } elseif (in_array($name, $silverstripe, true)) {
                $group = 'packages-silverstripe';
            } else {
                $group = 'packages-other';
            }
            $groups[$group][$name] = new InfoField($name, $installed['version']);
        }

        $sections = [];
        foreach ($groups as $key => $fields) {
            if ($fields) {
                $sections[] = $this->section($key, $fields, true, $key === 'packages-direct');
            }
        }

        return $sections;
    }

    /**
     * @return array<string, array{version: string, dev: bool}> Sorted by name; the root project and virtual packages
     *         (replaced or provided ones have no version of their own) are left out
     */
    protected function getInstalledPackages(): array
    {
        try {
            $root = InstalledVersions::getRootPackage()['name'] ?? null;
            $packages = [];
            foreach (InstalledVersions::getInstalledPackages() as $name) {
                $version = InstalledVersions::getPrettyVersion($name);
                if ($name === $root || $version === null) {
                    continue;
                }
                $packages[$name] = ['version' => $version, 'dev' => !InstalledVersions::isInstalled($name, false)];
            }
            ksort($packages);

            return $packages;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param string[] $types
     * @return string[]
     */
    protected function getPackagesOfTypes(array $types): array
    {
        $packages = [];
        try {
            foreach ($types as $type) {
                $packages = array_merge($packages, InstalledVersions::getInstalledPackagesByType($type));
            }
        } catch (Throwable) {
            // Without the type information everything is simply "other"
        }

        return $packages;
    }

    /**
     * Names in the "require" section of the project's composer.json, without platform requirements.
     *
     * @return string[]
     */
    protected function getDirectRequirements(): array
    {
        $file = BASE_PATH . '/composer.json';
        if (!is_file($file)) {
            return [];
        }

        try {
            $require = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['require'] ?? [];
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(
            array_keys((array) $require),
            static fn ($name) => (bool) preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', (string) $name)
        ));
    }
}
