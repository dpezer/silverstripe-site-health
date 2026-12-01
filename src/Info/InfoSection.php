<?php

namespace Dpws\SiteHealth\Info;

/**
 * A titled group of {@link InfoField}s, for example "Server".
 */
final readonly class InfoSection
{
    /**
     * @param string $key Stable machine name used in the export, e.g. "server"
     * @param array<string, InfoField> $fields Keyed by a stable machine name used in the export
     * @param bool $showCount Show the number of fields next to the title, for long lists such as packages
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $fields,
        public string $description = '',
        public bool $showCount = false,
    ) {
    }

    /**
     * The fields that go into the export: everything that is not private.
     *
     * @return array<string, InfoField>
     */
    public function exportableFields(): array
    {
        return array_filter($this->fields, static fn (InfoField $field) => !$field->private);
    }
}
