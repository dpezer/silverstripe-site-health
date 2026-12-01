<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\EnvironmentTypeCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class EnvironmentTypeCheckTest extends HealthTestCase
{
    public static function provideStatuses(): array
    {
        return [
            'live is good' => ['live', 'www.example.com', Status::Good],
            'test only nudges' => ['test', 'staging.example.com', Status::Recommended],
            'dev on a developer machine only nudges' => ['dev', 'mysite.local', Status::Recommended],
            'dev on localhost only nudges' => ['dev', 'localhost', Status::Recommended],
            'dev on a public host is critical' => ['dev', 'www.example.com', Status::Critical],
        ];
    }

    #[DataProvider('provideStatuses')]
    public function testStatus(string $type, string $host, Status $expected): void
    {
        $check = new class ($type, $host) extends EnvironmentTypeCheck {
            public function __construct(private string $type, private string $host)
            {
            }

            protected function getEnvironmentType(): string
            {
                return $this->type;
            }

            protected function getHostName(): string
            {
                return $this->host;
            }
        };

        $this->assertSame($expected, $check->run()->status);
    }

    public function testTheDescriptionMatchesTheMode(): void
    {
        $create = static fn (string $type, string $host) => new class ($type, $host) extends EnvironmentTypeCheck {
            public function __construct(private string $type, private string $host)
            {
            }

            protected function getEnvironmentType(): string
            {
                return $this->type;
            }

            protected function getHostName(): string
            {
                return $this->host;
            }
        };

        $test = $create('test', 'staging.example.com')->run();
        $this->assertStringContainsString('staging', $test->description);
        $this->assertStringNotContainsString(
            'dev mode',
            $test->description,
            'test mode does not show errors or open the dev tools'
        );
        $this->assertStringContainsString('test mode', $test->label);

        $dev = $create('dev', 'mysite.local')->run();
        $this->assertStringContainsString('In dev mode errors are shown', $dev->description);
        $this->assertStringContainsString('dev mode', $dev->label);
    }

    public static function provideHosts(): array
    {
        return [
            ['localhost', true],
            ['LOCALHOST', true],
            ['mysite.local', true],
            ['mysite.test', true],
            ['127.0.0.1', true],
            ['192.168.1.20', true],
            ['::1', true],
            ['8.8.8.8', false],
            ['example.com', false],
            ['notlocal.com', false],
            ['mylocal', false],
        ];
    }

    #[DataProvider('provideHosts')]
    public function testIsLocalHost(string $host, bool $expected): void
    {
        $this->assertSame($expected, (new EnvironmentTypeCheck())->isLocalHost($host));
    }
}
