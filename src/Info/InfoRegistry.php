<?php

namespace Dpws\SiteHealth\Info;

use InvalidArgumentException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;

/**
 * Resolves the configured {@link InfoProvider} implementations.
 */
class InfoRegistry
{
    use Configurable;
    use Injectable;

    /**
     * Class names of the providers, in the order their sections are shown.
     *
     * @config
     * @var string[]
     */
    private static array $providers = [];

    /**
     * Class names to leave out.
     *
     * @config
     * @var string[]
     */
    private static array $disabled_providers = [];

    /**
     * @return array<string, InfoProvider> Keyed by class name, in configured order
     */
    public function getProviders(): array
    {
        $disabled = (array) static::config()->get('disabled_providers');
        $providers = [];

        foreach ((array) static::config()->get('providers') as $class) {
            if (in_array($class, $disabled, true)) {
                continue;
            }

            $provider = Injector::inst()->create($class);
            if (!$provider instanceof InfoProvider) {
                throw new InvalidArgumentException(sprintf('%s must implement %s', $class, InfoProvider::class));
            }

            $providers[$class] = $provider;
        }

        return $providers;
    }
}
