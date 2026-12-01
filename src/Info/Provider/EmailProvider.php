<?php

namespace Dpws\SiteHealth\Info\Provider;

use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Throwable;

/**
 * How email leaves the site. The kind of transport ("smtps") is exported. Its address ("smtps://host:port", which never
 * contains credentials) only identifies the mail server, so it stays on the screen.
 */
class EmailProvider extends AbstractProvider
{
    public function getSections(): array
    {
        $address = $this->getTransportName();
        $fields = ['transport' => $this->field(
            'transport',
            $address === null ? $this->t('INVALID') : $this->kindOf($address)
        )];
        if ($address !== null) {
            $fields['transport_address'] = $this->field('transport_address', $address, true);
        }
        $fields['dsn_configured'] = $this->field('dsn_configured', $this->isDsnConfigured());
        $fields['default_sender'] = $this->field('default_sender', $this->getDefaultSender(), true);
        $fields['redirected_to'] = $this->field('redirected_to', $this->countRedirectAddresses());

        return [$this->section('email', $fields)];
    }

    /**
     * "smtps://host:port" becomes "smtps" and "failover(smtp://a smtp://b)" becomes "failover".
     */
    private function kindOf(string $address): string
    {
        return preg_match('/^[a-z][a-z0-9+.-]*(?=:|\()/i', $address, $match) ? $match[0] : $this->notAvailable();
    }

    /**
     * @return string|null Null when the DSN cannot be turned into a transport. The exception message is not used: it
     *         contains the whole DSN, password included.
     */
    protected function getTransportName(): ?string
    {
        try {
            return (string) Injector::inst()->get(TransportInterface::class);
        } catch (Throwable) {
            return null;
        }
    }

    protected function isDsnConfigured(): bool
    {
        return (string) Environment::getEnv('MAILER_DSN') !== '';
    }

    protected function getDefaultSender(): string
    {
        $configured = Email::config()->get('admin_email');
        if (is_array($configured)) {
            $configured = array_key_first($configured);
        }

        return is_string($configured) && $configured !== '' ? $configured : $this->notAvailable();
    }

    protected function countRedirectAddresses(): int
    {
        return count(Email::getSendAllEmailsTo());
    }
}
