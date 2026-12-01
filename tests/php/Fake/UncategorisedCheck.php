<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Dev\TestOnly;

class UncategorisedCheck implements HealthCheck, TestOnly
{
    public function getID(): string
    {
        return 'uncategorised';
    }

    public function getTitle(): string
    {
        return 'Uncategorised';
    }

    public function getCategory(): string
    {
        return '';
    }

    public function run(): CheckResult
    {
        return new CheckResult('uncategorised', Status::Good, 'Fine');
    }
}
