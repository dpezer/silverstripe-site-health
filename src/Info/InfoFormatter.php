<?php

namespace Dpws\SiteHealth\Info;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns sections into the two export formats. Private fields are never exported.
 */
final class InfoFormatter
{
    /**
     * Plain text in a code fence, ready to paste into an issue or an email:
     *
     * <pre>
     * ### server (3) ###
     *
     * php_version: 8.3.30
     * </pre>
     *
     * @param array<string, InfoSection> $sections
     */
    public static function toText(array $sections): string
    {
        $text = "```\n";
        foreach ($sections as $section) {
            $fields = $section->exportableFields();
            if (!$fields) {
                continue;
            }

            $text .= sprintf("### %s%s ###\n\n", $section->key, $section->showCount ? ' (' . count($fields) . ')' : '');
            foreach ($fields as $key => $field) {
                $text .= $key . ': ' . self::formatValue($field->exportValue()) . "\n";
            }
            $text .= "\n";
        }

        return $text . '```';
    }

    /**
     * @param array<string, InfoSection> $sections
     * @return array{generated_at: string, sections: array<string, array{label: string, fields: array<string, mixed>}>}
     */
    public static function toArray(array $sections, ?DateTimeImmutable $generatedAt = null): array
    {
        $generatedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $export = [];
        foreach ($sections as $section) {
            $fields = $section->exportableFields();
            if (!$fields) {
                continue;
            }

            $export[$section->key] = [
                'label' => $section->label,
                'fields' => array_map(static fn (InfoField $field) => $field->exportValue(), $fields),
            ];
        }

        return ['generated_at' => $generatedAt->format(DATE_ATOM), 'sections' => $export];
    }

    /**
     * @param array<string, InfoSection> $sections
     */
    public static function toJson(array $sections, ?DateTimeImmutable $generatedAt = null): string
    {
        return (string) json_encode(
            self::toArray($sections, $generatedAt),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    private static function formatValue(string|int|float|bool|array $value): string
    {
        if (is_array($value)) {
            $lines = '';
            foreach ($value as $name => $item) {
                $lines .= sprintf("\n\t%s: %s", $name, is_bool($item) ? ($item ? 'true' : 'false') : $item);
            }

            return $lines !== '' ? $lines : 'undefined';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        // An empty value is written out so it is clear it was read and found empty
        if ($value === '') {
            return 'undefined';
        }

        return (string) $value;
    }
}
