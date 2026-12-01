<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthReport;
use Dpws\SiteHealth\Check\HealthScore;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class HealthScoreTest extends HealthTestCase
{
    /**
     * @return CheckResult[]
     */
    private function results(int $good, int $recommended, int $critical, string $prefix = 'c'): array
    {
        $results = [];
        $n = 0;
        foreach (
            [
            [$good, Status::Good],
            [$recommended, Status::Recommended],
            [$critical, Status::Critical],
            ] as [$count, $status]
        ) {
            for ($i = 0; $i < $count; $i++) {
                $results[] = new CheckResult($prefix . ++$n, $status, 'Label');
            }
        }

        return $results;
    }

    public static function provideScores(): array
    {
        // Same weights as WordPress: critical 1.5, recommended counts for half a failure
        return [
            'everything passes' => [10, 0, 0, 100, true],
            'nothing to judge' => [0, 0, 0, 100, true],
            'one recommendation in ten' => [9, 1, 0, 95, true],
            'two recommendations in thirteen' => [11, 2, 0, 92, true],
            'one critical outweighs several recommendations' => [8, 0, 1, 84, false],
            'a recommendation costs less than a critical issue' => [8, 1, 0, 94, true],
            'many recommendations drop below the healthy threshold' => [2, 8, 0, 60, false],
            'only critical issues' => [0, 0, 4, 0, false],
            'a single critical issue is never "good"' => [99, 0, 1, 98, false],
        ];
    }

    #[DataProvider('provideScores')]
    public function testScore(int $good, int $recommended, int $critical, int $expectedScore, bool $expectedGood): void
    {
        $score = HealthScore::fromResults($this->results($good, $recommended, $critical));

        $this->assertSame($expectedScore, $score->score);
        $this->assertSame($expectedGood, $score->isGood());
    }

    public function testCounts(): void
    {
        $score = HealthScore::fromResults($this->results(42, 5, 2));

        $this->assertSame(42, $score->good);
        $this->assertSame(5, $score->recommended);
        $this->assertSame(2, $score->critical);
        $this->assertSame(49, $score->total());
        $this->assertSame(7, $score->issues());
    }

    public function testReportGroupsByCategoryInTheConfiguredOrderAndKeepsTheOverallScore(): void
    {
        $results = [
            new CheckResult('php', Status::Good, 'a'),
            new CheckResult('env', Status::Critical, 'b'),
            new CheckResult('db', Status::Good, 'c'),
            new CheckResult('custom', Status::Recommended, 'd'),
            new CheckResult('orphan', Status::Good, 'e'),
        ];
        $report = HealthReport::create($results, [
            'php' => 'server',
            'env' => 'security',
            'db' => 'database',
            'custom' => 'billing',
        ]);

        $this->assertSame(['security', 'server', 'database', 'billing'], array_keys($report->categories));
        $this->assertSame(1, $report->categories['security']->critical);
        $this->assertSame(0, $report->categories['security']->score);
        $this->assertSame(100, $report->categories['server']->score);
        $this->assertSame(1, $report->categories['billing']->recommended);
        $this->assertSame(5, $report->overall->total(), 'a result without a category still counts overall');
    }

    public function testEmptyCategoriesAreNotListed(): void
    {
        $report = HealthReport::create([new CheckResult('a', Status::Good, 'x')], ['a' => 'files']);

        $this->assertSame(['files'], array_keys($report->categories));
    }
}
