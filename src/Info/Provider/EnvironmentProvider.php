<?php

namespace Dpws\SiteHealth\Info\Provider;

use Dpws\SiteHealth\Info\InfoField;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Environment;

/**
 * The environment variables that matter to a Silverstripe site. Only the variables listed here are looked at, never
 * the whole environment, and each is handled according to how sensitive it is:
 *
 * - `value_variables`: the value is shown and exported
 * - `private_variables`: the value is shown but not exported (host names, paths)
 * - `presence_variables`: only "set" or "not set" is ever shown, for secrets and anything that is a credential
 *
 * MAILER_DSN holds a password, so only its scheme is shown ("smtps").
 */
class EnvironmentProvider extends AbstractProvider
{
    use Configurable;

    /**
     * @config
     * @var string[]
     */
    private static array $value_variables = ['SS_ENVIRONMENT_TYPE', 'SS_DATABASE_CLASS'];

    /**
     * @config
     * @var string[]
     */
    private static array $private_variables = [
        'SS_BASE_URL',
        'SS_ALLOWED_HOSTS',
        'SS_ERROR_LOG',
        'SS_TEMP_PATH',
        'SS_PROTECTED_ASSETS_PATH',
    ];

    /**
     * @config
     * @var string[]
     */
    private static array $presence_variables = [
        'SS_DATABASE_SERVER',
        'SS_DATABASE_PORT',
        'SS_DATABASE_NAME',
        'SS_DATABASE_USERNAME',
        'SS_DATABASE_PASSWORD',
        'SS_DEFAULT_ADMIN_USERNAME',
        'SS_DEFAULT_ADMIN_PASSWORD',
        'SS_TRUSTED_PROXY_IPS',
        'SS_SEND_ALL_EMAILS_TO',
        'SS_SEND_ALL_EMAILS_FROM',
        'SS_OUTBOUND_PROXY',
    ];

    public function getSections(): array
    {
        $fields = [];

        foreach ((array) static::config()->get('value_variables') as $name) {
            $fields[strtolower($name)] = new InfoField($name, $this->getEnv($name) ?? $this->t('NOT_SET'));
        }
        foreach ((array) static::config()->get('private_variables') as $name) {
            $fields[strtolower($name)] = new InfoField($name, $this->getEnv($name) ?? $this->t('NOT_SET'), true);
        }
        foreach ((array) static::config()->get('presence_variables') as $name) {
            $fields[strtolower($name)] = new InfoField(
                $name,
                $this->getEnv($name) !== null ? $this->t('SET') : $this->t('NOT_SET')
            );
        }

        $dsn = $this->getEnv('MAILER_DSN');
        $fields['mailer_dsn'] = new InfoField(
            'MAILER_DSN',
            $dsn !== null ? $this->t('SET_WITH_SCHEME', ['scheme' => $this->getScheme($dsn)]) : $this->t('NOT_SET')
        );

        return [$this->section('environment', $fields, false, true)];
    }

    /**
     * The scheme of a DSN, and nothing else: "smtps" for smtps://user:password@host, "failover" for failover(...).
     */
    private function getScheme(string $dsn): string
    {
        return preg_match('#^([a-z][a-z0-9+.-]*)(?::|\()#i', $dsn, $matches) ? strtolower($matches[1]) : '?';
    }

    protected function getEnv(string $name): ?string
    {
        $value = Environment::getEnv($name);

        return $value === false || $value === null || $value === '' ? null : (string) $value;
    }
}
