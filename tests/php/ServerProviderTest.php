<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\ServerProvider;

class ServerProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    public function testItListsTheServerTheDirectivesAndTheExtensions(): void
    {
        $provider = new class extends ServerProvider {
            protected function getIni(string $directive): string|false
            {
                return [
                    'memory_limit' => '256M',
                    'display_errors' => '',
                    'max_input_vars' => '1000',
                ][$directive] ?? false;
            }

            protected function getExtensions(): array
            {
                return ['intl' => '8.3.30', 'mbstring' => '8.3.30'];
            }

            protected function getWebServer(): string
            {
                return 'nginx/1.27';
            }
        };

        $sections = $this->byKey($provider->getSections());
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame(['server', 'php-extensions'], array_keys($sections));
        $this->assertTrue($sections['php-extensions']->showCount);
        $this->assertSame('nginx/1.27', $fields['server.web_server']->value);
        $this->assertSame('memory_limit', $fields['server.ini_memory_limit']->label, 'directives keep their ini name');
        $this->assertSame('256M', $fields['server.ini_memory_limit']->value);
        $this->assertSame('8.3.30', $fields['php-extensions.ext_intl']->value);
    }

    public function testADirectiveThatIsNotSetOrEmptySaysSoInsteadOfShowingFalse(): void
    {
        $provider = new class extends ServerProvider {
            protected function getIni(string $directive): string|false
            {
                return $directive === 'display_errors' ? '' : false;
            }
        };

        $fields = $this->fieldsOf($provider->getSections());

        $this->assertSame('not available', $fields['server.ini_display_errors']->value);
        $this->assertSame('not available', $fields['server.ini_opcache_enable']->value);
    }

    public function testTheRealPhpOfThisRequestIsDescribed(): void
    {
        $sections = (new ServerProvider())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame(PHP_VERSION, $fields['server.php_version']->value);
        $this->assertSame(PHP_SAPI, $fields['server.php_sapi']->value);
        $this->assertArrayHasKey('php-extensions.ext_json', $fields);
        $this->assertArrayHasKey('server.ini_memory_limit', $fields);
    }
}
