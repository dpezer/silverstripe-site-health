<?php

namespace Dpws\SiteHealth\Check;

/**
 * Can files be uploaded? The CMS needs PHP's file_uploads directive and a writable temporary upload folder, and
 * post_max_size has to be at least as large as upload_max_filesize or the larger uploads fail.
 */
class FileUploadsCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'file_uploads';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SERVER;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $uploadMax = (string) $this->getIni('upload_max_filesize');
        $postMax = (string) $this->getIni('post_max_size');
        $tmpDir = $this->getUploadTmpDir();
        $details = [
            _t(self::class . '.DETAIL_UPLOAD_MAX', self::class . '.DETAIL_UPLOAD_MAX', ['value' => $uploadMax]),
            _t(self::class . '.DETAIL_POST_MAX', self::class . '.DETAIL_POST_MAX', ['value' => $postMax]),
        ];

        if (!filter_var($this->getIni('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_DISABLED', self::class . '.LABEL_DISABLED'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        if (!is_dir($tmpDir) || !is_writable($tmpDir)) {
            $details[] = _t(
                self::class . '.DETAIL_TMP_NOT_WRITABLE',
                self::class . '.DETAIL_TMP_NOT_WRITABLE',
                ['path' => $tmpDir]
            );

            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_TMP_NOT_WRITABLE', self::class . '.LABEL_TMP_NOT_WRITABLE'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        $uploadBytes = MemoryLimitCheck::toBytes($uploadMax);
        $postBytes = MemoryLimitCheck::toBytes($postMax);
        // post_max_size of 0 means "no limit" in PHP, so it can never be too small
        if ($uploadBytes !== null && $postBytes !== null && $postBytes > 0 && $postBytes < $uploadBytes) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_POST_TOO_SMALL', self::class . '.LABEL_POST_TOO_SMALL'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        return new CheckResult(
            check: $this->getID(),
            status: Status::Good,
            label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
            description: $description,
            badge: $badge,
            details: $details,
        );
    }

    protected function getIni(string $name): string|false
    {
        return ini_get($name);
    }

    /**
     * Where PHP stores uploads before the application moves them: upload_tmp_dir, or the system temp folder.
     */
    protected function getUploadTmpDir(): string
    {
        return (string) ($this->getIni('upload_tmp_dir') ?: sys_get_temp_dir());
    }
}
