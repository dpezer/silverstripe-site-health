<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Dev\TestOnly;

class XssCheck implements HealthCheck, TestOnly
{
    public function getID(): string
    {
        return 'xss';
    }

    public function getTitle(): string
    {
        return 'XSS';
    }

    public function getCategory(): string
    {
        return 'security';
    }

    public function run(): CheckResult
    {
        return new CheckResult(
            check: 'xss',
            status: Status::Critical,
            label: '<script>alert(1)</script>',
            description: 'Description',
            badge: 'Security',
            actions: [['title' => 'Fix it', 'url' => 'https://example.com/?a="b"&c=d']],
        );
    }
}
