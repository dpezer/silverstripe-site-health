<?php

namespace Dpws\SiteHealth\Tests;

use DateTimeImmutable;
use Dpws\SiteHealth\Check\PhpVersionCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeReleaseData;
use PHPUnit\Framework\Attributes\DataProvider;

class PhpVersionCheckTest extends HealthTestCase
{
    private const CYCLES = [
        ['cycle' => '8.6', 'eol' => '2030-12-31', 'support' => '2028-12-31'],
        ['cycle' => '8.4', 'eol' => '2028-12-31', 'support' => '2026-12-31'],
        ['cycle' => '8.3', 'eol' => '2027-12-31', 'support' => '2025-12-31'],
        ['cycle' => '8.2', 'eol' => '2026-12-31', 'support' => '2024-12-31'],
        ['cycle' => '8.1', 'eol' => '2025-12-31', 'support' => '2023-12-31'],
    ];

    /**
     * @param string|null $framework Installed framework version; null means the support table is not consulted
     */
    private function createCheck(
        string $version,
        ?string $requirement,
        ?array $cycles = self::CYCLES,
        string $today = '2026-12-01',
        ?string $framework = null
    ): PhpVersionCheck {
        return new class ($version, $requirement, $cycles, $today, $framework) extends PhpVersionCheck {
            public function __construct(
                private string $version,
                private ?string $requirement,
                ?array $cycles,
                private string $todayDate,
                private ?string $framework
            ) {
                parent::__construct(new FakeReleaseData([], ['php' => $cycles]));
            }

            protected function getPhpVersion(): string
            {
                return $this->version;
            }

            protected function getPhpRequirement(string $package): ?string
            {
                return $this->requirement;
            }

            protected function getFrameworkVersion(string $package): ?string
            {
                return $this->framework;
            }

            protected function today(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->todayDate);
            }
        };
    }

    public static function provideStatuses(): array
    {
        return [
            'meets requirement and is supported for a long time' => ['8.3.30', '^8.3', '2026-12-01', Status::Good],
            'newer than required' => ['8.4.5', '^8.3', '2026-12-01', Status::Good],
            'does not meet the requirement' => ['8.2.20', '^8.3', '2026-12-01', Status::Critical],
            'meets requirement but end of life is near' => ['8.2.20', '^8.2', '2026-12-01', Status::Recommended],
            'meets requirement but already end of life' => ['8.1.5', '^8.1', '2026-12-01', Status::Critical],
            'on the last supported day' => ['8.2.20', '^8.2', '2026-12-31', Status::Recommended],
            'the day after end of life' => ['8.2.20', '^8.2', '2027-01-01', Status::Critical],
            'upper bound of the constraint is exceeded' => ['8.5.1', '>=8.3 <8.5', '2026-12-01', Status::Critical],
            'requirement could not be read' => ['8.3.30', null, '2026-12-01', Status::Good],
            'unparseable requirement is not held against the site' => [
                '8.3.30',
                'foo bar baz',
                '2026-12-01',
                Status::Good,
            ],
            // Silverstripe documentation: 6.0-6.1 support PHP 8.3-8.4, 6.2+ support 8.3-8.5
            '8.5 is fine for 6.3 (6.2+ entry applies)' => ['8.5.1', '^8.3', '2026-12-01', Status::Good, '6.3.12'],
            '8.5 is not supported by 6.1 although composer allows it' => [
                '8.5.1',
                '^8.3',
                '2026-12-01',
                Status::Recommended,
                '6.1.15',
            ],
            '8.4 is fine for 6.1' => ['8.4.5', '^8.3', '2026-12-01', Status::Good, '6.1.15'],
            '8.6 is not listed for 6.3 yet' => ['8.6.0', '^8.3', '2026-12-01', Status::Recommended, '6.3.12'],
            '8.3 is fine for 6.0' => ['8.3.30', '^8.3', '2026-12-01', Status::Good, '6.0.0'],
            'a framework older than any table entry is not judged' => [
                '8.5.1',
                '^8.3',
                '2026-12-01',
                Status::Good,
                '4.13.0',
            ],
            'end of life still wins over the support table' => [
                '8.1.5',
                '^8.1',
                '2026-12-01',
                Status::Critical,
                '5.1.0',
            ],
        ];
    }

    #[DataProvider('provideStatuses')]
    public function testStatus(
        string $version,
        ?string $requirement,
        string $today,
        Status $expected,
        ?string $framework = null
    ): void {
        $result = $this->createCheck($version, $requirement, self::CYCLES, $today, $framework)->run();

        $this->assertSame($expected, $result->status);
    }

    public function testSupportedBranchesAreListedInTheDetails(): void
    {
        $details = implode(
            "\n",
            $this->createCheck('8.4.5', '^8.3', self::CYCLES, '2026-12-01', '6.1.15')->run()->details
        );

        $this->assertStringContainsString('6.1', $details);
        $this->assertStringContainsString('8.3, 8.4', $details);
    }

    public function testWithoutSupportDataTheRequirementStillDecidesAndTheGapIsMentioned(): void
    {
        $good = $this->createCheck('8.3.30', '^8.3', null)->run();
        $this->assertSame(Status::Good, $good->status);
        $this->assertStringContainsString('endoflife.date', implode(' ', $good->details));

        $this->assertSame(Status::Critical, $this->createCheck('8.2.1', '^8.3', null)->run()->status);
    }

    public function testDetailsExplainTheVerdict(): void
    {
        $details = implode("\n", $this->createCheck('8.3.30', '^8.3')->run()->details);

        $this->assertStringContainsString('8.3.30', $details);
        $this->assertStringContainsString('^8.3', $details);
        $this->assertStringContainsString('2027-12-31', $details);
        $this->assertStringContainsString('8.6', $details, 'a newer branch exists');
    }

    public function testRequirementIsReadFromTheInstalledFramework(): void
    {
        $check = new class extends PhpVersionCheck {
            public function requirement(string $package): ?string
            {
                return $this->getPhpRequirement($package);
            }
        };

        $this->assertStringContainsString('8.', (string) $check->requirement('silverstripe/framework'));
        $this->assertNull($check->requirement('vendor/not-installed'));
    }
}
