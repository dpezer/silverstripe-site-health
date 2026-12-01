<?php

namespace Dpws\SiteHealth\Check;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs checks, isolating failures so one broken check cannot take the whole screen down.
 */
class HealthRunner
{
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
    }

    /**
     * @param iterable<HealthCheck> $checks
     * @return CheckResult[] Most severe first, registration order kept within a status
     */
    public function run(iterable $checks): array
    {
        $results = [];
        foreach ($checks as $check) {
            $results[] = $this->runCheck($check);
        }

        // usort is stable since PHP 8.0
        usort(
            $results,
            static fn (CheckResult $a, CheckResult $b) => $a->status->severity() <=> $b->status->severity()
        );

        return $results;
    }

    public function runCheck(HealthCheck $check): CheckResult
    {
        try {
            return $check->run();
        } catch (Throwable $e) {
            $this->logger?->warning(
                sprintf('Site health check "%s" failed: %s', $check->getID(), $e->getMessage()),
                ['exception' => $e]
            );

            // The exception message is only logged: it may contain paths or credentials.
            return new CheckResult(
                check: $check->getID(),
                status: Status::Recommended,
                label: _t(
                    self::class . '.CHECK_FAILED',
                    self::class . '.CHECK_FAILED',
                    ['title' => $check->getTitle()]
                ),
                description: _t(self::class . '.CHECK_FAILED_DESCRIPTION', self::class . '.CHECK_FAILED_DESCRIPTION'),
            );
        }
    }
}
