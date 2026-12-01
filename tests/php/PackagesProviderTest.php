<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\PackagesProvider;

class PackagesProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    public function testEveryPackageIsListedOnceInTheFirstGroupThatFits(): void
    {
        $provider = new class extends PackagesProvider {
            protected function getInstalledPackages(): array
            {
                return [
                    'dev/tool' => ['version' => '1.0.0', 'dev' => true],
                    'direct/dev-tool' => ['version' => '2.0.0', 'dev' => true],
                    'direct/module' => ['version' => '3.0.0', 'dev' => false],
                    'silverstripe/framework' => ['version' => '6.3.12', 'dev' => false],
                    'symfony/yaml' => ['version' => '7.0.0', 'dev' => false],
                ];
            }

            protected function getDirectRequirements(): array
            {
                return ['direct/module', 'direct/dev-tool'];
            }

            protected function getPackagesOfTypes(array $types): array
            {
                return ['direct/module', 'silverstripe/framework'];
            }
        };

        $sections = $this->byKey($provider->getSections());

        $this->assertTranslated($sections);
        $this->assertSame(
            ['packages-direct', 'packages-silverstripe', 'packages-other', 'packages-dev'],
            array_keys($sections)
        );
        $this->assertSame(['direct/module'], array_keys($sections['packages-direct']->fields), 'direct beats the type');
        $this->assertSame(['silverstripe/framework'], array_keys($sections['packages-silverstripe']->fields));
        $this->assertSame(['symfony/yaml'], array_keys($sections['packages-other']->fields));
        $this->assertSame(['dev/tool', 'direct/dev-tool'], array_keys($sections['packages-dev']->fields));
        $this->assertSame('6.3.12', $sections['packages-silverstripe']->fields['silverstripe/framework']->value);

        $all = [];
        foreach ($sections as $section) {
            $all = array_merge($all, array_keys($section->fields));
        }
        $this->assertSame($all, array_unique($all), 'no package appears in two groups');
    }

    public function testEmptyGroupsAreLeftOutAndEveryGroupShowsACount(): void
    {
        $provider = new class extends PackagesProvider {
            protected function getInstalledPackages(): array
            {
                return ['a/one' => ['version' => '1.0.0', 'dev' => false]];
            }

            protected function getDirectRequirements(): array
            {
                return [];
            }

            protected function getPackagesOfTypes(array $types): array
            {
                return [];
            }
        };

        $sections = $this->byKey($provider->getSections());

        $this->assertSame(['packages-other'], array_keys($sections));
        $this->assertTrue($sections['packages-other']->showCount);
    }

    public function testTheRealInstallationIsReadWithoutTheRootPackage(): void
    {
        $sections = (new PackagesProvider())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertArrayHasKey('packages-direct.silverstripe/framework', $fields);
        $this->assertArrayHasKey('packages-dev.phpunit/phpunit', $fields);
        $this->assertArrayNotHasKey('packages-other.dpezer/silverstripe-site-health', $fields);
        $this->assertArrayNotHasKey(
            'packages-direct.dpezer/silverstripe-site-health',
            $fields,
            'the root is not a package'
        );
    }
}
