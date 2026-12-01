<?php

namespace Dpws\SiteHealth\Info;

/**
 * One line of the Info screen: a label and a value.
 */
final readonly class InfoField
{
    /**
     * @param string|int|float|bool|array<string, string|int|float|bool> $value What the screen shows. An array is
     *        shown and exported as a list of "name: value" lines, one level deep.
     * @param bool $private Shown on the screen but left out of the export (host names, paths, addresses)
     * @param string|int|float|bool|array<string, string|int|float|bool>|null $debug What the export contains when it
     *        should differ from the screen
     */
    public function __construct(
        public string $label,
        public string|int|float|bool|array $value,
        public bool $private = false,
        public string|int|float|bool|array|null $debug = null,
    ) {
    }

    public function exportValue(): string|int|float|bool|array
    {
        return $this->debug ?? $this->value;
    }
}
