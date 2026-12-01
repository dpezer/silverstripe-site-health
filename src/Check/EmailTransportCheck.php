<?php

namespace Dpws\SiteHealth\Check;

use Psr\SimpleCache\CacheInterface;
use ReflectionProperty;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mailer\Transport\SendmailTransport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Throwable;

/**
 * Is the site able to send email? Silverstripe sends through the transport that MAILER_DSN names (default
 * "sendmail://default").
 *
 * - SMTP: connects to the server and logs in (greeting, STARTTLS, AUTH) without sending any message. The result is
 *   remembered for a few minutes so that repeated page loads do not keep logging in.
 * - sendmail: checks that the program exists.
 * - null: email is switched off, which is only acceptable outside a live site.
 * - other transports (HTTP APIs, failover) cannot be tested from here and are only reported.
 *
 * A successful test does not prove that a message arrives. The description says so.
 *
 * Exception messages from the mailer can contain the whole DSN including its password, so they are never shown
 * as they are: only the mail server's own error is, with anything that looks like credentials in a URL masked.
 */
class EmailTransportCheck implements HealthCheck
{
    use Configurable;

    /**
     * Seconds the connection test waits for the mail server before giving up.
     *
     * @config
     */
    private static int $probe_timeout = 3;

    /**
     * Seconds a successful connection test is reused.
     *
     * @config
     */
    private static int $probe_lifetime = 600;

    /**
     * Seconds a failed connection test is reused. Short, but not zero: a wrong password retried on every page
     * load can get an account locked.
     *
     * @config
     */
    private static int $probe_failure_lifetime = 120;

    public function __construct(private readonly ?CacheInterface $cache = null)
    {
    }

    public function getID(): string
    {
        return 'email_transport';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::EMAIL;
    }

    public function run(): CheckResult
    {
        $live = $this->isLive();
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        try {
            $transport = $this->getTransport();
        } catch (Throwable) {
            // The exception message would contain the DSN, password included
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_INVALID', self::class . '.LABEL_INVALID'),
                description: $description,
                badge: $badge,
                details: [_t(self::class . '.DETAIL_INVALID', self::class . '.DETAIL_INVALID')],
            );
        }

        // __toString() of a transport is "smtp://host:port": never credentials
        $name = (string) $transport;
        $params = ['transport' => $name];
        $details = [_t(self::class . '.DETAIL_TRANSPORT', self::class . '.DETAIL_TRANSPORT', $params)];
        $configured = $this->isDsnConfigured();
        if (!$configured) {
            $details[] = _t(self::class . '.DETAIL_DEFAULT_DSN', self::class . '.DETAIL_DEFAULT_DSN');
        }

        if ($transport instanceof NullTransport) {
            $status = $live ? Status::Critical : Status::Good;
            $label = $live
                ? _t(self::class . '.LABEL_DISABLED', self::class . '.LABEL_DISABLED')
                : _t(self::class . '.LABEL_DISABLED_DEV', self::class . '.LABEL_DISABLED_DEV');
        } elseif ($transport instanceof SmtpTransport) {
            $error = $this->probe($transport);
            if ($error === null) {
                $status = Status::Good;
                $label = _t(self::class . '.LABEL_SMTP_OK', self::class . '.LABEL_SMTP_OK', $params);
            } else {
                $status = $live ? Status::Critical : Status::Recommended;
                $label = _t(self::class . '.LABEL_SMTP_FAILED', self::class . '.LABEL_SMTP_FAILED', $params);
                $details[] = _t(self::class . '.DETAIL_ERROR', self::class . '.DETAIL_ERROR', ['message' => $error]);
            }
        } elseif ($transport instanceof SendmailTransport) {
            if (is_executable($this->getSendmailBinary($transport))) {
                $status = Status::Good;
                $label = _t(self::class . '.LABEL_SENDMAIL_OK', self::class . '.LABEL_SENDMAIL_OK');
                $details[] = _t(self::class . '.DETAIL_SENDMAIL_NOTE', self::class . '.DETAIL_SENDMAIL_NOTE');
            } else {
                $status = $live ? Status::Critical : Status::Recommended;
                $label = _t(self::class . '.LABEL_SENDMAIL_MISSING', self::class . '.LABEL_SENDMAIL_MISSING');
            }
        } else {
            $status = Status::Good;
            $label = _t(self::class . '.LABEL_CONFIGURED', self::class . '.LABEL_CONFIGURED', $params);
            $details[] = _t(self::class . '.DETAIL_NOT_TESTABLE', self::class . '.DETAIL_NOT_TESTABLE');
        }

