<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Info\Provider\HealthResultsProvider;
use Dpws\SiteHealth\Tests\Fake\FakeCheck;

class HealthResultsProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    /**
     * @param array<string, Status> $statuses Status per check ID
     */
    private function createProvider(array $statuses): HealthResultsProvider
    {
        return new class ($statuses) extends HealthResultsProvider {
            public function __construct(private array $statuses)
            {
            }

            protected function getChecks(): array
            {
                $checks = [];
                foreach ($this->statuses as $id => $status) {
                    $checks[$id] = new FakeCheck($id, $status);
                }

                return $checks;
            }

            protected function getResults(array $checks): array
            {
                return array_map(
                    static fn (HealthCheck $check) => $check->run(),
                    array_values($checks)
                );
            }
        };
    }

    public function testItSummarisesTheScoreAndListsOnlyWhatIsNotGreen(): void
    {
        $sections = $this->createProvider([
            'ok_one' => Status::Good,
            'ok_two' => Status::Good,
            'warn' => Status::Recommended,
            'bad' => Status::Critical,
        ])->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('2 / 4', $fields['health.checks_passed']->value);
        $this->assertSame(1, $fields['health.critical']->value);
        $this->assertSame(1, $fields['health.warnings']->value);
        $this->assertSame('CRITICAL: Label bad', $fields['health.result_bad']->value);
        $this->assertSame('RECOMMENDED: Label warn', $fields['health.result_warn']->value);
        $this->assertArrayNotHasKey('health.result_ok_one', $fields, 'passed checks are counted, not listed');
    }

    public function testTheListedResultsUseTheTitleOfTheCheck(): void
    {
        $fields = $this->fieldsOf($this->createProvider(['bad' => Status::Critical])->getSections());

        $this->assertSame('Fake bad', $fields['health.result_bad']->label);
    }

    public function testAHealthySiteHasNoResultLines(): void
    {
        $fields = $this->fieldsOf($this->createProvider(['a' => Status::Good, 'b' => Status::Good])->getSections());

        $this->assertSame('100 / 100', $fields['health.score']->value);
        $this->assertCount(4, $fields);
    }
}
