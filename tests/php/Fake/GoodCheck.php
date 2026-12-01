<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Dev\TestOnly;

class GoodCheck implements HealthCheck, TestOnly
{
    public function getID(): string
    {
        return 'good';
    }

    public function getTitle(): string
    {
        return 'Good';
    }

    public function getCategory(): string
    {
        return 'server';
    }

    public function run(): CheckResult
    {
        return new CheckResult('good', Status::Good, 'All fine');
    }
}
