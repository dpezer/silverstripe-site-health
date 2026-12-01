<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\InfoFormatter;
use Dpws\SiteHealth\Info\Provider\EmailProvider;

class EmailProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    private function createProvider(
        ?string $transport,
        bool $dsn = true,
        string $sender = 'noreply@example.com'
    ): EmailProvider {
        return new class ($transport, $dsn, $sender) extends EmailProvider {
            public function __construct(private ?string $transport, private bool $dsn, private string $sender)
            {
            }

            protected function getTransportName(): ?string
            {
                return $this->transport;
            }

            protected function isDsnConfigured(): bool
            {
                return $this->dsn;
            }

            protected function getDefaultSender(): string
            {
                return $this->sender;
            }

            protected function countRedirectAddresses(): int
            {
                return 2;
            }
        };
    }

    public function testItShowsTheTransportWithoutCredentials(): void
    {
        $sections = $this->createProvider('smtps://mail.example.com')->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('smtps', $fields['email.transport']->value);
        $this->assertSame('smtps://mail.example.com', $fields['email.transport_address']->value);
        $this->assertTrue($fields['email.transport_address']->private, 'the mail server is shown, not exported');
        $this->assertTrue($fields['email.dsn_configured']->value);
        $this->assertSame(2, $fields['email.redirected_to']->value);
    }

    public function testTheSenderAddressIsPrivate(): void
    {
        $fields = $this->fieldsOf($this->createProvider('sendmail://default')->getSections());

        $this->assertTrue($fields['email.default_sender']->private);
        $this->assertSame('noreply@example.com', $fields['email.default_sender']->value);
    }

    public function testOnlyTheKindOfTransportIsExported(): void
    {
        $sections = $this->createProvider('smtps://mail.example.com:465')->getSections();

        $export = InfoFormatter::toText($this->byKey($sections)) . InfoFormatter::toJson($this->byKey($sections));

        $this->assertStringContainsString('transport: smtps', $export);
        $this->assertStringNotContainsString('mail.example.com', $export);
    }

    public function testTheKindIsFoundForEveryShapeOfTransport(): void
    {
        $kinds = [
            'smtp://127.0.0.1:1025' => 'smtp',
            'sendmail://default' => 'sendmail',
            'failover(smtp://a.example.com smtps://b.example.com)' => 'failover',
            'roundrobin(smtp://a smtp://b)' => 'roundrobin',
            'native://default' => 'native',
        ];
        foreach ($kinds as $address => $kind) {
            $fields = $this->fieldsOf($this->createProvider($address)->getSections());
            $this->assertSame($kind, $fields['email.transport']->value, $address);
        }

        $unknown = $this->fieldsOf($this->createProvider('??? mail.example.com')->getSections());
        $this->assertSame('not available', $unknown['email.transport']->value, 'an address is never used as the kind');
    }

    public function testAnInvalidDsnIsReportedWithoutAnyDetail(): void
    {
        $fields = $this->fieldsOf($this->createProvider(null)->getSections());

        $this->assertSame('invalid configuration', $fields['email.transport']->value);
        $this->assertArrayNotHasKey('email.transport_address', $fields);
    }

    public function testTheRealTransportIsReadWithoutConnecting(): void
    {
        $sections = (new EmailProvider())->getSections();

        $this->assertTranslated($sections);
        $fields = $this->fieldsOf($sections);

        $this->assertMatchesRegularExpression('#^[a-z]+$#', $fields['email.transport']->value);
        $this->assertMatchesRegularExpression('#^[a-z+]+://#', $fields['email.transport_address']->value);
        $this->assertTrue($fields['email.transport_address']->private);
    }
}
