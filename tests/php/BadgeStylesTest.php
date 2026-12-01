<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\Category;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A category that is added to the module without a colour would silently fall back to the grey badge.
 */
class BadgeStylesTest extends TestCase
{
    public function testEveryBuiltInCategoryHasABadgeColour(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/client/dist/styles/site-health.css');
        $categories = (new ReflectionClass(Category::class))->getConstants();

        $this->assertNotEmpty($categories);
        foreach ($categories as $key) {
            $this->assertStringContainsString('.site-health__badge--' . $key . ' {', $css, "no colour for $key");
        }
    }
}
