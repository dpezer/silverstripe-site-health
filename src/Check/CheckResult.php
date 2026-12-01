<?php

namespace Dpws\SiteHealth\Check;

/**
 * Outcome of a single {@link HealthCheck}. All strings are plain text (escaped by the template).
 */
final readonly class CheckResult
{
    /**
     * @param string $check ID of the check that produced this result
     * @param string $label Short headline, e.g. "The site runs in live mode"
     * @param string $description Why it matters and what was found
     * @param string $badge Text of the badge next to the label. Leave it empty to show the category of the check
     * @param array<int, array{title: string, url: string}> $actions Links that help resolve the issue
     * @param string[] $details Facts behind the verdict, shown as a list (e.g. "Installed: PHP 8.3.30")
     */
    public function __construct(
        public string $check,
        public Status $status,
        public string $label,
        public string $description = '',
        public string $badge = '',
        public array $actions = [],
        public array $details = [],
    ) {
    }
}
