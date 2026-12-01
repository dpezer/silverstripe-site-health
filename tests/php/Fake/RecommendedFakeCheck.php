<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\Status;

class RecommendedFakeCheck extends FakeCheck
{
    public function __construct()
    {
        parent::__construct('recommended', Status::Recommended);
    }
}
