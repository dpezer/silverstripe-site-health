<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\SilverstripeProvider;
use SilverStripe\Core\Config\Config;
use SilverStripe\View\SSViewer;

class SilverstripeProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    public function testItShowsVersionsEnvironmentAndLocale(): void
    {
        $provider = new class extends SilverstripeProvider {
            protected function getVersion(string $package): string
            {
                return [
                    'silverstripe/framework' => '6.3.12',
                    'silverstripe/cms' => '6.3.1',
                ][$package] ?? 'not installed';
            }

            protected function getEnvironmentType(): string
            {
                return 'test';
            }

            protected function isHttps(): bool
            {
                return true;
            }

            protected function getLocale(): string
            {
                return 'sl_SI';
            }

            protected function getThemes(): array
            {
                return ['$public', 'mytheme', '$default'];
            }

            protected function getAdminUrl(): string
            {
                return 'secret-admin/';
            }
        };

        $sections = $provider->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame('6.3.12', $fields['silverstripe.framework_version']->value);
        $this->assertSame('6.3.1', $fields['silverstripe.cms_version']->value);
        $this->assertSame('test', $fields['silverstripe.environment_type']->value);
        $this->assertTrue($fields['silverstripe.https']->value);
        $this->assertSame('sl_SI', $fields['silverstripe.locale']->value);
        $this->assertSame('$public, mytheme, $default', $fields['silverstripe.themes']->value);
    }

    public function testACustomAdminUrlIsPrivate(): void
    {
        $fields = $this->fieldsOf((new SilverstripeProvider())->getSections());

        $this->assertTrue($fields['silverstripe.admin_url']->private);
        $this->assertFalse($fields['silverstripe.framework_version']->private);
    }

    public function testTheRealValuesAreReadable(): void
    {
        $sections = (new SilverstripeProvider())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $fields['silverstripe.framework_version']->value);
        $this->assertSame(RESOURCES_DIR, $fields['silverstripe.resources_dir']->value);
    }

    public function testThemesAreTheOnesOfTheWebsiteEvenWhileTheCmsHasSwitchedToItsOwn(): void
    {
        Config::modify()->set(SSViewer::class, 'themes', ['$public', 'mytheme', '$default']);
        // This is what LeftAndMain does for every request in the CMS
        SSViewer::set_themes(['silverstripe/admin:cms-forms', '$default']);

        try {
            $fields = $this->fieldsOf((new SilverstripeProvider())->getSections());
        } finally {
            SSViewer::set_themes([]);
        }

        $this->assertSame('$public, mytheme, $default', $fields['silverstripe.themes']->value);
    }
}
