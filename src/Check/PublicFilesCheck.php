<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Core\Config\Configurable;

/**
 * Looks for files in the web root (public/) that should not be there: diagnostics such as phpinfo.php, database
 * tools, configuration, dumps, logs, backup copies of source files, version control folders, and PHP files other
 * than the entry point.
 *
 * It works from a list of suspicious names rather than a list of allowed ones, because real sites legitimately
 * keep favicons, sitemaps, verification files and so on in public/. A file in the web root can be requested by
 * anyone unless the web server blocks it, and this check only sees that it exists, not whether it is reachable.
 */
class PublicFilesCheck implements HealthCheck
{
    use Configurable;

    private const MAX_DETAILS = 25;

    /**
     * Names that expose secrets, source code or diagnostics. Shell wildcards, case-insensitive, matched against
     * the file or folder name. A pattern starting with "/" only matches directly in public/.
     *
     * @config
     * @var string[]
     */
    private static array $critical_patterns = [
        // Diagnostics and database tools
        'phpinfo*',
        'php_info*',
        'info.php',
        'adminer*',
        'phpmyadmin*',
        'phpminiadmin*',
        // Configuration, credentials, dependency list
        '.env',
        '.env.*',
        '*.env',
        'composer.json',
        'composer.lock',
        '.htpasswd',
        '*.pem',
        'id_rsa*',
        // Version control and dependencies
        '.git',
        '.svn',
        '.hg',
        '/vendor',
        // Database dumps and logs
        '*.sql',
        '*.sql.*',
        '*.sqlite',
        '*.sqlite3',
        '*.log',
        'error_log',
        // Copies that turn PHP source into downloadable plain text
        '*.bak',
        '*.old',
        '*.orig',
        '*.save',
        '*.swp',
        '*~',
        '*.php.*',
        '*.phps',
    ];

    /**
     * Names that are unwanted but less dangerous: archives, editor and OS leftovers, tooling files.
     * Plain ".gz" is deliberately not listed because sitemaps are commonly published as .xml.gz.
     *
     * @config
     * @var string[]
     */
    private static array $recommended_patterns = [
        '*.zip',
        '*.tar',
        '*.tar.gz',
        '*.tgz',
        '*.rar',
        '*.7z',
        '.ds_store',
        'thumbs.db',
        '.idea',
        '.vscode',
        '.gitignore',
        '.gitattributes',
        '/node_modules',
        'package.json',
        'package-lock.json',
        'yarn.lock',
        'pnpm-lock.yaml',
        'phpunit.xml*',
        'dockerfile',
        'docker-compose*',
        'makefile',
        'readme*',
        'license*',
        'changelog*',
    ];

    /**
     * PHP files, relative to public/, that belong there. Any other PHP file is reported.
     *
     * @config
     * @var string[]
     */
    private static array $allowed_php_files = ['index.php'];

    /**
     * Paths (relative to public/, shell wildcards, case-insensitive) to leave out, e.g. a file you know is fine.
     *
     * @config
     * @var string[]
     */
    private static array $ignored_paths = [];

    /**
     * Folders that are not looked into: uploads and the folders modules are exposed in. The configured resources
     * folder is always added. Those are covered by other checks.
     *
     * @config
     * @var string[]
     */
    private static array $skipped_directories = ['assets', '_resources', 'resources'];

    /**
     * How many folder levels are scanned: 1 is public/ only, 2 also looks one folder down.
     *
     * @config
     */
    private static int $scan_depth = 2;

    /**
     * Upper bound on entries looked at, so a huge folder cannot slow the screen down.
     *
     * @config
     */
    private static int $max_entries = 5000;

