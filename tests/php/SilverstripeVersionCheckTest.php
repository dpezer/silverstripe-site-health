<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\SilverstripeVersionCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeReleaseData;
use SilverStripe\Core\Config\Config;

class SilverstripeVersionCheckTest extends HealthTestCase
{
    private const LATEST = [
        'silverstripe/framework' => ['6.3.12', '6.3.11', '6.2.9', '5.4.2'],
        'silverstripe/cms' => ['6.3.1', '6.2.4', '5.4.1'],
    ];

    /**
     * @param array<string, string|null> $installed Version per package, null for "not installed"
     */
    private function createCheck(array $installed, ?array $latest = self::LATEST): SilverstripeVersionCheck
    {
        Config::modify()->set(
            SilverstripeVersionCheck::class,
            'packages',
            ['silverstripe/framework', 'silverstripe/cms']
        );

        return new class ($installed, $latest) extends SilverstripeVersionCheck {
            public function __construct(private array $installed, ?array $latest)
            {
                parent::__construct(new FakeReleaseData($latest));
            }

            protected function getInstalledVersion(string $package): ?string
            {
                return $this->installed[$package] ?? null;
            }
        };
    }

    public function testUpToDateWhenEveryPackageIsTheLatestRelease(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => '6.3.12', 'silverstripe/cms' => '6.3.1'], [
            'silverstripe/framework' => ['6.3.12', '6.3.11'],
            'silverstripe/cms' => ['6.3.1', '6.3.0'],
        ])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertCount(2, $result->details);
    }

    public function testPatchUpdateAvailable(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => '6.3.10', 'silverstripe/cms' => '6.3.1'])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('6.3.12', implode("\n", $result->details));
    }

    public function testMinorUpdateAvailable(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => '6.2.9', 'silverstripe/cms' => '6.2.4'])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('6.3.12', implode("\n", $result->details));
        $this->assertStringContainsString('6.3.1', implode("\n", $result->details));
    }

    public function testNewerMajorVersionIsRecommendedEvenWhenTheOldMajorIsAtItsLatestRelease(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => '5.4.2', 'silverstripe/cms' => '5.4.1'])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('6.3.12', implode("\n", $result->details));
    }

    public function testOneOutdatedPackageIsEnough(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => '6.3.12', 'silverstripe/cms' => '6.2.4'])->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testDevelopmentBranchCannotBeCompared(): void
    {
        $result = $this->createCheck(['silverstripe/framework' => 'dev-main', 'silverstripe/cms' => '6.3.1'])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('dev-main', implode("\n", $result->details));
    }

    public function testUnreachablePackagistIsReportedInsteadOfClaimingTheSiteIsUpToDate(): void
    {
        $result = $this->createCheck(
            ['silverstripe/framework' => '6.3.12', 'silverstripe/cms' => '6.3.1'],
            null
        )->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testPackagesThatAreNotInstalledAreSkipped(): void
    {
        $result = $this->createCheck(
            ['silverstripe/framework' => '6.3.12'],
            ['silverstripe/framework' => ['6.3.12']]
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertCount(1, $result->details);
    }

    public function testNothingInstalledCannotBeVerified(): void
    {
        $this->assertSame(Status::Recommended, $this->createCheck([])->run()->status);
    }

    public function testReadsTheRealInstalledVersionFromComposer(): void
    {
        $check = new class (
            new FakeReleaseData(['silverstripe/framework' => ['99.0.0']])
        ) extends SilverstripeVersionCheck {
            public function installed(string $package): ?string
            {
                return $this->getInstalledVersion($package);
            }
        };

        $this->assertMatchesRegularExpression(
            '/^v?\d+\.\d+\.\d+$/',
            (string) $check->installed('silverstripe/framework')
        );
        $this->assertNull($check->installed('vendor/not-installed'));
    }
}
