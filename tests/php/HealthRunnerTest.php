<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\HealthRunner;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeCheck;
use Psr\Log\LoggerInterface;
use RuntimeException;

class HealthRunnerTest extends HealthTestCase
{
    public function testResultsAreOrderedBySeverityKeepingRegistrationOrderWithinAStatus(): void
    {
        $results = (new HealthRunner())->run([
            new FakeCheck('good_1', Status::Good),
            new FakeCheck('recommended_1', Status::Recommended),
            new FakeCheck('critical_1', Status::Critical),
            new FakeCheck('good_2', Status::Good),
            new FakeCheck('critical_2', Status::Critical),
        ]);

        $this->assertSame(
            ['critical_1', 'critical_2', 'recommended_1', 'good_1', 'good_2'],
            array_map(static fn ($result) => $result->check, $results)
        );
    }

    public function testThrowingCheckBecomesRecommendedResultAndIsLoggedWithoutLeakingTheMessage(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('broken'));

        $result = (new HealthRunner($logger))->runCheck(
            new FakeCheck('broken', Status::Good, new RuntimeException('secret-db-password'))
        );

        $this->assertSame('broken', $result->check);
        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringNotContainsString('secret-db-password', $result->label . $result->description);
    }

    public function testOneBrokenCheckDoesNotStopTheOthers(): void
    {
        $results = (new HealthRunner())->run([
            new FakeCheck('broken', Status::Good, new RuntimeException('nope')),
            new FakeCheck('fine', Status::Good),
        ]);

        $this->assertCount(2, $results);
    }
}
