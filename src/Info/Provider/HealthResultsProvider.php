<?php

namespace Dpws\SiteHealth\Info\Provider;

use Dpws\SiteHealth\Check\CheckRegistry;
use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\HealthReport;
use Dpws\SiteHealth\Check\HealthRunner;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Info\InfoField;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Injector\Injector;

/**
 * The outcome of the Status screen, so that an export holds the numbers and everything that was not green in one
 * place. Passed checks are counted but not listed.
 */
class HealthResultsProvider extends AbstractProvider
{
    public function getSections(): array
    {
        $checks = $this->getChecks();
        $report = HealthReport::create(
            $this->getResults($checks),
            array_map(static fn (HealthCheck $check) => $check->getCategory(), $checks)
        );
        $overall = $report->overall;

        $fields = [
            'score' => $this->field('score', $overall->score . ' / 100'),
            'checks_passed' => $this->field('checks_passed', $overall->good . ' / ' . $overall->total()),
            'critical' => $this->field('critical', $overall->critical),
            'warnings' => $this->field('warnings', $overall->recommended),
        ];

        foreach ($report->results as $result) {
            if ($result->status === Status::Good) {
                continue;
            }

            $title = isset($checks[$result->check]) ? $checks[$result->check]->getTitle() : $result->check;
            $fields['result_' . $result->check] = new InfoField(
                $title,
                strtoupper($result->status->value) . ': ' . $result->label
            );
        }

        return [$this->section('health', $fields)];
    }

    /**
     * @return array<string, HealthCheck>
     */
    protected function getChecks(): array
    {
        return CheckRegistry::singleton()->getChecks();
    }

    /**
     * @param array<string, HealthCheck> $checks
     * @return CheckResult[]
     */
    protected function getResults(array $checks): array
    {
        return (new HealthRunner(Injector::inst()->get(LoggerInterface::class)))->run($checks);
    }
}