        // Nobody chose the default: on a live site that usually means email was never set up
        if ($status === Status::Good && !$configured && $live) {
            $status = Status::Recommended;
            $label = _t(self::class . '.LABEL_DEFAULT', self::class . '.LABEL_DEFAULT');
        }

        return new CheckResult($this->getID(), $status, $label, $description, $badge, [], $details);
    }

    /**
     * Connects to the SMTP server and logs in, without sending anything. Cached.
     *
     * @return string|null Null when the server accepted the connection, otherwise a sanitised error
     */
    protected function probe(SmtpTransport $transport): ?string
    {
        $cache = $this->getCache();
        $key = 'mail_probe_' . sha1((string) $transport);
        $cached = $cache->get($key);
        if (is_array($cached) && array_key_exists('error', $cached)) {
            return $cached['error'];
        }

        $error = $this->connect($transport);
        $cache->set(
            $key,
            ['error' => $error],
            (int) static::config()->get($error === null ? 'probe_lifetime' : 'probe_failure_lifetime')
        );

        return $error;
    }

    /**
     * @return string|null Null on success
     */
    protected function connect(SmtpTransport $transport): ?string
    {
        // The transport is the one the site sends with, so its timeout has to be put back afterwards
        $stream = $transport->getStream();
        $previousTimeout = $stream instanceof SocketStream ? $stream->getTimeout() : null;

        try {
            if ($stream instanceof SocketStream) {
                $stream->setTimeout((float) static::config()->get('probe_timeout'));
            }
            // Greeting, EHLO, STARTTLS and AUTH if credentials are configured. No message is sent.
            $transport->start();

            return null;
        } catch (Throwable $e) {
            return self::sanitise($e->getMessage());
        } finally {
            try {
                $transport->stop();
            } catch (Throwable) {
                // Already closed
            }
            if ($stream instanceof SocketStream && $previousTimeout !== null) {
                $stream->setTimeout($previousTimeout);
            }
        }
    }

    /**
     * Makes an error message safe to show: the user and password part of any URL is masked (an API key often sits
     * in the user part, as in "mailgun+api://KEY@default"), control characters are removed, the length is capped.
     */
    public static function sanitise(string $message): string
    {
        $message = (string) preg_replace('#([a-z][a-z0-9+.-]*://)[^/\s@]+@#i', '$1***@', $message);
        $message = (string) preg_replace('/[[:cntrl:]]+/', ' ', $message);

        return trim(mb_substr($message, 0, 300));
    }

    protected function getSendmailBinary(SendmailTransport $transport): string
    {
        $command = '/usr/sbin/sendmail';
        try {
            $property = new ReflectionProperty(SendmailTransport::class, 'command');
            // "/usr/sbin/sendmail -bs": the program is the first word
            $command = (string) strtok((string) $property->getValue($transport), ' ');
        } catch (Throwable) {
            // Fall back to the default command
        }

        return $command;
    }

    protected function getTransport(): TransportInterface
    {
        return Injector::inst()->get(TransportInterface::class);
    }

    protected function isDsnConfigured(): bool
    {
        return (string) Environment::getEnv('MAILER_DSN') !== '';
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }

    private function getCache(): CacheInterface
    {
        return $this->cache ?? Injector::inst()->get(CacheInterface::class . '.sitehealth');
    }
}
