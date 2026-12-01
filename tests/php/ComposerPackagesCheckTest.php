<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\ComposerPackagesCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeReleaseData;
use SilverStripe\Core\Config\Config;

class ComposerPackagesCheckTest extends HealthTestCase
{
    /**
     * @param array<string, string> $installed Required packages and their installed versions
     * @param array<string, string[]|null> $latest Stable versions per package as Packagist reports them
     */
    private function createCheck(array $installed, array $latest, ?array $requirements = null): ComposerPackagesCheck
    {
        Config::modify()->set(ComposerPackagesCheck::class, 'ignored_packages', []);

        return new class ($installed, $latest, $requirements ?? array_keys($installed)) extends ComposerPackagesCheck {
            public function __construct(private array $installed, array $latest, private ?array $requirements)
            {
                parent::__construct(new FakeReleaseData($latest));
            }

            protected function getDirectRequirements(): ?array
            {
                return $this->requirements;
            }

            protected function getInstalledVersion(string $package): ?string
            {
                return $this->installed[$package] ?? null;
            }
        };
    }

    public function testEverythingCurrentIsGood(): void
    {
        $result = $this->createCheck(
            ['a/one' => '3.1.2', 'b/two' => '1.0.0'],
            ['a/one' => ['3.1.2', '3.1.1'], 'b/two' => ['1.0.0']]
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('2', implode("\n", $result->details));
    }

    public function testNewerReleaseInTheSameMajorIsAnUpdate(): void
    {
        $result = $this->createCheck(
            ['a/one' => '3.1.2', 'b/two' => '1.0.0'],
            ['a/one' => ['3.4.0', '3.1.2', '4.0.0'], 'b/two' => ['1.0.0']]
        )->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('a/one 3.1.2 can be updated to 3.4.0', implode("\n", $result->details));
    }

    public function testNewMajorAloneIsInformationOnly(): void
    {
        $result = $this->createCheck(['a/one' => '3.1.2'], ['a/one' => ['3.1.2', '4.0.0']])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('4.0.0', implode("\n", $result->details));
    }

    public function testTwoPartVersionsAreComparedLikeAnyOtherRelease(): void
    {
        $current = $this->createCheck(['a/one' => 'v1.6'], ['a/one' => ['1.6.0', '1.5.0']])->run();
        $this->assertSame(Status::Good, $current->status);
        $this->assertStringNotContainsString('Not compared', implode("\n", $current->details));

        $outdated = $this->createCheck(['a/one' => 'v1.6'], ['a/one' => ['1.7.0', '1.6.0']])->run();
        $this->assertSame(Status::Recommended, $outdated->status);
    }

    public function testDevelopmentVersionsAreListedButNotCompared(): void
    {
        $result = $this->createCheck(['a/one' => 'dev-ss6', 'b/two' => '1.0.0'], ['b/two' => ['1.0.0']])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('a/one dev-ss6', implode("\n", $result->details));
    }

    public function testPackagesPackagistDoesNotKnowAreListedWithoutFailingTheCheck(): void
    {
        $result = $this->createCheck(
            ['a/one' => '3.1.2', 'private/pkg' => '1.0.0'],
            ['a/one' => ['3.1.2'], 'private/pkg' => null]
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('private/pkg', implode("\n", $result->details));
    }

    public function testNothingLookedUpAtAllIsReportedInsteadOfClaimingEverythingIsFine(): void
    {
        $result = $this->createCheck(['a/one' => '3.1.2', 'b/two' => '1.0.0'], [])->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testIgnoredPackagesAreLeftOut(): void
    {
        $check = $this->createCheck(['a/one' => '3.1.2'], ['a/one' => ['3.4.0']]);
        Config::modify()->set(ComposerPackagesCheck::class, 'ignored_packages', ['a/one']);

        $this->assertSame(Status::Good, $check->run()->status);
    }

    public function testRequirementsThatAreNotInstalledAreSkipped(): void
    {
        $result = $this->createCheck(['a/one' => '3.1.2'], ['a/one' => ['3.1.2']], ['a/one', 'replaced/pkg'])->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testUnreadableComposerJsonCannotBeVerified(): void
    {
        $check = new class extends ComposerPackagesCheck {
            protected function getDirectRequirements(): ?array
            {
                return null;
            }
        };

        $this->assertSame(Status::Recommended, $check->run()->status);
    }

    public function testDirectRequirementsComeFromComposerJsonWithoutPlatformPackages(): void
    {
        $check = new class extends ComposerPackagesCheck {
            public function requirements(): ?array
            {
                return $this->getDirectRequirements();
            }
        };

        $requirements = $check->requirements();
        $this->assertContains('silverstripe/framework', $requirements);
        $this->assertNotContains('php', $requirements);
    }
}
