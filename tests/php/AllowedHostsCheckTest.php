<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\AllowedHostsCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Control\Middleware\AllowedHostsMiddleware;
use SilverStripe\Core\Injector\Injector;

class AllowedHostsCheckTest extends HealthTestCase
{
    /**
     * @param string[] $hosts
     */
    private function createCheck(
        array $hosts,
        bool $live,
        string $baseUrl = 'https://www.example.com/'
    ): AllowedHostsCheck {
        return new class ($hosts, $live, $baseUrl) extends AllowedHostsCheck {
            public function __construct(private array $hosts, private bool $live, private string $baseUrl)
            {
            }

            protected function getAllowedHosts(): array
            {
                return $this->hosts;
            }

            protected function getBaseUrl(): string
            {
                return $this->baseUrl;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }
        };
    }

    public static function provideCases(): array
    {
        return [
            'not set on a live site is critical' => [[], true, 'https://www.example.com/', Status::Critical],
            'not set in development only warns' => [[], false, 'https://www.example.com/', Status::Recommended],
            'wildcard on a live site gives no protection' => [
                ['*'],
                true,
                'https://www.example.com/',
                Status::Recommended,
            ],
            'wildcard in development is fine' => [['*'], false, 'https://www.example.com/', Status::Good],
            'the site host is listed' => [['www.example.com'], true, 'https://www.example.com/', Status::Good],
            'several hosts' => [['example.com', 'www.example.com'], true, 'https://www.example.com/', Status::Good],
            'a trailing comma leaves a harmless empty entry' => [
                ['www.example.com', ''],
                true,
                'https://www.example.com/',
                Status::Good,
            ],
            'only empty entries reject every request' => [[''], true, 'https://www.example.com/', Status::Critical],
            'only entries that cannot match' => [['*.example.com'], true, 'https://www.example.com/', Status::Critical],
            'one useful and one useless entry' => [
                ['www.example.com', '*.example.com'],
                true,
                'https://www.example.com/',
                Status::Recommended,
            ],
            'scheme in an entry' => [
                ['www.example.com', 'https://example.com'],
                true,
                'https://www.example.com/',
                Status::Recommended,
            ],
            'path in an entry' => [
                ['www.example.com', 'example.com/en'],
                true,
                'https://www.example.com/',
                Status::Recommended,
            ],
            'capital letters never match a browser Host header' => [
                ['www.example.com', 'Example.com'],
                true,
                'https://www.example.com/',
                Status::Recommended,
            ],
            'the base URL host is missing' => [['example.com'], true, 'https://www.example.com/', Status::Recommended],
            'the base URL has a port that is not in the list' => [
                ['example.local'],
                false,
                'https://example.local:8443/',
                Status::Recommended,
            ],
            'the port is part of the entry' => [
                ['example.local:8443'],
                false,
                'https://example.local:8443/',
                Status::Good,
            ],
            'the default https port is not part of the Host header' => [
                ['example.local'],
                false,
                'https://example.local:443/',
                Status::Good,
            ],
            'the default http port is not part of the Host header' => [
                ['example.local'],
                false,
                'http://example.local:80/',
                Status::Good,
            ],
            'host name in capitals in the base URL' => [['example.com'], true, 'https://EXAMPLE.com/', Status::Good],
            'no base URL to compare' => [['example.com'], true, '', Status::Good],
        ];
    }

    /**
     * @param string[] $hosts
     */
    #[DataProvider('provideCases')]
    public function testStatus(array $hosts, bool $live, string $baseUrl, Status $expected): void
    {
        $this->assertSame($expected, $this->createCheck($hosts, $live, $baseUrl)->run()->status);
    }

    public function testTheDetailsNameTheEntriesThatCannotMatch(): void
    {
        $result = $this->createCheck(['www.example.com', '*.example.com', 'Example.org'], true)->run();

        $details = implode("\n", $result->details);
        $this->assertStringContainsString('*.example.com', $details);
        $this->assertStringContainsString('Example.org', $details);
        $this->assertStringContainsString('Allowed hosts: www.example.com, *.example.com, Example.org', $details);
    }

    public function testTheMissingBaseUrlHostIsNamedWithItsPort(): void
    {
        $result = $this->createCheck(['example.local'], false, 'https://example.local:8443/')->run();

        $this->assertStringContainsString('example.local:8443', implode("\n", $result->details));
    }

    public function testNotSettingItTellsWhatToDo(): void
    {
        $result = $this->createCheck([], true)->run();

        $this->assertStringContainsString('SS_ALLOWED_HOSTS', $result->label);
        $this->assertStringContainsString('.env', implode("\n", $result->details));
    }

    public function testTheWildcardIsExplainedNotTreatedAsMissing(): void
    {
        $result = $this->createCheck(['*'], true)->run();

        $details = implode(' ', $result->details);
        $this->assertStringContainsString('replace *', $details);
        $this->assertStringNotContainsString('Set SS_ALLOWED_HOSTS in the .env', $details);
    }

    public function testTheListIsReadFromTheMiddlewareTheFrameworkUses(): void
    {
        $check = new class extends AllowedHostsCheck {
            public function hosts(): array
            {
                return $this->getAllowedHosts();
            }
        };

        Injector::inst()->get(AllowedHostsMiddleware::class, true)->setAllowedHosts(null);
        $this->assertSame([], $check->hosts());

        Injector::inst()->get(AllowedHostsMiddleware::class, true)->setAllowedHosts('example.com, www.example.com');
        $this->assertSame(
            ['example.com', 'www.example.com'],
            $check->hosts(),
            'a comma separated list is split the way the framework splits it'
        );
    }
}
