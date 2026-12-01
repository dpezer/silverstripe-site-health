<?php

namespace Dpws\SiteHealth\Check;

/**
 * The Silverstripe 6 server requirements ask for write access to the assets folder (uploads) and the temp
 * folder (manifest, object and template caches).
 */
class WritableDirectoriesCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'writable_directories';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::FILES;
    }

    public function run(): CheckResult
    {
        $details = [];
        $failed = false;
        foreach ($this->getDirectories() as $name => $path) {
            $writable = is_dir($path) && is_writable($path);
            $failed = $failed || !$writable;
            $key = $writable ? '.DETAIL_WRITABLE' : '.DETAIL_NOT_WRITABLE';
            $details[] = _t(self::class . $key, self::class . $key, ['name' => $name, 'path' => $path]);
        }

        return new CheckResult(
            check: $this->getID(),
            status: $failed ? Status::Critical : Status::Good,
            label: $failed
                ? _t(self::class . '.LABEL_FAILED', self::class . '.LABEL_FAILED')
                : _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
            description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION'),
            badge: _t(self::class . '.BADGE', self::class . '.BADGE'),
            details: $details,
        );
    }

    /**
     * @return array<string, string> Translated name => absolute path
     */
    protected function getDirectories(): array
    {
        return [
            _t(self::class . '.NAME_ASSETS', self::class . '.NAME_ASSETS') => ASSETS_PATH,
            _t(self::class . '.NAME_TEMP', self::class . '.NAME_TEMP') => TEMP_PATH,
        ];
    }
}
