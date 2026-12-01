<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\PhpExtensionsCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Core\Config\Config;

class PhpExtensionsCheckTest extends HealthTestCase
{
    private function createCheck(array $loaded): PhpExtensionsCheck
    {
        Config::modify()->set(PhpExtensionsCheck::class, 'required_extensions', ['intl', 'mbstring']);
        Config::modify()->set(PhpExtensionsCheck::class, 'recommended_extensions', ['gd|imagick', 'zip']);

        return new class ($loaded) extends PhpExtensionsCheck {
            public function __construct(private array $loaded)
            {
            }

            protected function isLoaded(string $extension): bool
            {
                return in_array($extension, $this->loaded, true);
            }
        };
    }

    public function testAllAvailableIsGood(): void
    {
        $result = $this->createCheck(['intl', 'mbstring', 'imagick', 'zip'])->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testMissingRecommendedIsRecommended(): void
    {
        $result = $this->createCheck(['intl', 'mbstring', 'gd'])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('zip', $result->description);
        $this->assertStringNotContainsString('gd', $result->description, 'gd satisfies the "gd|imagick" alternative');
    }

    public function testMissingRequiredIsCriticalAndListsEverythingMissing(): void
    {
        $result = $this->createCheck(['mbstring'])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('intl', $result->description);
        $this->assertStringContainsString('gd / imagick', $result->description);
        $this->assertStringContainsString('zip', $result->description);
    }
}
