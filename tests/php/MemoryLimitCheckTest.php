<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\MemoryLimitCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class MemoryLimitCheckTest extends HealthTestCase
{
    public static function provideLimits(): array
    {
        return [
            'plenty' => ['128M', Status::Good],
            'exactly the minimum' => ['48M', Status::Good],
            'minimum written in kilobytes' => ['49152K', Status::Good],
            'one byte under' => ['50331647', Status::Critical],
            'below the minimum' => ['32M', Status::Critical],
            'gigabytes' => ['1G', Status::Good],
            'lowercase suffix' => ['64m', Status::Good],
            'unlimited' => ['-1', Status::Good],
            'cannot be interpreted' => ['lots', Status::Recommended],
            'empty' => ['', Status::Recommended],
        ];
    }

    #[DataProvider('provideLimits')]
    public function testStatus(string $limit, Status $expected): void
    {
        $check = new class ($limit) extends MemoryLimitCheck {
            public function __construct(private string $limit)
            {
            }

            protected function getMemoryLimit(): string
            {
                return $this->limit;
            }
        };

        $this->assertSame($expected, $check->run()->status);
    }

    public function testToBytes(): void
    {
        $this->assertSame(134217728, MemoryLimitCheck::toBytes('128M'));
        $this->assertSame(1073741824, MemoryLimitCheck::toBytes('1G'));
        $this->assertSame(512 * 1024, MemoryLimitCheck::toBytes('512K'));
        $this->assertSame(-1, MemoryLimitCheck::toBytes('-1'));
        $this->assertNull(MemoryLimitCheck::toBytes('12 parsecs'));
    }
}
