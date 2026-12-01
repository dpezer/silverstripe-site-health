<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\EmailTransportCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mailer\Transport\SendmailTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Nothing here talks to a real mail server. The one test of a successful login uses a throwaway SMTP responder
 * on 127.0.0.1.
 */
class EmailTransportCheckTest extends HealthTestCase
{
    /**
     * @param string|null $probeError What the connection test reports: null for success, otherwise the error. Leave
     *        it out to run the real connection test.
     */
    private function createCheck(
        TransportInterface|Throwable $transport,
        bool $live,
        bool $dsnConfigured = true,
        ?string $probeError = '__real__',
        ?Psr16Cache $cache = null,
    ): EmailTransportCheck {
        return new class ($transport, $live, $dsnConfigured, $probeError, $cache) extends EmailTransportCheck {
            public int $connections = 0;

            public function __construct(
                private TransportInterface|Throwable $transport,
                private bool $live,
                private bool $dsnConfigured,
                private ?string $probeError,
                ?Psr16Cache $cache,
            ) {
                parent::__construct($cache ?? new Psr16Cache(new ArrayAdapter()));
            }

            protected function getTransport(): TransportInterface
            {
                if ($this->transport instanceof Throwable) {
                    throw $this->transport;
                }

                return $this->transport;
            }

            protected function isDsnConfigured(): bool
            {
                return $this->dsnConfigured;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }

            protected function connect(\Symfony\Component\Mailer\Transport\Smtp\SmtpTransport $transport): ?string
            {
                $this->connections++;

                return $this->probeError === '__real__' ? parent::connect($transport) : $this->probeError;
            }
        };
    }

    private function smtp(): EsmtpTransport
    {
        return new EsmtpTransport('mail.example.com', 587);
    }

    public function testASuccessfulConnectionIsGood(): void
    {
        $result = $this->createCheck($this->smtp(), true, true, null)->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('mail.example.com:587', $result->label);
    }

    public function testAFailedConnectionIsCriticalOnALiveSiteAndARecommendationElsewhere(): void
    {
        $live = $this->createCheck($this->smtp(), true, true, 'Connection refused')->run();
        $this->assertSame(Status::Critical, $live->status);
        $this->assertStringContainsString('Connection refused', implode("\n", $live->details));

        $dev = $this->createCheck($this->smtp(), false, true, 'Connection refused')->run();
        $this->assertSame(Status::Recommended, $dev->status);
    }

    public function testASwitchedOffTransportIsCriticalOnALiveSiteAndFineElsewhere(): void
    {
        $this->assertSame(Status::Critical, $this->createCheck(new NullTransport(), true)->run()->status);
        $this->assertSame(Status::Good, $this->createCheck(new NullTransport(), false)->run()->status);
    }

    public function testSendmailIsGoodWhenTheProgramExistsAndBrokenWhenItDoesNot(): void
    {
        $present = $this->createCheck(new SendmailTransport('/bin/sh -bs'), true)->run();
        $this->assertSame(Status::Good, $present->status);

        $missing = $this->createCheck(new SendmailTransport('/definitely/not/here -bs'), true)->run();
        $this->assertSame(Status::Critical, $missing->status);
        $this->assertSame(
            Status::Recommended,
            $this->createCheck(new SendmailTransport('/definitely/not/here -bs'), false)->run()->status
        );
    }

    public function testNotSettingMailerDsnOnALiveSiteIsRecommendedAgainstEvenWhenSendmailWorks(): void
    {
        $live = $this->createCheck(new SendmailTransport('/bin/sh -bs'), true, false)->run();
        $this->assertSame(Status::Recommended, $live->status);
        $this->assertStringContainsString('MAILER_DSN', $live->label);

        $dev = $this->createCheck(new SendmailTransport('/bin/sh -bs'), false, false)->run();
        $this->assertSame(Status::Good, $dev->status);
        $this->assertStringContainsString('MAILER_DSN is not set', implode(' ', $dev->details));
    }

    public function testTransportsThatCannotBeTestedAreReportedNotJudged(): void
    {
        $api = new class implements TransportInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                return null;
            }

