<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\FileUploadsCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class FileUploadsCheckTest extends HealthTestCase
{
    /**
     * @param array<string, string> $ini
     */
    private function createCheck(array $ini): FileUploadsCheck
    {
        return new class ($ini) extends FileUploadsCheck {
            public function __construct(private array $ini)
            {
            }

            protected function getIni(string $name): string|false
            {
                return $this->ini[$name] ?? '';
            }
        };
    }

    public static function provideSettings(): array
    {
        return [
            'enabled with sane limits' => ['1', '2M', '8M', Status::Good],
            'limits are equal' => ['1', '8M', '8M', Status::Good],
            'enabled written as On' => ['On', '2M', '8M', Status::Good],
            'post limit disabled with 0 means unlimited' => ['1', '8M', '0', Status::Good],
            'post limit smaller than the upload limit' => ['1', '8M', '2M', Status::Recommended],
            'units are compared, not text' => ['1', '1G', '512M', Status::Recommended],
            'unreadable sizes are not judged' => ['1', 'lots', '8M', Status::Good],
            'disabled with 0' => ['0', '2M', '8M', Status::Critical],
            'disabled with empty value' => ['', '2M', '8M', Status::Critical],
            'disabled written as Off' => ['Off', '2M', '8M', Status::Critical],
        ];
    }

    #[DataProvider('provideSettings')]
    public function testStatus(string $fileUploads, string $uploadMax, string $postMax, Status $expected): void
    {
        $result = $this->createCheck([
            'file_uploads' => $fileUploads,
            'upload_max_filesize' => $uploadMax,
            'post_max_size' => $postMax,
            'upload_tmp_dir' => sys_get_temp_dir(),
        ])->run();

        $this->assertSame($expected, $result->status);
    }

    public function testAnUnwritableTemporaryFolderIsCritical(): void
    {
        $result = $this->createCheck([
            'file_uploads' => '1',
            'upload_max_filesize' => '2M',
            'post_max_size' => '8M',
            'upload_tmp_dir' => '/definitely/not/here',
        ])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('/definitely/not/here', implode("\n", $result->details));
    }

    public function testTheSystemTempFolderIsUsedWhenNoneIsConfigured(): void
    {
        $result = $this->createCheck([
            'file_uploads' => '1',
            'upload_max_filesize' => '2M',
            'post_max_size' => '8M',
        ])->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testDetailsShowTheLimits(): void
    {
        $result = $this->createCheck([
            'file_uploads' => '1',
            'upload_max_filesize' => '2M',
            'post_max_size' => '8M',
        ])->run();

        $this->assertStringContainsString('2M', $result->details[0]);
        $this->assertStringContainsString('8M', $result->details[1]);
    }
}
