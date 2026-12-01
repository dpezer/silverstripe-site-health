<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Core\Config\Configurable;

/**
 * Checks the PHP extensions available to the web server. Composer only verifies the CLI PHP, which is often
 * a different binary or ini than PHP-FPM / Apache, so a site can break at runtime despite a clean install.
 */
class PhpExtensionsCheck implements HealthCheck
{
    use Configurable;

    /**
     * Missing one of these is critical. Use "a|b" when any one of several extensions is enough.
     * Taken from the Silverstripe 6 server requirements: the listed extensions, one image library and
     * one database connector.
     *
     * @config
     * @var string[]
     */
    private static array $required_extensions = [
        'ctype',
        'dom',
        'fileinfo',
        'hash',
        'intl',
        'mbstring',
        'session',
        'simplexml',
        'tokenizer',
        'xml',
        'gd|imagick',
        'mysqli|pdo_mysql|pgsql|pdo_pgsql|sqlite3|pdo_sqlite|sqlsrv|pdo_sqlsrv',
    ];

    /**
     * Missing one of these is only a recommendation. Same "a|b" syntax as above. These are not part of the
     * official requirements: exif is used to orient photos, curl by HTTP clients such as this module's.
     *
     * @config
     * @var string[]
     */
    private static array $recommended_extensions = [
        'zip',
        'exif',
        'curl',
    ];

    public function getID(): string
    {
        return 'php_extensions';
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
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $missingRequired = $this->findMissing((array) static::config()->get('required_extensions'));
        $missingRecommended = $this->findMissing((array) static::config()->get('recommended_extensions'));

        if ($missingRequired) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_REQUIRED_MISSING', self::class . '.LABEL_REQUIRED_MISSING'),
                description: _t(
                    self::class . '.DESCRIPTION_MISSING',
                    self::class . '.DESCRIPTION_MISSING',
                    ['extensions' => implode(', ', array_merge($missingRequired, $missingRecommended))]
                ),
                badge: $badge,
            );
        }

        if ($missingRecommended) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_RECOMMENDED_MISSING', self::class . '.LABEL_RECOMMENDED_MISSING'),
                description: _t(
                    self::class . '.DESCRIPTION_MISSING',
                    self::class . '.DESCRIPTION_MISSING',
                    ['extensions' => implode(', ', $missingRecommended)]
                ),
                badge: $badge,
            );
        }

        return new CheckResult(
            check: $this->getID(),
            status: Status::Good,
            label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
            description: _t(self::class . '.DESCRIPTION_GOOD', self::class . '.DESCRIPTION_GOOD', ['sapi' => PHP_SAPI]),
            badge: $badge,
        );
    }

    /**
     * @param string[] $extensions
     * @return string[] The entries (as written in config) where no alternative is loaded
     */
    protected function findMissing(array $extensions): array
    {
        $missing = [];
        foreach ($extensions as $entry) {
            $alternatives = explode('|', $entry);
            $loaded = array_filter($alternatives, fn (string $extension) => $this->isLoaded($extension));
            if (!$loaded) {
                $missing[] = implode(' / ', $alternatives);
            }
        }

        return $missing;
    }

    protected function isLoaded(string $extension): bool
    {
        return extension_loaded($extension);
    }
}
