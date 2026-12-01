<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;

/**
 * Password resets and many notifications are sent from the "admin_email" address of the Email configuration. If it
 * is missing or not a valid address they fail. SS_SEND_ALL_EMAILS_TO is the opposite problem: it sends every email
 * to one address instead of its recipients, which is a development aid that must not stay on a live site.
 */
class EmailAddressesCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'email_addresses';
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

        $address = $this->getAdminEmail();
        $redirected = $this->countRedirectAddresses();
        $senderProblem = $live ? Status::Critical : Status::Recommended;

        $details = [];
        $problems = [];

        if ($address === '') {
            $problems[] = [$senderProblem, _t(self::class . '.LABEL_NO_ADMIN', self::class . '.LABEL_NO_ADMIN')];
            $details[] = _t(self::class . '.DETAIL_NO_ADMIN', self::class . '.DETAIL_NO_ADMIN');
        } elseif (!Email::is_valid_address($address)) {
            $problems[] = [
                $senderProblem,
                _t(self::class . '.LABEL_INVALID_ADMIN', self::class . '.LABEL_INVALID_ADMIN'),
            ];
            $details[] = _t(self::class . '.DETAIL_ADMIN', self::class . '.DETAIL_ADMIN', ['address' => $address]);
        } else {
            $details[] = _t(self::class . '.DETAIL_ADMIN', self::class . '.DETAIL_ADMIN', ['address' => $address]);
        }

        if ($redirected > 0) {
            if ($live) {
                $problems[] = [
                    Status::Critical,
                    _t(self::class . '.LABEL_REDIRECTED', self::class . '.LABEL_REDIRECTED'),
                ];
                $details[] = _t(
                    self::class . '.DETAIL_REDIRECTED',
                    self::class . '.DETAIL_REDIRECTED',
                    ['count' => $redirected]
                );
            } else {
                $details[] = _t(
                    self::class . '.DETAIL_REDIRECTED_DEV',
                    self::class . '.DETAIL_REDIRECTED_DEV',
                    ['count' => $redirected]
                );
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
            label: $problems[0][1],
            description: $description,
            badge: $badge,
            details: $details,
        );
    }

    /**
     * The default sender: "admin_email" of the Email configuration, as a plain address ("" when there is none).
     */
    protected function getAdminEmail(): string
    {
        $configured = Email::config()->get('admin_email');
        if (is_array($configured)) {
            // ['no-reply@example.com' => 'Example'] is the form that carries a name
            $first = array_key_first($configured);

            return is_string($first) ? trim($first) : '';
        }

        return is_string($configured) ? trim($configured) : '';
    }

    /**
     * Number of addresses all outgoing email is redirected to (SS_SEND_ALL_EMAILS_TO or send_all_emails_to).
     */
    protected function countRedirectAddresses(): int
    {
        return count(Email::getSendAllEmailsTo());
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }
}
