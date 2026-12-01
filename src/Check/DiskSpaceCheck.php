<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Core\Config\Configurable;

/**
 * Free space on the disks the site writes to. When a disk fills up, uploads fail, sessions and caches cannot be
 * written, logs stop, and a database that shares the disk can be damaged.
 *
 * The project, assets and temp folders are looked at, but folders on the same disk are reported once.
 */
class DiskSpaceCheck implements HealthCheck
{
    use Configurable;

    /**
     * Below this much free space on any disk the result is critical. Default 200 MB.
     *
     * @config
     */
    private static int $critical_free_bytes = 200 * 1024 * 1024;

    /**
     * Below this much free space on any disk the result is a recommendation. Default 1 GB.
     *
     * @config
     */
    private static int $recommended_free_bytes = 1024 * 1024 * 1024;

    public function getID(): string
    {
        return 'disk_space';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::FILES;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');
        $critical = (int) static::config()->get('critical_free_bytes');
        $recommended = (int) static::config()->get('recommended_free_bytes');

        $details = [];
        $lowest = null;
        foreach ($this->getFilesystems() as $filesystem) {
            $paths = implode(', ', $filesystem['paths']);
            if ($filesystem['free'] === null) {
                $details[] = _t(self::class . '.DETAIL_UNKNOWN', self::class . '.DETAIL_UNKNOWN', ['paths' => $paths]);
                continue;
            }

            $lowest = $lowest === null ? $filesystem['free'] : min($lowest, $filesystem['free']);
            $details[] = _t(self::class . '.DETAIL_FREE', self::class . '.DETAIL_FREE', [
                'paths' => $paths,
                'free' => self::formatBytes($filesystem['free']),
                'total' => $filesystem['total'] !== null ? self::formatBytes($filesystem['total']) : '?',
                'percent' => $filesystem['total']
                    ? (string) round($filesystem['free'] / $filesystem['total'] * 100)
                    : '?',
            ]);
        }

        if ($lowest === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        if ($lowest < $critical) {
            $status = Status::Critical;
            $label = _t(
                self::class . '.LABEL_CRITICAL',
                self::class . '.LABEL_CRITICAL',
                ['free' => self::formatBytes($lowest)]
            );
        } elseif ($lowest < $recommended) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_LOW', self::class . '.LABEL_LOW', ['free' => self::formatBytes($lowest)]);
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, [], $details);
    }

    /**
     * "1.5 GB", "230 MB": binary units, the way operating systems report disks.
     */
    public static function formatBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $power = 0;
        // A loop instead of log(): log() can come out a hair below a whole number and pick the wrong unit
        while ($bytes >= 1024 && $power < count($units) - 1) {
            $bytes /= 1024;
            $power++;
        }

        return ($power < 2 ? (string) round($bytes) : rtrim(
            rtrim(number_format($bytes, 1, '.', ''), '0'),
            '.'
        )) . ' ' . $units[$power];
    }

    /**
     * The disks the site writes to, each once, with the folders that live on it.
     *
     * @return array<int, array{paths: string[], free: float|null, total: float|null}>
     *         Space is null when PHP cannot read it
     */
    protected function getFilesystems(): array
    {
        $filesystems = [];
        $folders = [
            _t(self::class . '.FOLDER_PROJECT', self::class . '.FOLDER_PROJECT') => BASE_PATH,
            _t(self::class . '.FOLDER_ASSETS', self::class . '.FOLDER_ASSETS') => ASSETS_PATH,
            _t(self::class . '.FOLDER_TEMP', self::class . '.FOLDER_TEMP') => TEMP_PATH,
        ];

        foreach ($folders as $name => $path) {
            // Folders on one disk share a device id; fall back to the path itself when it cannot be read
            $stat = @stat($path);
            $key = $stat !== false ? 'dev-' . $stat['dev'] : 'path-' . $path;

            if (!isset($filesystems[$key])) {
                $free = function_exists('disk_free_space') ? @disk_free_space($path) : false;
                $total = function_exists('disk_total_space') ? @disk_total_space($path) : false;
                $filesystems[$key] = [
                    'paths' => [],
                    'free' => $free === false ? null : (float) $free,
                    'total' => $total === false ? null : (float) $total,
                ];
            }
            $filesystems[$key]['paths'][] = $name;
        }

        return array_values($filesystems);
    }
}
