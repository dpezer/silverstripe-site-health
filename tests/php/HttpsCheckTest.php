<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\HttpsCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class HttpsCheckTest extends HealthTestCase
{
    /**
     * @param array<string, string> $server Server variables the proxy may have set
     */
    private function createCheck(
        bool $https,
        string $environment,
        string $baseUrl = 'https://example.com/',
        array $server = []
    ): HttpsCheck {
        return new class ($https, $environment, $baseUrl, $server) extends HttpsCheck {
            public function __construct(
                private bool $https,
                private string $environment,
                private string $baseUrl,
                private array $server
            ) {
            }

            protected function isHttps(): bool
            {
                return $this->https;
            }

            protected function getBaseUrl(): string
            {
                return $this->baseUrl;
            }

            protected function getEnvironmentType(): string
            {
                return $this->environment;
            }

            protected function getServerVar(string $name): ?string
            {
                return $this->server[$name] ?? null;
            }
        };
    }

    public static function provideCases(): array
    {
        return [
            'HTTPS on a live site' => [true, 'live', 'https://example.com/', [], Status::Good],
            'HTTPS in dev' => [true, 'dev', 'https://example.local/', [], Status::Good],
            'HTTPS with a base URL that could not be determined' => [true, 'live', '', [], Status::Good],
            'HTTPS but the base URL is http' => [true, 'live', 'http://example.com/', [], Status::Recommended],
            'HTTPS but the base URL is HTTP in capitals' => [
                true,
                'live',
                'HTTP://example.com/',
                [],
                Status::Recommended,
            ],
            'plain HTTP on a live site' => [false, 'live', 'http://example.com/', [], Status::Critical],
            'plain HTTP on staging' => [false, 'test', 'http://staging.example.com/', [], Status::Recommended],
            'plain HTTP in development is fine' => [false, 'dev', 'http://example.local/', [], Status::Good],
            'proxy ends HTTPS but is not trusted' => [
                false,
                'live',
                'http://example.com/',
                ['HTTP_X_FORWARDED_PROTO' => 'https'],
                Status::Recommended,
            ],
            'proxy header in capitals' => [
                false,
                'live',
                'http://example.com/',
                ['HTTP_X_FORWARDED_PROTO' => 'HTTPS'],
                Status::Recommended,
            ],
            'proxy sets the SSL flag' => [
                false,
                'live',
                'http://example.com/',
                ['HTTP_X_FORWARDED_SSL' => 'on'],
                Status::Recommended,
            ],
            'proxy sets the front end flag' => [
                false,
                'live',
                'http://example.com/',
                ['HTTP_FRONT_END_HTTPS' => 'on'],
                Status::Recommended,
            ],
            'proxy says http' => [
                false,
                'live',
                'http://example.com/',
                ['HTTP_X_FORWARDED_PROTO' => 'http'],
                Status::Critical,
            ],
        ];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('provideCases')]
    public function testStatus(bool $https, string $environment, string $baseUrl, array $server, Status $expected): void
    {
        $this->assertSame($expected, $this->createCheck($https, $environment, $baseUrl, $server)->run()->status);
    }

    public function testTheDetailsExplainWhatToChange(): void
    {
        $proxy = $this->createCheck(false, 'live', 'http://example.com/', ['HTTP_X_FORWARDED_PROTO' => 'https'])->run();
        $this->assertStringContainsString('SS_TRUSTED_PROXY_IPS', implode(' ', $proxy->details));

        $mixed = $this->createCheck(true, 'live', 'http://example.com/')->run();
        $this->assertStringContainsString('SS_BASE_URL', implode(' ', $mixed->details));
    }
}
