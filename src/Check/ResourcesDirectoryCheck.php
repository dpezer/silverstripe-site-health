<?php

namespace Dpws\SiteHealth\Check;

/**
 * Silverstripe exposes the CSS, JavaScript and images of modules in one folder of the web root, named by
 * "extra.resources-dir" in the project's composer.json. It is "_resources" by default (projects created with
 * 4.4 or newer); older projects used "resources". There should be exactly one such folder, and it should be
 * the configured one.
 */
class ResourcesDirectoryCheck implements HealthCheck
{
    private const RECOMMENDED = '_resources';

    /**
     * Names Silverstripe has used as the default, so they are the ones that can be left behind.
     */
    private const KNOWN = ['_resources', 'resources'];

    public function getID(): string
    {
        return 'resources_directory';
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
        $configured = $this->getConfiguredDirectory();
        $public = $this->getPublicPath();
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');
        $actions = [[
            'title' => _t(self::class . '.ACTION_DOCUMENTATION', self::class . '.ACTION_DOCUMENTATION'),
            'url' => 'https://docs.silverstripe.org/en/6/developer_guides/templates/requirements/',
        ]];
        $details = [_t(self::class . '.DETAIL_CONFIGURED', self::class . '.DETAIL_CONFIGURED', ['dir' => $configured])];

        if (!is_dir($public . DIRECTORY_SEPARATOR . $configured)) {
            $details[] = _t(self::class . '.DETAIL_MISSING', self::class . '.DETAIL_MISSING', ['dir' => $configured]);

            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_MISSING', self::class . '.LABEL_MISSING', ['dir' => $configured]),
                description: $description,
                badge: $badge,
                actions: $actions,
                details: $details,
            );
        }

        $stale = array_values(array_filter(
            self::KNOWN,
            fn (string $dir) => $dir !== $configured && is_dir($public . DIRECTORY_SEPARATOR . $dir)
        ));
        foreach ($stale as $dir) {
            $details[] = _t(self::class . '.DETAIL_STALE', self::class . '.DETAIL_STALE', ['dir' => $dir]);
        }
        if ($configured !== self::RECOMMENDED) {
            $details[] = _t(self::class . '.DETAIL_CUSTOM', self::class . '.DETAIL_CUSTOM', [
                'dir' => $configured,
                'recommended' => self::RECOMMENDED,
            ]);
        }

        if ($stale) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_STALE', self::class . '.LABEL_STALE', ['dirs' => implode(', ', $stale)]);
        } elseif ($configured !== self::RECOMMENDED) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_CUSTOM', self::class . '.LABEL_CUSTOM', [
                'dir' => $configured,
                'recommended' => self::RECOMMENDED,
            ]);
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD', ['dir' => $configured]);
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, $actions, $details);
    }

    /**
     * The folder name from "extra.resources-dir" of the root composer.json, "_resources" when it is not set.
     */
    protected function getConfiguredDirectory(): string
    {
        return RESOURCES_DIR;
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }
}
