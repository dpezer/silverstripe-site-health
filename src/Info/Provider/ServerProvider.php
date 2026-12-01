<?php

namespace Dpws\SiteHealth\Info\Provider;

use Dpws\SiteHealth\Info\InfoField;

/**
 * The server and the PHP that runs the site: the PHP of this web request, which is often not the one on the
 * command line.
 */
class ServerProvider extends AbstractProvider
{
    /**
     * php.ini directives that matter for a Silverstripe site. Shown under their own names.
     *
     * @var string[]
     */
    private const DIRECTIVES = [
        'memory_limit',
        'max_execution_time',
        'max_input_time',
        'max_input_vars',
        'upload_max_filesize',
        'post_max_size',
        'file_uploads',
        'max_file_uploads',
        'display_errors',
        'error_reporting',
        'date.timezone',
        'default_socket_timeout',
        'opcache.enable',
        'opcache.memory_consumption',
        'opcache.validate_timestamps',
        'realpath_cache_size',
        'disable_functions',
    ];

    public function getSections(): array
    {
        $fields = [
            'os' => $this->field('os', $this->getOs()),
            'architecture' => $this->field('architecture', $this->getArchitecture()),
            'web_server' => $this->field('web_server', $this->getWebServer()),
            'php_version' => $this->field('php_version', $this->getPhpVersion()),
            'php_sapi' => $this->field('php_sapi', $this->getSapi()),
            'curl_version' => $this->field('curl_version', $this->getCurlVersion()),
            'openssl_version' => $this->field('openssl_version', $this->getOpenSslVersion()),
            'icu_version' => $this->field('icu_version', $this->getIcuVersion()),
            'opcache' => $this->field('opcache', $this->hasOpcache()),
        ];

        // The directive names are technical and shown as they are written in php.ini
        foreach (self::DIRECTIVES as $directive) {
            $value = $this->getIni($directive);
            $fields['ini_' . str_replace('.', '_', $directive)] = new InfoField(
                $directive,
                $value === false || $value === '' ? $this->notAvailable() : $value
            );
        }

        $extensions = [];
        foreach ($this->getExtensions() as $name => $version) {
            $extensions['ext_' . strtolower($name)] = new InfoField($name, $version);
        }

        return [
            $this->section('server', $fields),
            $this->section('php-extensions', $extensions, true),
        ];
    }

    protected function getOs(): string
    {
        return PHP_OS_FAMILY;
    }

    protected function getArchitecture(): string
    {
        return php_uname('m');
    }

    protected function getWebServer(): string
    {
        $software = $_SERVER['SERVER_SOFTWARE'] ?? null;

        return is_string($software) && $software !== '' ? $software : $this->notAvailable();
    }

    protected function getPhpVersion(): string
    {
        return PHP_VERSION;
    }

    protected function getSapi(): string
    {
        return PHP_SAPI;
    }

    protected function getCurlVersion(): string
    {
        return function_exists('curl_version') ? (string) (curl_version()['version'] ?? '') : $this->notAvailable();
    }

    protected function getOpenSslVersion(): string
    {
        return function_exists('curl_version') ? (string) (curl_version()['ssl_version'] ?? '') : $this->notAvailable();
    }

    protected function getIcuVersion(): string
    {
        return defined('INTL_ICU_VERSION') ? INTL_ICU_VERSION : $this->notAvailable();
    }

    protected function hasOpcache(): bool
    {
        return function_exists('opcache_get_status') && filter_var(
            $this->getIni('opcache.enable'),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    protected function getIni(string $directive): string|false
    {
        return ini_get($directive);
    }

    /**
     * @return array<string, string> Extension name => version, sorted by name
     */
    protected function getExtensions(): array
    {
        $extensions = [];
        foreach (get_loaded_extensions() as $name) {
            $extensions[$name] = (string) (phpversion($name) ?: '');
        }
        ksort($extensions, SORT_NATURAL | SORT_FLAG_CASE);

        return $extensions;
    }
}
