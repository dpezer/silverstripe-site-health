<?php

namespace Dpws\SiteHealth\Tests;

use DateTimeImmutable;
use Dpws\SiteHealth\Check\DatabaseVersionCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeReleaseData;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * These tests never open a database connection: the server info is injected.
 */
class DatabaseVersionCheckTest extends HealthTestCase
{
    private const MYSQL = [
        ['cycle' => '9.7', 'eol' => '2034-04-30', 'support' => '2031-04-30'],
        ['cycle' => '8.4', 'eol' => '2032-04-30', 'support' => '2029-04-30'],
        ['cycle' => '8.0', 'eol' => '2026-04-30', 'support' => '2026-04-30'],
        ['cycle' => '5.7', 'eol' => '2023-10-31', 'support' => '2023-10-31'],
    ];

    private const MARIADB = [
        ['cycle' => '10.11', 'eol' => '2028-02-16', 'support' => false],
        ['cycle' => '10.1', 'eol' => '2020-10-17', 'support' => false],
    ];

    private const POSTGRESQL = [
        ['cycle' => '16', 'eol' => '2028-11-09', 'support' => false],
        ['cycle' => '1', 'eol' => '2000-01-01', 'support' => false],
    ];

    /**
     * @param array{server: string, version: string}|null $server What the connection reports, null for "no connection"
     */
    private function createCheck(?array $server, array $cycles = [], string $today = '2026-12-01'): DatabaseVersionCheck
    {
        return new class ($server, $cycles, $today) extends DatabaseVersionCheck {
            public function __construct(private ?array $server, array $cycles, private string $todayDate)
            {
                parent::__construct(new FakeReleaseData([], $cycles));
            }

            protected function getServerInfo(): ?array
            {
                return $this->server;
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
            'current MySQL' => ['mysql', '8.4.0', Status::Good, '2026-12-01'],
            'MySQL 8.0 is the minimum but already past its end of life' => [
                'mysql',
                '8.0.36-0ubuntu0.22.04.1',
                Status::Recommended,
                '2026-12-01',
            ],
            'MySQL 8.0 shortly before end of life' => ['mysql', '8.0.36', Status::Recommended, '2026-04-01'],
            'MySQL 8.0 long before end of life' => ['mysql', '8.0.36', Status::Good, '2025-10-01'],
            'MySQL below the Silverstripe minimum' => ['mysql', '5.7.44', Status::Critical, '2026-12-01'],
            'MySQL below the minimum is critical even without lifecycle data' => [
                'mysql',
                '5.7.44',
                Status::Critical,
                '2026-12-01',
                [],
            ],
            'MariaDB behind mysqli prefix, no minimum in the docs' => [
                'mysql',
                '5.5.5-10.11.6-MariaDB-log',
                Status::Good,
                '2026-12-01',
            ],
            'PostgreSQL picks its cycle by major version' => [
                'postgresql',
                'PostgreSQL 16.2 on x86_64-pc-linux-gnu',
                Status::Good,
                '2026-12-01',
            ],
            'SQLite has no lifecycle data to look up' => ['sqlite', '3.45.1', Status::Good, '2026-12-01'],
            'version cannot be read' => ['mysql', 'unknown', Status::Recommended, '2026-12-01'],
        ];
    }

    #[DataProvider('provideStatuses')]
    public function testStatus(
        string $server,
        string $reported,
        Status $expected,
        string $today,
        ?array $cycles = null
    ): void {
        $result = $this->createCheck(
            ['server' => $server, 'version' => $reported],
            $cycles ?? ['mysql' => self::MYSQL, 'mariadb' => self::MARIADB, 'postgresql' => self::POSTGRESQL],
            $today
        )->run();

        $this->assertSame($expected, $result->status);
    }

    public function testNoDatabaseConnectionCannotBeVerified(): void
    {
        $this->assertSame(Status::Recommended, $this->createCheck(null)->run()->status);
    }

    public function testMissingLifecycleDataDoesNotHideTheVerdictButIsMentioned(): void
    {
        $result = $this->createCheck(['server' => 'mysql', 'version' => '8.4.0'], [])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('endoflife.date', implode(' ', $result->details));
    }

    public function testDetailsNameTheProductVersionAndRequirement(): void
    {
        $result = $this->createCheck(['server' => 'mysql', 'version' => '8.4.0'], ['mysql' => self::MYSQL])->run();
        $details = implode("\n", $result->details);

        $this->assertStringContainsString('MySQL 8.4.0', $details);
        $this->assertStringContainsString('8.0.0', $details);
        $this->assertStringContainsString('2032-04-30', $details);
    }

    public function testTheLongestMatchingCycleWins(): void
    {
        // "10.1" must not be mistaken for "10.11" and vice versa
        $result = $this->createCheck(
            ['server' => 'mysql', 'version' => '10.1.48-MariaDB'],
            ['mariadb' => self::MARIADB]
        )->run();

        $this->assertSame(Status::Recommended, $result->status, 'MariaDB 10.1 is end of life');
    }

    public static function provideReportedVersions(): array
    {
        return [
            ['mysql', '8.0.36', 'mysql', '8.0.36'],
            ['mysql', '8.0.36-0ubuntu0.22.04.1', 'mysql', '8.0.36'],
            ['mysql', '8.4.0', 'mysql', '8.4.0'],
            ['mysql', '5.5.5-10.11.6-MariaDB-log', 'mariadb', '10.11.6'],
            ['mysql', '10.6.16-MariaDB', 'mariadb', '10.6.16'],
            ['postgresql', 'PostgreSQL 16.2 on x86_64-pc-linux-gnu', 'postgresql', '16.2.0'],
            ['postgresql', '16.2', 'postgresql', '16.2.0'],
            ['SQLite3', '3.45.1', 'sqlite3', '3.45.1'],
            ['mysql', 'garbage', 'mysql', null],
            ['mysql', '', 'mysql', null],
        ];
    }

    #[DataProvider('provideReportedVersions')]
    public function testParseServer(string $server, string $reported, string $product, ?string $version): void
    {
        $this->assertSame(
            ['product' => $product, 'version' => $version],
            DatabaseVersionCheck::parseServer($server, $reported)
        );
    }
}
