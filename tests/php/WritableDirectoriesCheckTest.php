<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Check\WritableDirectoriesCheck;

class WritableDirectoriesCheckTest extends HealthTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir() . '/site-health-test-' . uniqid();
        mkdir($this->base . '/writable', 0775, true);
        mkdir($this->base . '/readonly', 0555, true);
    }

    protected function tearDown(): void
    {
        chmod($this->base . '/readonly', 0755);
        rmdir($this->base . '/readonly');
        rmdir($this->base . '/writable');
        rmdir($this->base);
        parent::tearDown();
    }

    private function createCheck(array $directories): WritableDirectoriesCheck
    {
        return new class ($directories) extends WritableDirectoriesCheck {
            public function __construct(private array $directories)
            {
            }

            protected function getDirectories(): array
            {
                return $this->directories;
            }
        };
    }

    public function testWritableDirectoriesAreGood(): void
    {
        $result = $this->createCheck(['Assets' => $this->base . '/writable'])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertCount(1, $result->details);
    }

    public function testReadOnlyDirectoryIsCriticalAndNamedInTheDetails(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write to read-only directories');
        }

        $result = $this->createCheck([
            'Assets' => $this->base . '/writable',
            'Temp' => $this->base . '/readonly',
        ])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString($this->base . '/readonly', implode("\n", $result->details));
    }

    public function testMissingDirectoryIsCritical(): void
    {
        $this->assertSame(
            Status::Critical,
            $this->createCheck(['Temp' => $this->base . '/does-not-exist'])->run()->status
        );
    }

    public function testDefaultsAreTheAssetsAndTempFolders(): void
    {
        $check = new class extends WritableDirectoriesCheck {
            public function directories(): array
            {
                return $this->getDirectories();
            }
        };

        $this->assertContains(ASSETS_PATH, $check->directories());
        $this->assertContains(TEMP_PATH, $check->directories());
    }
}
