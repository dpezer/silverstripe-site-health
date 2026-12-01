<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\DatabaseProvider;

/**
 * The server info is injected: nothing here opens a database connection.
 */
class DatabaseProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    private function createProvider(?array $server): DatabaseProvider
    {
        return new class ($server) extends DatabaseProvider {
            public function __construct(private ?array $server)
            {
            }

            protected function getServerInfo(): ?array
            {
                return $this->server;
            }

            protected function getDriver(): string
            {
                return 'MySQLDatabase';
            }

            protected function getClientVersion(): string
            {
                return 'mysqlnd 8.3.30';
            }
        };
    }

    public function testItShowsProductAndVersionOfTheServer(): void
    {
        $sections = $this->createProvider([
            'server' => 'mysql',
            'version' => '5.5.5-11.8.6-MariaDB-log',
        ])->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('MariaDB', $fields['database.product']->value);
        $this->assertSame('11.8.6', $fields['database.server_version']->value);
        $this->assertSame('MySQLDatabase', $fields['database.driver']->value);
        $this->assertSame('mysqlnd 8.3.30', $fields['database.client_version']->value);
    }

    public function testWithoutAConnectionTheFieldsSaySoInsteadOfFailing(): void
    {
        $fields = $this->fieldsOf($this->createProvider(null)->getSections());

        $this->assertSame('not available', $fields['database.product']->value);
        $this->assertSame('not available', $fields['database.server_version']->value);
    }

    public function testNoCredentialOrConnectionDetailIsCollected(): void
    {
        $fields = $this->fieldsOf($this->createProvider(['server' => 'mysql', 'version' => '8.0.36'])->getSections());

        $this->assertSame(
            ['database.driver', 'database.product', 'database.server_version', 'database.client_version'],
            array_keys($fields),
            'a new field here must be a deliberate decision: it must not be a host, user, password or database name'
        );
    }
}
