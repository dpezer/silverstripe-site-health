<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\Category;
use Dpws\SiteHealth\Check\CheckRegistry;
use Dpws\SiteHealth\Tests\Fake\FakeCheck;
use Dpws\SiteHealth\Tests\Fake\NotACheck;
use Dpws\SiteHealth\Tests\Fake\OtherFakeCheck;
use InvalidArgumentException;
use SilverStripe\Core\Config\Config;

class CheckRegistryTest extends HealthTestCase
{
    public function testChecksAreKeyedByIdInConfiguredOrder(): void
    {
        Config::modify()->set(CheckRegistry::class, 'checks', [OtherFakeCheck::class, FakeCheck::class]);
        Config::modify()->set(CheckRegistry::class, 'disabled_checks', []);

        $this->assertSame(['other', 'fake'], array_keys(CheckRegistry::singleton()->getChecks()));
    }

    public function testChecksCanBeDisabledByClassNameOrId(): void
    {
        Config::modify()->set(CheckRegistry::class, 'checks', [OtherFakeCheck::class, FakeCheck::class]);

        Config::modify()->set(CheckRegistry::class, 'disabled_checks', [OtherFakeCheck::class]);
        $this->assertSame(['fake'], array_keys(CheckRegistry::singleton()->getChecks()));

        Config::modify()->set(CheckRegistry::class, 'disabled_checks', ['fake']);
        $this->assertSame(['other'], array_keys(CheckRegistry::singleton()->getChecks()));
    }

    public function testTheShippedConfigurationLoadsEveryCheckWithATitleAndACategory(): void
    {
        $configured = (array) Config::inst()->get(CheckRegistry::class, 'checks');
        $checks = CheckRegistry::singleton()->getChecks();

        $this->assertGreaterThanOrEqual(19, count($checks));
        $this->assertCount(count($configured), $checks, 'no check is registered twice or silently dropped');

        foreach ($checks as $id => $check) {
            $this->assertSame($id, $check->getID());
            $this->assertStringNotContainsString('.TITLE', $check->getTitle(), "$id has a translated title");
            $category = $check->getCategory();
            $this->assertNotSame('', $category);
            $this->assertStringNotContainsString(
                'Category.',
                Category::label($category),
                "$id uses category \"$category\", which needs a translation"
            );
        }
    }

    public function testClassThatIsNotAHealthCheckIsRejected(): void
    {
        Config::modify()->set(CheckRegistry::class, 'checks', [NotACheck::class]);
        Config::modify()->set(CheckRegistry::class, 'disabled_checks', []);

        $this->expectException(InvalidArgumentException::class);
        CheckRegistry::singleton()->getChecks();
    }
}
