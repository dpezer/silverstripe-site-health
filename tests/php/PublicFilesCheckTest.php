<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\PublicFilesCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Core\Config\Config;

class PublicFilesCheckTest extends HealthTestCase
{
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    private function createCheck(string $public, string $resourcesDir = '_resources'): PublicFilesCheck
    {
        return new class ($public, $resourcesDir) extends PublicFilesCheck {
            public function __construct(private string $public, private string $resourcesDir)
            {
            }

            protected function getPublicPath(): string
            {
                return $this->public;
            }

            protected function getResourcesDir(): string
            {
                return $this->resourcesDir;
            }
        };
    }

    private function scanFiles(string ...$paths): CheckResult
    {
        $public = $this->makeTemporaryDirectory();
        $this->createPaths($public, ...$paths);

        return $this->createCheck($public)->run();
    }

    public function testATypicalCleanWebRootIsGood(): void
    {
        $result = $this->scanFiles(
            'index.php',
            '.htaccess',
            'web.config',
            'robots.txt',
            'favicon.ico',
            'site.webmanifest',
            '_graphql/.gitkeep',
            'sitemaps/sitemap-1.xml',
            'sitemaps/sitemap-1.xml.gz',
            'assets/.htaccess',
            'assets/Uploads/photo.png',
            '_resources/vendor/silverstripe/admin/client/dist/js/bundle.js',
            'dist/vendor/lib.js'
        );

        $this->assertSame(Status::Good, $result->status);
        $this->assertSame([], $result->details);
    }

    public static function provideSensitiveFiles(): array
    {
        return [
            'phpinfo' => ['phpinfo.php'],
            'phpinfo in other case' => ['PHPInfo.PHP'],
            'info script' => ['info.php'],
            'adminer' => ['adminer.php'],
            'phpmyadmin folder' => ['phpmyadmin/'],
            'env file' => ['.env'],
            'env copy' => ['.env.local'],
            'composer.json' => ['composer.json'],
            'composer.lock' => ['composer.lock'],
            'git folder' => ['.git/'],
            'vendor folder' => ['vendor/'],
            'sql dump' => ['backup.sql'],
            'compressed sql dump' => ['dump.sql.gz'],
            'sqlite database' => ['site.sqlite'],
            'log file' => ['debug.log'],
            'php error log' => ['error_log'],
            'backup copy of source' => ['index.php.bak'],
            'old copy' => ['config.old'],
            'editor swap' => ['.index.php.swp'],
            'editor backup' => ['index.php~'],
            'source as text' => ['index.phps'],
            'private key' => ['server.pem'],
            'htpasswd' => ['.htpasswd'],
            'one folder down' => ['tools/phpinfo.php'],
        ];
    }

    #[DataProvider('provideSensitiveFiles')]
    public function testSensitiveFilesAreCritical(string $path): void
    {
        $result = $this->scanFiles('index.php', $path);

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('public/' . rtrim($path, '/'), implode("\n", $result->details));
    }

    public static function provideUnwantedFiles(): array
    {
        return [
            'other php file' => ['cron.php'],
            'php file one folder down' => ['sub/index.php'],
            'phtml' => ['page.phtml'],
            'zip archive' => ['site.zip'],
            'tarball' => ['site.tar.gz'],
            'macOS leftover' => ['.DS_Store'],
            'readme' => ['README.md'],
            'package.json' => ['package.json'],
            'node_modules' => ['node_modules/'],
            'ide folder' => ['.idea/'],
        ];
    }

    #[DataProvider('provideUnwantedFiles')]
    public function testUnwantedFilesAreRecommended(string $path): void
    {
        $result = $this->scanFiles('index.php', $path);

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('public/' . rtrim($path, '/'), implode("\n", $result->details));
    }

    public function testCriticalOutranksRecommended(): void
    {
        $result = $this->scanFiles('cron.php', 'phpinfo.php');

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(2, $result->details);
        $this->assertStringContainsString('phpinfo.php', $result->details[0], 'critical findings are listed first');
    }

    public function testAssetsAndResourcesAreNotScannedHere(): void
    {
        $result = $this->scanFiles('assets/phpinfo.php', '_resources/vendor/x/phpinfo.php', 'resources/phpinfo.php');

        $this->assertSame(Status::Good, $result->status);
    }

    public function testTheConfiguredResourcesFolderIsNotScanned(): void
    {
        $public = $this->makeTemporaryDirectory();
        $this->createPaths($public, 'my-modules/phpinfo.php');

        $this->assertSame(Status::Good, $this->createCheck($public, 'my-modules')->run()->status);
        $this->assertSame(Status::Critical, $this->createCheck($public, '_resources')->run()->status);
    }

    public function testSymlinkedFoldersAreNotFollowed(): void
    {
        $outside = $this->makeTemporaryDirectory();
        $this->createPaths($outside, 'phpinfo.php');
        $public = $this->makeTemporaryDirectory();
        symlink($outside, $public . '/linked');

        $this->assertSame(Status::Good, $this->createCheck($public)->run()->status);
    }

    public function testScanDepthIsConfigurable(): void
    {
        $public = $this->makeTemporaryDirectory();
        $this->createPaths($public, 'a/b/phpinfo.php');

        $this->assertSame(Status::Good, $this->createCheck($public)->run()->status, 'two levels by default');

        Config::modify()->set(PublicFilesCheck::class, 'scan_depth', 3);
        $this->assertSame(Status::Critical, $this->createCheck($public)->run()->status);

        Config::modify()->set(PublicFilesCheck::class, 'scan_depth', 1);
        $this->assertSame(Status::Good, $this->scanFiles('a/phpinfo.php')->status, 'depth 1 is public/ only');
    }

    public function testIgnoredPathsAndAllowedPhpFilesAreRespected(): void
    {
        Config::modify()->set(PublicFilesCheck::class, 'ignored_paths', ['cron.php', 'tools/*']);
        Config::modify()->set(PublicFilesCheck::class, 'allowed_php_files', ['index.php', 'sitemap.php']);

        $this->assertSame(Status::Good, $this->scanFiles('cron.php', 'tools/phpinfo.php', 'sitemap.php')->status);
    }

    public function testTooManyFindingsAreSummarised(): void
    {
        $paths = [];
        for ($i = 1; $i <= 30; $i++) {
            $paths[] = sprintf('dump-%02d.sql', $i);
        }

        $result = $this->scanFiles(...$paths);

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(26, $result->details, '25 listed plus the "and more" line');
        $this->assertStringContainsString('5', $result->details[25]);
    }

    public function testVeryLargeFoldersStopTheScanEarly(): void
    {
        Config::modify()->set(PublicFilesCheck::class, 'max_entries', 3);
        $paths = [];
        for ($i = 1; $i <= 10; $i++) {
            $paths[] = "file-$i.txt";
        }

        $result = $this->scanFiles(...$paths);

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('cut short', implode("\n", $result->details));
    }

    public function testAMissingWebRootCannotBeJudged(): void
    {
        $result = $this->createCheck('/definitely/not/here')->run();

        $this->assertSame(Status::Recommended, $result->status);
    }
}