    public function getID(): string
    {
        return 'public_files';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SECURITY;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');
        $publicPath = $this->getPublicPath();

        if (!is_dir($publicPath) || !is_readable($publicPath)) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNREADABLE', self::class . '.LABEL_UNREADABLE'),
                description: $description,
                badge: $badge,
            );
        }

        $found = [];
        $budget = (int) static::config()->get('max_entries');
        $this->scan($publicPath, '', max(1, (int) static::config()->get('scan_depth')), $found, $budget);

        $critical = array_keys(array_filter($found, static fn (string $severity) => $severity === 'critical'));
        $recommended = array_keys(array_filter($found, static fn (string $severity) => $severity === 'recommended'));
        sort($critical);
        sort($recommended);

        $details = [];
        foreach ($critical as $path) {
            $details[] = _t(
                self::class . '.DETAIL_CRITICAL',
                self::class . '.DETAIL_CRITICAL',
                ['path' => 'public/' . $path]
            );
        }
        foreach ($recommended as $path) {
            $details[] = _t(
                self::class . '.DETAIL_RECOMMENDED',
                self::class . '.DETAIL_RECOMMENDED',
                ['path' => 'public/' . $path]
            );
        }
        if (count($details) > self::MAX_DETAILS) {
            $more = count($details) - self::MAX_DETAILS;
            $details = array_slice($details, 0, self::MAX_DETAILS);
            $details[] = _t(self::class . '.DETAIL_MORE', self::class . '.DETAIL_MORE', ['count' => $more]);
        }
        if ($budget < 0) {
            $details[] = _t(self::class . '.DETAIL_TRUNCATED', self::class . '.DETAIL_TRUNCATED');
        }

        if ($critical) {
            $status = Status::Critical;
            $label = _t(self::class . '.LABEL_CRITICAL', self::class . '.LABEL_CRITICAL');
        } elseif ($recommended) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_RECOMMENDED', self::class . '.LABEL_RECOMMENDED');
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, [], $details);
    }

    /**
     * @param array<string, string> $found Relative path => "critical" or "recommended"
     */
    private function scan(string $directory, string $prefix, int $depth, array &$found, int &$budget): void
    {
        $names = @scandir($directory);
        if ($names === false) {
            return;
        }

        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (--$budget < 0) {
                return;
            }

            $relative = $prefix . $name;
            $path = $directory . DIRECTORY_SEPARATOR . $name;

            $severity = $this->classify($name, $relative);
            if ($severity !== null) {
                $found[$relative] = $severity;
            }

            // Symlinks are not followed: modules are exposed through them and they may point anywhere
            if ($depth > 1 && is_dir($path) && !is_link($path) && !$this->isSkippedDirectory($relative)) {
                $this->scan($path, $relative . '/', $depth - 1, $found, $budget);
            }
        }
    }

    private function classify(string $name, string $relative): ?string
    {
        if ($this->matchesAny((array) static::config()->get('ignored_paths'), $relative, $relative)) {
            return null;
        }
        if ($this->matchesAny((array) static::config()->get('critical_patterns'), $name, $relative)) {
            return 'critical';
        }
        if ($this->isUnexpectedPhpFile($relative)) {
            return 'recommended';
        }
        if ($this->matchesAny((array) static::config()->get('recommended_patterns'), $name, $relative)) {
            return 'recommended';
        }

        return null;
    }

    private function isUnexpectedPhpFile(string $relative): bool
    {
        if (!preg_match('/\.(php\d?|phtml|pht|phar)$/i', $relative)) {
            return false;
        }

        $allowed = array_map('strtolower', (array) static::config()->get('allowed_php_files'));

        return !in_array(strtolower($relative), $allowed, true);
    }

    /**
     * @param string[] $patterns
     */
    private function matchesAny(array $patterns, string $name, string $relative): bool
    {
        $name = strtolower($name);
        $relative = strtolower($relative);

        foreach ($patterns as $pattern) {
            $pattern = strtolower((string) $pattern);
            $matches = str_starts_with($pattern, '/')
                ? fnmatch(substr($pattern, 1), $relative)
                : fnmatch($pattern, $name) || (str_contains($pattern, '/') && fnmatch($pattern, $relative));
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function isSkippedDirectory(string $relative): bool
    {
        // Only top-level folders can be skipped, "assets" deeper down is just a folder
        if (str_contains($relative, '/')) {
            return false;
        }

        $skipped = array_merge((array) static::config()->get('skipped_directories'), [$this->getResourcesDir()]);

        return in_array(strtolower($relative), array_map('strtolower', $skipped), true);
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }

    protected function getResourcesDir(): string
    {
        return RESOURCES_DIR;
    }
}
