<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\ResourcesDirectoryCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class ResourcesDirectoryCheckTest extends HealthTestCase
{
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    public static function provideCases(): array
    {
        return [
            'default folder only' => ['_resources', ['_resources/'], Status::Good],
            'default folder with a bit of content' => ['_resources', ['_resources/vendor/a/b.js'], Status::Good],
            'configured folder is missing' => ['_resources', [], Status::Critical],
            'only the old folder exists while _resources is configured' => [
                '_resources',
                ['resources/'],
                Status::Critical,
            ],
            'both exist, _resources configured' => ['_resources', ['_resources/', 'resources/'], Status::Recommended],
            'old name configured and in use' => ['resources', ['resources/'], Status::Recommended],
            'old name configured, new folder left over' => [
                'resources',
                ['resources/', '_resources/'],
                Status::Recommended,
            ],
            'custom name in use' => ['modules', ['modules/'], Status::Recommended],
            'custom name configured but missing' => ['modules', ['_resources/'], Status::Critical],
        ];
    }

    /**
     * @param string[] $paths
     */
    #[DataProvider('provideCases')]
    public function testStatus(string $configured, array $paths, Status $expected): void
    {
        $public = $this->makeTemporaryDirectory();
        $this->createPaths($public, ...$paths);

        $check = new class ($configured, $public) extends ResourcesDirectoryCheck {
            public function __construct(private string $configured, private string $public)
            {
            }

            protected function getConfiguredDirectory(): string
            {
                return $this->configured;
            }

            protected function getPublicPath(): string
            {
                return $this->public;
            }
        };

        $this->assertSame($expected, $check->run()->status);
    }

    public function testDetailsNameTheFoldersInvolved(): void
    {
        $public = $this->makeTemporaryDirectory();
        $this->createPaths($public, '_resources/', 'resources/');

        $check = new class ($public) extends ResourcesDirectoryCheck {
            public function __construct(private string $public)
            {
            }

            protected function getConfiguredDirectory(): string
            {
                return '_resources';
            }

            protected function getPublicPath(): string
            {
                return $this->public;
            }
        };

        $result = $check->run();
        $this->assertStringContainsString('resources', $result->label);
        $this->assertStringContainsString('public/resources', implode("\n", $result->details));
    }

    public function testTheRealConfigurationIsReadFromTheFrameworkConstants(): void
    {
        $check = new class extends ResourcesDirectoryCheck {
            public function configured(): string
            {
                return $this->getConfiguredDirectory();
            }

            public function publicPath(): string
            {
                return $this->getPublicPath();
            }
        };

        $this->assertSame(RESOURCES_DIR, $check->configured());
        $this->assertSame(PUBLIC_PATH, $check->publicPath());
    }
}
