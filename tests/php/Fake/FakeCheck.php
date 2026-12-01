<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\Status;
use SilverStripe\Dev\TestOnly;
use Throwable;

class FakeCheck implements HealthCheck, TestOnly
{
    public function __construct(
        private readonly string $id = 'fake',
        private readonly Status $status = Status::Good,
        private readonly ?Throwable $throws = null,
    ) {
    }

    public function getID(): string
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return 'Fake ' . $this->id;
    }

    public function getCategory(): string
    {
        return 'security';
    }

    public function run(): CheckResult
    {
        if ($this->throws) {
            throw $this->throws;
        }

        return new CheckResult($this->id, $this->status, 'Label ' . $this->id);
    }
}
