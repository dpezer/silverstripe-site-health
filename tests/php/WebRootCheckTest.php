<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Check\WebRootCheck;

class WebRootCheckTest extends HealthTestCase
{
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    private function createCheck(?string $documentRoot, string $public): WebRootCheck
    {
        return new class ($documentRoot, $public) extends WebRootCheck {
            public function __construct(private ?string $documentRoot, private string $public)
            {
            }

            protected function getDocumentRoot(): ?string
            {
                return $this->documentRoot;
            }

            protected function getPublicPath(): string
            {
                return $this->public;
            }
        };
    }

    /**
     * @return array{0: string, 1: string} Project folder and its public/ folder
     */
    private function createProject(): array
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php', '.env', 'composer.json', 'vendor/autoload.php');

        return [$project, $project . '/public'];
    }

    public function testDocumentRootIsPublic(): void
    {
        [, $public] = $this->createProject();

        $this->assertSame(Status::Good, $this->createCheck($public, $public)->run()->status);
        $this->assertSame(Status::Good, $this->createCheck($public . '/', $public)->run()->status, 'trailing slash');
    }

    public function testASymlinkedDocumentRootPointingAtPublicIsStillPublic(): void
    {
        [, $public] = $this->createProject();
        $links = $this->makeTemporaryDirectory();
        symlink($public, $links . '/current');

        $this->assertSame(Status::Good, $this->createCheck($links . '/current', $public)->run()->status);
    }

    public function testDocumentRootBeingTheProjectFolderExposesEverything(): void
    {
        [$project, $public] = $this->createProject();

        $result = $this->createCheck($project, $public)->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(2, $result->details);
    }

    public function testDocumentRootAboveTheProjectFolderExposesEverything(): void
    {
        [$project, $public] = $this->createProject();

        $this->assertSame(Status::Critical, $this->createCheck(dirname($project), $public)->run()->status);
    }

    public function testAnUnrelatedDocumentRootIsOnlyRecommended(): void
    {
        [, $public] = $this->createProject();
        $other = $this->makeTemporaryDirectory();

        $this->assertSame(Status::Recommended, $this->createCheck($other, $public)->run()->status);
    }

    public function testAFolderThatMerelyStartsWithTheSameTextIsNotAnAncestor(): void
    {
        $base = $this->makeTemporaryDirectory();
        $this->createPaths($base, 'site/public/index.php', 'sit/index.php');

        $result = $this->createCheck($base . '/sit', $base . '/site/public')->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testWithoutADocumentRootNothingCanBeJudged(): void
    {
        [, $public] = $this->createProject();

        $this->assertSame(Status::Recommended, $this->createCheck(null, $public)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('', $public)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('/does/not/exist', $public)->run()->status);
    }
}
