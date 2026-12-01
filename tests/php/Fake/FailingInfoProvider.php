<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Info\InfoProvider;
use RuntimeException;
use SilverStripe\Dev\TestOnly;

class FailingInfoProvider implements InfoProvider, TestOnly
{
    public function getSections(): array
    {
        throw new RuntimeException('connection to smtp://user:hunter2@mail.example.com failed');
    }
}
