<?php

namespace Dpws\SiteHealth\Info\Provider;

use Dpws\SiteHealth\Check\DatabaseVersionCheck;
use SilverStripe\Core\Environment;
use SilverStripe\ORM\DB;
use Throwable;

/**
 * The database server: product and version, read from the connection that is already open. No SQL is run, and the
 * host, user name, password and database name are never collected.
 */
class DatabaseProvider extends AbstractProvider
{
    public function getSections(): array
    {
        $server = $this->getServerInfo();
        $parsed = $server !== null ? DatabaseVersionCheck::parseServer($server['server'], $server['version']) : null;

        return [
            $this->section('database', [
                'driver' => $this->field('driver', $this->getDriver()),
                'product' => $this->field(
                    'product',
                    $parsed !== null ? DatabaseVersionCheck::displayName($parsed['product']) : $this->notAvailable()
                ),
                'server_version' => $this->field(
                    'server_version',
                    $parsed['version'] ?? $this->notAvailable()
                ),
                'client_version' => $this->field('client_version', $this->getClientVersion()),
            ]),
        ];
    }

    /**
     * @return array{server: string, version: string}|null Null when there is no database connection
     */
    protected function getServerInfo(): ?array
    {
        try {
            $connection = DB::get_conn();

            return [
                'server' => (string) $connection->getDatabaseServer(),
                'version' => (string) $connection->getVersion(),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    protected function getDriver(): string
    {
        return (string) (Environment::getEnv('SS_DATABASE_CLASS') ?: $this->notAvailable());
    }

    protected function getClientVersion(): string
    {
        return function_exists('mysqli_get_client_info') ? mysqli_get_client_info() : $this->notAvailable();
    }
}
