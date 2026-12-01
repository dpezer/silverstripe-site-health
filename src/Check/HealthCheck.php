<?php

namespace Dpws\SiteHealth\Check;

/**
 * A single site health check. Register implementations in YAML:
 *
 * <code>
 * Dpws\SiteHealth\Check\CheckRegistry:
 *   checks:
 *     - MyVendor\MyModule\MyCheck
 * </code>
 *
 * Checks must not write anything and should be cheap. Do not use raw SQL; use the ORM or framework APIs.
 */
interface HealthCheck
{
    /**
     * Unique, stable ID. Prefix it with your module slug to avoid collisions.
     */
    public function getID(): string;

    /**
     * Human readable name of what is being checked (translated).
     */
    public function getTitle(): string;

    /**
     * Dashboard category, one of the {@link Category} constants or a key of your own.
     */
    public function getCategory(): string;

    public function run(): CheckResult;
}
