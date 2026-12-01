<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\DefaultAdminCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class DefaultAdminCheckTest extends HealthTestCase
{
    public static function provideStatuses(): array
    {
        return [
            'no default admin' => [false, true, Status::Good],
            'no default admin, not live' => [false, false, Status::Good],
            'default admin on a live site' => [true, true, Status::Critical],
            'default admin on dev or test' => [true, false, Status::Good],
        ];
    }

    #[DataProvider('provideStatuses')]
    public function testStatus(bool $hasDefaultAdmin, bool $isLive, Status $expected): void
    {
        $check = new class ($hasDefaultAdmin, $isLive) extends DefaultAdminCheck {
            public function __construct(private bool $hasAdmin, private bool $live)
            {
            }

            protected function hasDefaultAdmin(): bool
            {
                return $this->hasAdmin;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }
        };

        $this->assertSame($expected, $check->run()->status);
    }
}
