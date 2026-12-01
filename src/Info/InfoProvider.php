<?php

namespace Dpws\SiteHealth\Info;

/**
 * Supplies sections for the Info screen. Register implementations in YAML:
 *
 * <code>
 * Dpws\SiteHealth\Info\InfoRegistry:
 *   providers:
 *     - MyVendor\MyModule\MyInfoProvider
 * </code>
 *
 * Collect only what you choose to show: never dump an environment or a configuration array. A value that is a
 * secret must not be read at all, and a value that is only sensitive (a host name, a path, an address) belongs in a
 * field marked private, which is shown on the screen and left out of the export.
 */
interface InfoProvider
{
    /**
     * @return InfoSection[]
     */
    public function getSections(): array;
}
