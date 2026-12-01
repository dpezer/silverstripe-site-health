<?php

namespace Dpws\SiteHealth\Info;

use Psr\Log\LoggerInterface;
use ReflectionClass;
use Throwable;

/**
 * Asks every provider for its sections. A provider that fails does not take the screen down: its place is taken by
 * a section that says it could not be read, and the message goes to the log only (it may hold credentials or paths).
 */
class InfoCollector
{
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
    }

    /**
     * @param iterable<InfoProvider> $providers
     * @return array<string, InfoSection> Keyed by section key. A later section replaces an earlier one with that key.
     */
    public function collect(iterable $providers): array
    {
        $sections = [];
        foreach ($providers as $provider) {
            try {
                foreach ($provider->getSections() as $section) {
                    $sections[$section->key] = $section;
                }
            } catch (Throwable $e) {
                $name = (new ReflectionClass($provider))->getShortName();
                $this->logger?->warning(
                    sprintf('Site health info provider "%s" failed: %s', $name, $e->getMessage()),
                    ['exception' => $e]
                );

                $key = 'error-' . strtolower($name);
                $sections[$key] = new InfoSection(
                    key: $key,
                    label: $name,
                    fields: [
                        'status' => new InfoField(
                            _t(self::class . '.STATUS', self::class . '.STATUS'),
                            _t(self::class . '.FAILED', self::class . '.FAILED'),
                        ),
                    ],
                );
            }
        }

        return $sections;
    }
}
