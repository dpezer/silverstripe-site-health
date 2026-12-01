<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\EmailAddressesCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;

class EmailAddressesCheckTest extends HealthTestCase
{
    private function createCheck(string $adminEmail, int $redirected, bool $live): EmailAddressesCheck
    {
        return new class ($adminEmail, $redirected, $live) extends EmailAddressesCheck {
            public function __construct(private string $adminEmail, private int $redirected, private bool $live)
            {
            }

            protected function getAdminEmail(): string
            {
                return $this->adminEmail;
            }

            protected function countRedirectAddresses(): int
            {
                return $this->redirected;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }
        };
    }

    public function testAValidSenderAndNoRedirectIsGood(): void
    {
        foreach ([true, false] as $live) {
            $this->assertSame(Status::Good, $this->createCheck('noreply@example.com', 0, $live)->run()->status);
        }
    }

    public function testAMissingSenderBreaksEmailOnALiveSiteAndOnlyWarnsElsewhere(): void
    {
        $this->assertSame(Status::Critical, $this->createCheck('', 0, true)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('', 0, false)->run()->status);
    }

    public function testAnInvalidSenderIsTreatedLikeAMissingOne(): void
    {
        $this->assertSame(Status::Critical, $this->createCheck('not an address', 0, true)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('no-at-sign.example.com', 0, false)->run()->status);
    }

    public function testRedirectingAllEmailIsCriticalOnALiveSiteButExpectedInDevelopment(): void
    {
        $live = $this->createCheck('noreply@example.com', 1, true)->run();
        $this->assertSame(Status::Critical, $live->status);
        $this->assertStringContainsString('SS_SEND_ALL_EMAILS_TO', implode(' ', $live->details));

        $dev = $this->createCheck('noreply@example.com', 1, false)->run();
        $this->assertSame(Status::Good, $dev->status);
        $this->assertStringContainsString('development', implode(' ', $dev->details));
    }

    public function testAllProblemsAreListedAndTheWorstDecides(): void
    {
        $result = $this->createCheck('', 2, true)->run();

        $this->assertSame(Status::Critical, $result->status);
        $details = implode("\n", $result->details);
        $this->assertStringContainsString('admin_email', $details);
        $this->assertStringContainsString('SS_SEND_ALL_EMAILS_TO', $details);
    }

    public function testTheSenderAddressIsShown(): void
    {
        $details = $this->createCheck('noreply@example.com', 0, true)->run()->details;

        $this->assertStringContainsString('noreply@example.com', $details[0]);
    }

    public function testTheAdminEmailIsReadFromTheEmailConfigurationInBothForms(): void
    {
        $check = new class extends EmailAddressesCheck {
            public function adminEmail(): string
            {
                return $this->getAdminEmail();
            }

            public function redirected(): int
            {
                return $this->countRedirectAddresses();
            }
        };

        Config::modify()->set(Email::class, 'admin_email', ' noreply@example.com ');
        $this->assertSame('noreply@example.com', $check->adminEmail());

        Config::modify()->set(Email::class, 'admin_email', ['no-reply@example.org' => 'Example']);
        $this->assertSame('no-reply@example.org', $check->adminEmail());

        Config::modify()->set(Email::class, 'admin_email', '');
        $this->assertSame('', $check->adminEmail());

        Config::modify()->set(Email::class, 'send_all_emails_to', ['dev@example.com', 'qa@example.com']);
        $this->assertSame(2, $check->redirected());
    }
}
