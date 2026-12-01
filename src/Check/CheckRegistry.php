<?php

namespace Dpws\SiteHealth\Check;

use InvalidArgumentException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;

/**
 * Resolves the configured {@link HealthCheck} implementations.
 */
class CheckRegistry
{
    use Configurable;
    use Injectable;

    /**
     * Class names (or Injector service names) of the checks to run.
     *
     * @config
     * @var string[]
     */
    private static array $checks = [];

    /**
     * Class names or check IDs to skip, e.g. to turn off a check another module registered.
     *
     * @config
     * @var string[]
     */
    private static array $disabled_checks = [];

    /**
     * @return array<string, HealthCheck> Keyed by check ID, in registration order
     */
    public function getChecks(): array
    {
        $disabled = (array) static::config()->get('disabled_checks');
        $checks = [];

        foreach ((array) static::config()->get('checks') as $class) {
            if (in_array($class, $disabled, true)) {
                continue;
            }

            $check = Injector::inst()->create($class);
            if (!$check instanceof HealthCheck) {
                throw new InvalidArgumentException(sprintf('%s must implement %s', $class, HealthCheck::class));
            }

            if (in_array($check->getID(), $disabled, true)) {
                continue;
            }

            $checks[$check->getID()] = $check;
        }

        return $checks;
    }
}
