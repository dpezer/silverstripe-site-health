<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Dev\TestOnly;

/**
 * A check from another module: its own category key (with characters that must not reach a CSS class) and its own
 * badge text.
 */
class CustomBadgeCheck implements HealthCheck, TestOnly
{
    public function getID(): string
    {
        return 'custom_badge';
    }

    public function getTitle(): string
    {
        return 'Custom badge';
    }

    public function getCategory(): string
    {
        return 'My Module!"><b>';
    }

    public function run(): CheckResult
    {
        return new CheckResult('custom_badge', Status::Good, 'Fine', badge: 'Custom text');
    }
}
