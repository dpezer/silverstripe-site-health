<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\Status;

class OtherFakeCheck extends FakeCheck
{
    public function __construct()
    {
        parent::__construct('other', Status::Critical);
    }
}
