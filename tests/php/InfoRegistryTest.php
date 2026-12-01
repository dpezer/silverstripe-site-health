<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\InfoCollector;
use Dpws\SiteHealth\Info\InfoRegistry;
use Dpws\SiteHealth\Tests\Fake\FailingInfoProvider;
use Dpws\SiteHealth\Tests\Fake\FakeInfoProvider;
use Dpws\SiteHealth\Tests\Fake\NotACheck;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Config\Config;

class InfoRegistryTest extends HealthTestCase
{
    public function testProvidersComeInTheConfiguredOrderAndCanBeDisabled(): void
    {
        Config::modify()->set(InfoRegistry::class, 'providers', [FailingInfoProvider::class, FakeInfoProvider::class]);
        Config::modify()->set(InfoRegistry::class, 'disabled_providers', []);
        $this->assertSame(
            [FailingInfoProvider::class, FakeInfoProvider::class],
            array_keys(InfoRegistry::singleton()->getProviders())
        );

        Config::modify()->set(InfoRegistry::class, 'disabled_providers', [FailingInfoProvider::class]);
        $this->assertSame([FakeInfoProvider::class], array_keys(InfoRegistry::singleton()->getProviders()));
    }

    public function testAClassThatIsNotAProviderIsRejected(): void
    {
        Config::modify()->set(InfoRegistry::class, 'providers', [NotACheck::class]);
        Config::modify()->set(InfoRegistry::class, 'disabled_providers', []);

        $this->expectException(InvalidArgumentException::class);
        InfoRegistry::singleton()->getProviders();
    }

    public function testTheShippedConfigurationListsTheTenBuiltInProviders(): void
    {
        $providers = InfoRegistry::singleton()->getProviders();

        $this->assertCount(10, $providers);
        $this->assertSame(array_keys($providers), array_unique(array_keys($providers)));
    }

    public function testAFailingProviderBecomesASectionAndItsMessageOnlyGoesToTheLog(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('FailingInfoProvider'));

        $sections = (new InfoCollector($logger))->collect([new FailingInfoProvider(), new FakeInfoProvider()]);

        $this->assertSame(['error-failinginfoprovider', 'fake'], array_keys($sections));
        $failed = $sections['error-failinginfoprovider'];
        $shown = $failed->label . implode(' ', array_map(static fn ($f) => $f->label . $f->value, $failed->fields));
        $this->assertStringNotContainsString('hunter2', $shown, 'the exception message can hold a password');
        $this->assertStringContainsString('could not be read', $shown);
    }

    public function testALaterSectionWithTheSameKeyReplacesAnEarlierOne(): void
    {
        $sections = (new InfoCollector())->collect([new FakeInfoProvider(), new FakeInfoProvider()]);

        $this->assertCount(1, $sections);
    }
}
