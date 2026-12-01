<?php

namespace Dpws\SiteHealth\Check;

use Monolog\Handler\HandlerInterface;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;

/**
 * Do warnings and errors end up anywhere?
 *
 * Silverstripe sends them to its logger, but the default logger has no destination. Until SS_ERROR_LOG (a path
 * relative to the project folder) or a log handler in the project's configuration is set, they are recorded
 * nowhere and on a live site visitors only see a friendly error page. Silverstripe's own warning about a missing
 * SS_ALLOWED_HOSTS, and the warnings of this module, are lost the same way.
 *
 * Where a log file is configured it should be outside the public folder (it holds stack traces, paths and often
 * personal data), writable, and not growing without limit.
 *
 * The handlers are read from the logger itself, so a handler set up in YAML counts as well as SS_ERROR_LOG.
 */
class ErrorLogCheck implements HealthCheck
{
    use Configurable;

    /**
     * Log files larger than this many bytes are reported as needing rotation. Default 100 MB.
     *
     * @config
     */
    private static int $max_log_size = 100 * 1024 * 1024;

    public function getID(): string
    {
        return 'error_log';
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
        $live = $this->isLive();
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $handlers = $this->getHandlers();
        if ($handlers === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_CUSTOM', self::class . '.LABEL_CUSTOM'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_CUSTOM', self::class . '.DETAIL_CUSTOM')],
            );
        }

        $handlers = array_values(array_filter(
            $handlers,
            static fn (HandlerInterface $handler) => !$handler instanceof NullHandler
        ));
        if (!$handlers) {
            return new CheckResult(
                check: $this->getID(),
                status: $live ? Status::Recommended : Status::Good,
                label: $live
                    ? _t(self::class . '.LABEL_NONE', self::class . '.LABEL_NONE')
                    : _t(self::class . '.LABEL_NONE_DEV', self::class . '.LABEL_NONE_DEV'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_NONE_HOW', self::class . '.DETAIL_NONE_HOW')],
            );
        }

        $details = [];
        $problems = [];
        $publicRoot = realpath($this->getPublicPath());
        $writableProblem = $live ? Status::Critical : Status::Recommended;

        foreach ($handlers as $handler) {
            $url = $handler instanceof StreamHandler ? $handler->getUrl() : null;
            if ($url === null || str_contains($url, '://')) {
                // Syslog, a service, php://stderr ...: nothing on disk to inspect
                $details[] = _t(self::class . '.DETAIL_HANDLER', self::class . '.DETAIL_HANDLER', [
                    'handler' => (new ReflectionClass($handler))->getShortName()
                        . ($url !== null ? ' (' . $url . ')' : ''),
                ]);
                continue;
            }

            $directory = realpath(dirname($url));
            $path = ($directory !== false ? $directory : dirname($url)) . '/' . basename($url);
            $exists = is_file($path);
            $details[] = _t(self::class . '.DETAIL_FILE', self::class . '.DETAIL_FILE', [
                'path' => $path,
                'size' => $exists ? DiskSpaceCheck::formatBytes((float) filesize($path)) : '0 B',
            ]);

            // A log in the web root can be downloaded by anyone
            if (
                $publicRoot !== false && $directory !== false && ($directory === $publicRoot || str_starts_with(
                    $directory . '/',
                    $publicRoot . '/'
                ))
            ) {
                $problems[] = [Status::Critical, 'LABEL_PUBLIC'];
                $details[] = _t(self::class . '.DETAIL_PUBLIC', self::class . '.DETAIL_PUBLIC', ['path' => $path]);
            }

            $writable = $exists ? is_writable($path) : ($directory !== false && is_writable($directory));
            if (!$writable) {
                $problems[] = [$writableProblem, 'LABEL_NOT_WRITABLE'];
                $details[] = _t(
                    self::class . '.DETAIL_NOT_WRITABLE',
                    self::class . '.DETAIL_NOT_WRITABLE',
                    ['path' => $path]
                );
            }

            if ($exists && filesize($path) > (int) static::config()->get('max_log_size')) {
                $problems[] = [Status::Recommended, 'LABEL_LARGE'];
                $details[] = _t(self::class . '.DETAIL_LARGE', self::class . '.DETAIL_LARGE');
            }
        }

        if (!$problems) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
                description: $description,
                badge: $badge,
                details: $details,
            );
        }

        // The most severe problem decides the status and the headline; the others stay in the details
        usort($problems, static fn (array $a, array $b) => $a[0]->severity() <=> $b[0]->severity());

        return new CheckResult(
            check: $this->getID(),
            status: $problems[0][0],
            label: _t(self::class . '.' . $problems[0][1], self::class . '.' . $problems[0][1]),
            description: $description,
            badge: $badge,
            details: $details,
        );
    }

    /**
     * The handlers of the default logger, which is where SS_ERROR_LOG attaches its file.
     *
     * @return HandlerInterface[]|null Null when the logger is not Monolog and cannot be inspected
     */
    protected function getHandlers(): ?array
    {
        $logger = Injector::inst()->get(LoggerInterface::class);

        return $logger instanceof Logger ? $logger->getHandlers() : null;
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }
}
