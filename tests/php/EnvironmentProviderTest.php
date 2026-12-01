<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\InfoFormatter;
use Dpws\SiteHealth\Info\Provider\EnvironmentProvider;
use SilverStripe\Core\Config\Config;

class EnvironmentProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    private const SECRET_DSN = 'smtps://mailer-user:hunter2@mail.example.com:465';

    /**
     * @param array<string, string> $env
     * @param string[] $asked Collects the names of the variables that were looked at
     */
    private function createProvider(array $env, array &$asked = []): EnvironmentProvider
    {
        return new class ($env, $asked) extends EnvironmentProvider {
            public function __construct(private array $env, private array &$asked)
            {
            }

            protected function getEnv(string $name): ?string
            {
                $this->asked[] = $name;

                return $this->env[$name] ?? null;
            }
        };
    }

    private function sampleEnvironment(): array
    {
        return [
            'SS_ENVIRONMENT_TYPE' => 'test',
            'SS_DATABASE_CLASS' => 'MySQLDatabase',
            'SS_DATABASE_PASSWORD' => 'hunter2',
            'SS_DATABASE_USERNAME' => 'root',
            'SS_DEFAULT_ADMIN_PASSWORD' => 'admin-pass',
            'SS_BASE_URL' => 'https://secret.example.com',
            'SS_ALLOWED_HOSTS' => 'secret.example.com,www.example.com',
            'SS_ERROR_LOG' => '../logs/site.log',
            'MAILER_DSN' => self::SECRET_DSN,
            'SS_TRUSTED_PROXY_IPS' => '10.0.0.1',
        ];
    }

    public function testSafeValuesAreShownAndSecretsOnlyShowThatTheyAreSet(): void
    {
        $sections = $this->createProvider($this->sampleEnvironment())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('test', $fields['environment.ss_environment_type']->value);
        $this->assertSame('MySQLDatabase', $fields['environment.ss_database_class']->value);
        $this->assertSame('set', $fields['environment.ss_database_password']->value);
        $this->assertSame('set', $fields['environment.ss_default_admin_password']->value);
        $this->assertSame('set', $fields['environment.ss_trusted_proxy_ips']->value);
        $this->assertSame('not set', $fields['environment.ss_outbound_proxy']->value);
    }

    public function testNoSecretAppearsAnywhereNotOnTheScreenAndNotInTheExport(): void
    {
        $sections = $this->createProvider($this->sampleEnvironment())->getSections();

        $everything = json_encode($sections) . InfoFormatter::toText($sections) . InfoFormatter::toJson($sections);
        foreach (['hunter2', 'mailer-user', 'admin-pass', 'root', '10.0.0.1'] as $secret) {
            $this->assertStringNotContainsString($secret, $everything, "$secret must never be collected");
        }
        $this->assertStringNotContainsString('mail.example.com', $everything, 'not even the host of the mail DSN');
    }

    public function testTheMailerDsnShowsOnlyItsScheme(): void
    {
        $fields = $this->fieldsOf($this->createProvider($this->sampleEnvironment())->getSections());
        $this->assertSame('set (smtps)', $fields['environment.mailer_dsn']->value);

        $failoverDsn = 'failover(smtp://a:b@h1 smtp://c:d@h2)';
        $failover = $this->fieldsOf($this->createProvider(['MAILER_DSN' => $failoverDsn])->getSections());
        $this->assertSame('set (failover)', $failover['environment.mailer_dsn']->value);

        $none = $this->fieldsOf($this->createProvider([])->getSections());
        $this->assertSame('not set', $none['environment.mailer_dsn']->value);
    }

    public function testHostNamesAndPathsAreShownOnScreenButLeftOutOfTheExport(): void
    {
        $sections = $this->createProvider($this->sampleEnvironment())->getSections();
        $fields = $this->fieldsOf($sections);

        foreach (['ss_base_url', 'ss_allowed_hosts', 'ss_error_log'] as $name) {
            $this->assertTrue($fields['environment.' . $name]->private, $name);
        }
        $this->assertSame('https://secret.example.com', $fields['environment.ss_base_url']->value);

        $export = InfoFormatter::toText($sections);
        $this->assertStringNotContainsString('secret.example.com', $export);
        $this->assertStringNotContainsString('../logs/site.log', $export);
        $this->assertStringContainsString('ss_environment_type: test', $export);
    }

    public function testOnlyTheListedVariablesAreEverLookedAt(): void
    {
        $asked = [];
        $this->createProvider($this->sampleEnvironment(), $asked)->getSections();

        sort($asked);
        $expected = array_merge(
            (array) Config::inst()->get(EnvironmentProvider::class, 'value_variables'),
            (array) Config::inst()->get(EnvironmentProvider::class, 'private_variables'),
            (array) Config::inst()->get(EnvironmentProvider::class, 'presence_variables'),
            ['MAILER_DSN']
        );
        sort($expected);
        $this->assertSame($expected, $asked, 'the environment is never dumped, only a fixed list is read');
    }

    public function testAProjectCanAddItsOwnVariablesAsPresenceOnly(): void
    {
        Config::modify()->set(EnvironmentProvider::class, 'presence_variables', ['MY_API_TOKEN']);
        Config::modify()->set(EnvironmentProvider::class, 'value_variables', []);
        Config::modify()->set(EnvironmentProvider::class, 'private_variables', []);

        $fields = $this->fieldsOf($this->createProvider(['MY_API_TOKEN' => 'tok-123'])->getSections());

        $this->assertSame('set', $fields['environment.my_api_token']->value);
        $this->assertStringNotContainsString('tok-123', json_encode($fields));
    }

    public function testTheRealEnvironmentIsReadable(): void
    {
        $sections = (new EnvironmentProvider())->getSections();

        $this->assertTranslated($sections);
        $this->assertArrayHasKey('ss_environment_type', $sections[0]->fields);
    }
}
