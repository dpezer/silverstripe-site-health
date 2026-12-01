<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Version\Versions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VersionsTest extends TestCase
{
    public function testStableDropsBranchesAndPreReleasesAndStripsThePrefix(): void
    {
        $this->assertSame(
            ['6.3.12', '5.4.2'],
            Versions::stable(['6.3.12', 'dev-main', '6.4.0-beta1', 'v5.4.2', '6.x-dev', '6.3.12', '6.4.0RC1'])
        );
    }

    public function testLatestComparesNumericallyNotAlphabetically(): void
    {
        $versions = ['6.3.9', '6.3.12', '6.10.0', '5.4.20', '6.2.30'];

        $this->assertSame('6.10.0', Versions::latest($versions));
        $this->assertSame('6.10.0', Versions::latest($versions, 6));
        $this->assertSame('5.4.20', Versions::latest($versions, 5));
        $this->assertSame('6.3.12', Versions::latest($versions, 6, 3));
        $this->assertNull(Versions::latest($versions, 7));
        $this->assertNull(Versions::latest([]));
    }

    #[DataProvider('provideStability')]
    public function testIsStable(string $version, bool $expected): void
    {
        $this->assertSame($expected, Versions::isStable($version));
    }

    public static function provideStability(): array
    {
        return [
            ['6.3.12', true],
            ['v6.3.12', true],
            ['v1.6', true],
            ['1.2.3.4', true],
            ['dev-main', false],
            ['6.3.x-dev', false],
            ['6.4.0-rc1', false],
            ['6', false],
        ];
    }

    public function testShortVersionsArePaddedSoTheyCompareCorrectly(): void
    {
        $this->assertSame('1.6.0', Versions::normalize('v1.6'));
        $this->assertSame('1.2.3.4', Versions::normalize('1.2.3.4'));
        $this->assertNull(Versions::normalize('dev-main'));
        // Without padding version_compare('1.6', '1.6.0') says "older", which would be a false "update available"
        $this->assertSame('1.6.0', Versions::latest(['1.6', '1.6.0', 'v1.5']));
        $this->assertSame(['1.6.0'], Versions::stable(['1.6', 'v1.6.0']));
    }

    public function testMajorAndMinor(): void
    {
        $this->assertSame(6, Versions::major('6.3.12'));
        $this->assertSame(3, Versions::minor('6.3.12'));
        $this->assertSame(5, Versions::major('v5.4.2'));
    }
}
