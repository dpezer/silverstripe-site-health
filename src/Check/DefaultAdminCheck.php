<?php

namespace Dpws\SiteHealth\Check;

use SilverStripe\Control\Director;
use SilverStripe\Security\DefaultAdminService;

/**
 * SS_DEFAULT_ADMIN_USERNAME / SS_DEFAULT_ADMIN_PASSWORD are meant for development and for bootstrapping the
 * first real admin account. They should not stay configured on a live site.
 */
class DefaultAdminCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'default_admin';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SECURITY;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');

        if (!$this->hasDefaultAdmin()) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_NONE', self::class . '.LABEL_NONE'),
                description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION'),
                badge: $badge,
            );
        }

        if ($this->isLive()) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Critical,
                label: _t(self::class . '.LABEL_LIVE', self::class . '.LABEL_LIVE'),
                description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION'),
                badge: $badge,
            );
        }

        return new CheckResult(
            check: $this->getID(),
            status: Status::Good,
            label: _t(self::class . '.LABEL_NON_LIVE', self::class . '.LABEL_NON_LIVE'),
            description: _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION'),
            badge: $badge,
        );
    }

    protected function hasDefaultAdmin(): bool
    {
        return DefaultAdminService::hasDefaultAdmin();
    }

    protected function isLive(): bool
    {
        return Director::isLive();
    }
}
