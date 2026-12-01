<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\DevPackagesCheck;
use Dpws\SiteHealth\Check\Status;

class DevPackagesCheckTest extends HealthTestCase
{
    /**
     * @param string[] $packages
     */
    private function createCheck(array $packages, bool $live): DevPackagesCheck
    {
        return new class ($packages, $live) extends DevPackagesCheck {
            public function __construct(private array $packages, private bool $live)
            {
            }

            protected function getDevPackages(): array
            {
                return $this->packages;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }
        };
    }

    public function testNoDevelopmentPackagesIsGoodEverywhere(): void
    {
        $this->assertSame(Status::Good, $this->createCheck([], true)->run()->status);
        $this->assertSame(Status::Good, $this->createCheck([], false)->run()->status);
    }

    public function testDevelopmentPackagesOnALiveSiteAreRecommendedToRemove(): void
    {
        $result = $this->createCheck(['phpunit/phpunit', 'lekoala/silverstripe-debugbar'], true)->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertSame(['phpunit/phpunit', 'lekoala/silverstripe-debugbar'], array_map('trim', $result->details));
    }

    public function testDevelopmentPackagesElsewhereAreExpected(): void
    {
        $result = $this->createCheck(['phpunit/phpunit'], false)->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertCount(1, $result->details);
    }

    public function testLongListsAreSummarised(): void
    {
        $packages = [];
        for ($i = 1; $i <= 20; $i++) {
            $packages[] = sprintf('vendor/package-%02d', $i);
        }

        $result = $this->createCheck($packages, true)->run();

        $this->assertCount(16, $result->details, '15 listed plus the "and more" line');
        $this->assertStringContainsString('5', $result->details[15]);
    }

    public function testDevelopmentPackagesAreDetectedFromComposer(): void
    {
        $check = new class extends DevPackagesCheck {
            public function packages(): array
            {
                return $this->getDevPackages();
            }
        };

        $packages = $check->packages();
        $this->assertContains('phpunit/phpunit', $packages);
        $this->assertNotContains('silverstripe/framework', $packages);
    }
}
