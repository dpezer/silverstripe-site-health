<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\FilesystemProvider;

class FilesystemProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    private function createProvider(string $project, array $folders, string $user = 'www-data'): FilesystemProvider
    {
        return new class ($project, $folders, $user) extends FilesystemProvider {
            public function __construct(private string $project, private array $folders, private string $user)
            {
            }

            protected function getFolders(): array
            {
                return $this->folders;
            }

            protected function getPublicPath(): string
            {
                return $this->project . '/public';
            }

            protected function getAssetsPath(): string
            {
                return $this->project . '/public/assets';
            }

            protected function getProcessUser(): string
            {
                return $this->user;
            }
        };
    }

    public function testFoldersAreDescribedAndTheirLocationIsPrivate(): void
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/assets/', 'public/index.php', 'temp/');
        $provider = $this->createProvider($project, [
            'project' => $project,
            'assets' => $project . '/public/assets',
            'temp' => $project . '/temp',
            'log' => $project . '/does-not-exist',
        ]);

        $sections = $provider->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('writable', $fields['filesystem.assets']->value);
        $this->assertSame('missing', $fields['filesystem.log']->value);
        $this->assertTrue($fields['filesystem.assets_path']->private, 'locations are shown but not exported');
        $this->assertSame($project . '/public/assets', $fields['filesystem.assets_path']->value);
        $this->assertFalse($fields['filesystem.assets']->private);
        $this->assertSame('www-data', $fields['filesystem.process_user']->value);
        $this->assertTrue($fields['filesystem.process_user']->private, 'the account name is not exported');
    }

    public function testAReadOnlyFolderIsReportedAsSuch(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write anywhere');
        }

        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'locked/');
        chmod($project . '/locked', 0555);

        $fields = $this->fieldsOf($this->createProvider($project, ['temp' => $project . '/locked'])->getSections());

        $this->assertSame('read-only', $fields['filesystem.temp']->value);
        chmod($project . '/locked', 0775);
    }

    public function testExpectedWebRootFilesAreReported(): void
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php', 'public/.htaccess', 'public/assets/.htaccess');

        $fields = $this->fieldsOf($this->createProvider($project, [])->getSections());

        $this->assertTrue($fields['filesystem.public_index']->value);
        $this->assertTrue($fields['filesystem.public_htaccess']->value);
        $this->assertFalse($fields['filesystem.public_web_config']->value);
        $this->assertTrue($fields['filesystem.assets_htaccess']->value);
    }

    public function testTheRealProjectFoldersAreDescribed(): void
    {
        $sections = (new FilesystemProvider())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertContains($fields['filesystem.project']->value, ['writable', 'read-only']);
        $this->assertTrue($fields['filesystem.project_path']->private);
        $this->assertNotSame('', $fields['filesystem.process_user']->value);
    }
}
