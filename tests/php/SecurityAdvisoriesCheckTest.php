<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\SecurityAdvisoriesCheck;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Tests\Fake\FakeReleaseData;
use SilverStripe\Core\Config\Config;

class SecurityAdvisoriesCheckTest extends HealthTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function advisory(
        string $id,
        string $affected,
        string $title = 'Something is wrong',
        ?string $cve = null,
        ?string $link = 'https://example.com/advisory'
    ): array {
        return [
            'advisoryId' => $id,
            'title' => $title,
            'link' => $link,
            'cve' => $cve,
            'affectedVersions' => $affected,
            'severity' => null,
        ];
    }

    /**
     * @param array<string, string> $installed Package => Composer's normalised version
     * @param array<string, array<int, array<string, mixed>>|null> $advisories
     */
    private function createCheck(array $installed, array $advisories): SecurityAdvisoriesCheck
    {
        Config::modify()->set(SecurityAdvisoriesCheck::class, 'ignored_advisories', []);
        Config::modify()->set(SecurityAdvisoriesCheck::class, 'ignored_packages', []);

        return new class ($installed, $advisories) extends SecurityAdvisoriesCheck {
            public function __construct(private array $installed, array $advisories)
            {
                parent::__construct(new FakeReleaseData([], [], $advisories));
            }

            protected function getInstalledPackages(): array
            {
                return $this->installed;
            }
        };
    }

    public function testNoAdvisoriesIsGood(): void
    {
        $result = $this->createCheck(
            ['a/one' => '1.0.0.0', 'b/two' => '2.0.0.0'],
            ['a/one' => [], 'b/two' => []]
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('2', implode("\n", $result->details), 'number of packages checked');
    }

    public function testAnAdvisoryThatCoversTheInstalledVersionIsCritical(): void
    {
        $result = $this->createCheck(
            ['a/one' => '6.1.15.0'],
            ['a/one' => [$this->advisory(
                'PKSA-1',
                '<4.13.45|>=5.0.0,<5.0.24|>=6.0.0,<6.1.17|>=6.2.0,<6.2.15',
                'Login bypass',
                'CVE-2026-1'
            )]]
        )->run();

        $this->assertSame(Status::Critical, $result->status);
        $details = implode("\n", $result->details);
        $this->assertStringContainsString('a/one 6.1.15: Login bypass (CVE-2026-1)', $details);
        $this->assertSame('https://example.com/advisory', $result->actions[0]['url']);
    }

    public function testAnAdvisoryThatWasAlreadyFixedInTheInstalledVersionIsNotReported(): void
    {
        $result = $this->createCheck(
            ['a/one' => '6.3.12.0'],
            ['a/one' => [$this->advisory('PKSA-1', '<4.13.45|>=6.0.0,<6.1.17|>=6.3.0,<6.3.10')]]
        )->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testBoundariesOfTheRangeAreRespected(): void
    {
        $advisories = ['a/one' => [$this->advisory('PKSA-1', '>=2.0.0,<2.5.0')]];

        $this->assertSame(
            Status::Critical,
            $this->createCheck(['a/one' => '2.0.0.0'], $advisories)->run()->status,
            'lower bound is inclusive'
        );
        $this->assertSame(
            Status::Good,
            $this->createCheck(['a/one' => '2.5.0.0'], $advisories)->run()->status,
            'upper bound is exclusive'
        );
        $this->assertSame(Status::Good, $this->createCheck(['a/one' => '1.9.9.0'], $advisories)->run()->status);
    }

    public function testEveryAffectingAdvisoryIsListed(): void
    {
        $result = $this->createCheck(
            ['a/one' => '1.0.0.0', 'b/two' => '1.0.0.0'],
            [
                'a/one' => [
                    $this->advisory('PKSA-1', '<2.0.0', 'First'),
                    $this->advisory('PKSA-2', '<2.0.0', 'Second'),
                    $this->advisory('PKSA-3', '>=3.0.0', 'Unrelated'),
                ],
                'b/two' => [$this->advisory('PKSA-4', '<1.1.0', 'Third')],
            ]
        )->run();

        $details = implode("\n", $result->details);
        $this->assertStringContainsString('First', $details);
        $this->assertStringContainsString('Second', $details);
        $this->assertStringContainsString('Third', $details);
        $this->assertStringNotContainsString('Unrelated', $details);
        $this->assertStringContainsString('(3)', $result->label);
    }

    public function testIgnoredAdvisoriesAndPackagesAreLeftOut(): void
    {
        $check = $this->createCheck(
            ['a/one' => '1.0.0.0', 'b/two' => '1.0.0.0'],
            [
                'a/one' => [$this->advisory('PKSA-1', '<2.0.0', 'Known', 'CVE-2026-9')],
                'b/two' => [$this->advisory('PKSA-2', '<2.0.0')],
            ]
        );

        Config::modify()->set(SecurityAdvisoriesCheck::class, 'ignored_advisories', ['CVE-2026-9']);
        Config::modify()->set(SecurityAdvisoriesCheck::class, 'ignored_packages', ['b/two']);

        $this->assertSame(Status::Good, $check->run()->status);
    }

    public function testDevelopmentVersionsCannotBeMatchedAndAreListed(): void
    {
        $result = $this->createCheck(
            ['a/one' => 'dev-main', 'b/two' => '1.0.0.0'],
            ['a/one' => [$this->advisory('PKSA-1', '<9.0.0')], 'b/two' => []]
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('a/one', implode("\n", $result->details));
    }

    public function testNothingLookedUpIsReportedInsteadOfClaimingThereAreNoVulnerabilities(): void
    {
        $result = $this->createCheck(['a/one' => '1.0.0.0', 'b/two' => '1.0.0.0'], [])->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testPartialLookupStillReportsWhatWasFound(): void
    {
        $result = $this->createCheck(
            ['a/one' => '1.0.0.0', 'b/two' => '1.0.0.0'],
            ['a/one' => [$this->advisory('PKSA-1', '<2.0.0')]]
        )->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('1', implode("\n", $result->details));
    }

    public function testOnlyHttpsLinksBecomeActionsBecauseTheUrlComesFromAnExternalDatabase(): void
    {
        $result = $this->createCheck(
            ['a/one' => '1.0.0.0'],
            ['a/one' => [
                $this->advisory('PKSA-1', '<2.0.0', 'Good link', null, 'https://example.com/ok'),
                $this->advisory('PKSA-2', '<2.0.0', 'Script link', null, 'javascript:alert(1)'),
                $this->advisory('PKSA-3', '<2.0.0', 'Plain http', null, 'http://example.com/insecure'),
                $this->advisory('PKSA-4', '<2.0.0', 'No link', null, null),
            ]]
        )->run();

        $this->assertSame(['https://example.com/ok'], array_column($result->actions, 'url'));
    }

    public function testAnUnparseableRangeIsNotTreatedAsAMatch(): void
    {
        $result = $this->createCheck(
            ['a/one' => '1.0.0.0'],
            ['a/one' => [$this->advisory('PKSA-1', 'this is not a range')]]
        )->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testLongListsAreSummarised(): void
    {
        $advisories = [];
        for ($i = 1; $i <= 20; $i++) {
            $advisories[] = $this->advisory("PKSA-$i", '<2.0.0', "Problem $i");
        }

        $result = $this->createCheck(['a/one' => '1.0.0.0'], ['a/one' => $advisories])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertLessThanOrEqual(5, count($result->actions));
        $this->assertStringContainsString('5', implode("\n", $result->details), 'and 5 more');
    }

    public function testInstalledPackagesComeFromComposerWithoutRootOrDevelopmentOnlyPackages(): void
    {
        $check = new class extends SecurityAdvisoriesCheck {
            public function installed(): array
            {
                return $this->getInstalledPackages();
            }
        };

        $installed = $check->installed();
        $this->assertArrayHasKey('silverstripe/framework', $installed);
        $this->assertArrayNotHasKey('dpezer/silverstripe-site-health', $installed, 'the root package is not audited');
        $this->assertArrayNotHasKey(
            'phpunit/phpunit',
            $installed,
            'require-dev packages are not part of the running site'
        );
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+\.\d+/', $installed['silverstripe/framework']);
    }
}