            public function __toString(): string
            {
                return 'mailgun+api://api.mailgun.net';
            }
        };

        $result = $this->createCheck($api, true)->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('mailgun+api://api.mailgun.net', $result->label);
        $this->assertStringContainsString('cannot be tested', implode(' ', $result->details));
    }

    public function testAnInvalidDsnNeverLeaksItsPassword(): void
    {
        // Symfony's own exception messages contain the whole DSN
        $result = $this->createCheck(
            new RuntimeException('The "smtp://user:hunter2@mail.example.com" mailer DSN is invalid.'),
            true
        )->run();

        $this->assertSame(Status::Critical, $result->status);
        $everything = $result->label . $result->description . implode(' ', $result->details);
        $this->assertStringNotContainsString('hunter2', $everything);
        $this->assertStringNotContainsString('mail.example.com', $everything);
    }

    public function testCredentialsOfTheTransportAreNotShown(): void
    {
        $transport = new EsmtpTransport('smtp.example.com', 587);
        $transport->setUsername('mailer-user');
        $transport->setPassword('hunter2');

        $result = $this->createCheck($transport, true, true, null)->run();

        $everything = $result->label . implode(' ', $result->details);
        $this->assertStringNotContainsString('hunter2', $everything);
        $this->assertStringNotContainsString('mailer-user', $everything);
        $this->assertStringContainsString('smtp.example.com', $everything);
    }

    public function testTheConnectionTestIsRememberedSoPageLoadsDoNotKeepLoggingIn(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $check = $this->createCheck($this->smtp(), true, true, null, $cache);

        $check->run();
        $check->run();
        $this->assertSame(1, $check->connections, 'success is remembered');

        $failing = $this->createCheck(
            $this->smtp(),
            true,
            true,
            'Authentication failed',
            new Psr16Cache(new ArrayAdapter())
        );
        $failing->run();
        $failing->run();
        $this->assertSame(
            1,
            $failing->connections,
            'a failure is remembered too, so a wrong password is not retried on every load'
        );
    }

    public static function provideMessages(): array
    {
        return [
            'password in a url' => [
                'Cannot connect to smtp://user:hunter2@mail.example.com:587',
                'Cannot connect to smtp://***@mail.example.com:587',
                'hunter2',
            ],
            'api key in the user part' => [
                'Bad key for mailgun+api://key-abc123@default',
                'Bad key for mailgun+api://***@default',
                'key-abc123',
            ],
            'two urls' => ['smtp://a:b@h1 then smtps://c:d@h2', 'smtp://***@h1 then smtps://***@h2', ':b@'],
            'control characters' => ["line one\r\nline two\x00", 'line one line two', "\r"],
            'plain error is kept' => ['Connection refused', 'Connection refused', null],
        ];
    }

    #[DataProvider('provideMessages')]
    public function testSanitise(string $message, string $expected, ?string $mustNotRemain): void
    {
        $sanitised = EmailTransportCheck::sanitise($message);

        $this->assertSame($expected, $sanitised);
        if ($mustNotRemain !== null) {
            $this->assertStringNotContainsString($mustNotRemain, $sanitised);
        }
    }

    public function testLongMessagesAreCut(): void
    {
        $this->assertSame(300, mb_strlen(EmailTransportCheck::sanitise(str_repeat('x', 1000))));
    }

    public function testTheSendmailProgramIsReadFromTheTransport(): void
    {
        $check = new class extends EmailTransportCheck {
            public function binary(SendmailTransport $transport): string
            {
                return $this->getSendmailBinary($transport);
            }
        };

        $this->assertSame('/bin/sh', $check->binary(new SendmailTransport('/bin/sh -bs')));
        $this->assertSame('/usr/sbin/sendmail', $check->binary(new SendmailTransport()), 'Symfony default');
    }

    public function testARefusedConnectionIsReportedAndTheTimeoutIsPutBack(): void
    {
        // Reserve a port, then close it: nothing listens there, so the connection is refused at once
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) explode(':', (string) stream_socket_get_name($server, false))[1];
        fclose($server);

        $transport = new EsmtpTransport('127.0.0.1', $port, false);
        $stream = $transport->getStream();
        $this->assertInstanceOf(SocketStream::class, $stream);
        $before = $stream->getTimeout();

        $check = $this->createCheck($transport, true);
        $result = $check->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('Error:', implode("\n", $result->details));
        $this->assertSame($before, $stream->getTimeout(), 'the transport the site sends with keeps its own timeout');
    }

    public function testARealSmtpHandshakeSucceedsWithoutSendingAnything(): void
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is not available');
        }

        $responder = <<<'PHP'
            $server = stream_socket_server('tcp://127.0.0.1:0');
            echo explode(':', stream_socket_get_name($server, false))[1], "\n";
            $client = stream_socket_accept($server, 10);
            fwrite($client, "220 localhost ESMTP\r\n");
            while (($line = fgets($client)) !== false) {
                if (stripos($line, 'EHLO') === 0 || stripos($line, 'HELO') === 0) {
                    fwrite($client, "250-localhost\r\n250 8BITMIME\r\n");
                } elseif (stripos($line, 'QUIT') === 0) {
                    fwrite($client, "221 bye\r\n");
                    break;
                } elseif (stripos($line, 'MAIL FROM') === 0 || stripos($line, 'DATA') === 0) {
                    fwrite($client, "554 no mail expected\r\n");
                } else {
                    fwrite($client, "250 ok\r\n");
                }
            }
            PHP;

        $process = proc_open([PHP_BINARY, '-r', $responder], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        try {
            $port = (int) trim((string) fgets($pipes[1]));
            $this->assertGreaterThan(0, $port, 'the responder reports the port it listens on');

            $transport = new EsmtpTransport('127.0.0.1', $port, false);
            $result = $this->createCheck($transport, true)->run();

            $this->assertSame(Status::Good, $result->status, implode("\n", $result->details));
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }
}
