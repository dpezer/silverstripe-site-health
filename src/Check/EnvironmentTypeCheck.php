<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;

/**
 * SS_ENVIRONMENT_TYPE should be "live" in production. "dev" exposes errors and developer tools.
 */
class EnvironmentTypeCheck implements HealthCheck
{
    use Configurable;

    /**
     * Host names (or suffixes, when starting with a dot) treated as a developer machine.
     *
     * @config
     * @var string[]
     */
    private static array $local_hosts = ['localhost', '.localhost', '.local', '.test'];

    public function getID(): string
    {
        return 'environment_type';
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
        $type = $this->getEnvironmentType();
        $params = ['type' => $type];

        if ($type === 'live') {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_LIVE', self::class . '.LABEL_LIVE'),
                description: _t(self::class . '.DESCRIPTION_LIVE', self::class . '.DESCRIPTION_LIVE'),
            );
        }

        // Developer machines are expected to run in dev mode, so only nudge. Anywhere else it is a real problem.
        $isCritical = $type === 'dev' && !$this->isLocalHost($this->getHostName());

        return new CheckResult(
            check: $this->getID(),
            status: $isCritical ? Status::Critical : Status::Recommended,
            label: _t(self::class . '.LABEL_NOT_LIVE', self::class . '.LABEL_NOT_LIVE', $params),
            // What dev mode does (errors on screen, open developer tools) is not what test mode does
            description: $type === 'dev'
                ? _t(self::class . '.DESCRIPTION_DEV', self::class . '.DESCRIPTION_DEV')
                : _t(self::class . '.DESCRIPTION_TEST', self::class . '.DESCRIPTION_TEST'),
        );
    }

    public function isLocalHost(string $host): bool
    {
        $host = strtolower($host);

        // Private and reserved IP ranges (127.0.0.1, 192.168.x.x, ::1 ...) are not publicly reachable.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) === false;
        }

        foreach ((array) static::config()->get('local_hosts') as $local) {
            $local = strtolower($local);
            if ($host === ltrim($local, '.') || ($local[0] === '.' && str_ends_with($host, $local))) {
                return true;
            }
        }

        return false;
    }

    protected function getEnvironmentType(): string
    {
        return Director::get_environment_type();
    }

    protected function getHostName(): string
    {
        return (string) Director::hostName();
    }
}
