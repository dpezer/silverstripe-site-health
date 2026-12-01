<?php

namespace Dpws\SiteHealth\Check;

/**
 * Categories checks are grouped into on the dashboard. A check returns one of these keys from
 * {@link HealthCheck::getCategory()}.
 *
 * Another module can use its own key. Its label is looked up as "Dpws\SiteHealth\Check\Category.<key>" in the
 * translations, so add that entry to the module's lang file.
 */
final class Category
{
    public const SECURITY = 'security';

    /**
     * Silverstripe itself and the Composer packages around it.
     */
    public const CMS = 'cms';

    /**
     * PHP and the server it runs on.
     */
    public const SERVER = 'server';

    public const DATABASE = 'database';

    public const EMAIL = 'email';

    public const FILES = 'files';

    public const PERFORMANCE = 'performance';

    public static function label(string $category): string
    {
        return _t(self::class . '.' . $category, self::class . '.' . $category);
    }
}
