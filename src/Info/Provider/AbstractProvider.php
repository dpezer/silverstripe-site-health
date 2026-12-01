<?php

namespace Dpws\SiteHealth\Info\Provider;

use Dpws\SiteHealth\Info\InfoField;
use Dpws\SiteHealth\Info\InfoProvider;
use Dpws\SiteHealth\Info\InfoSection;
use ReflectionClass;

/**
 * Shared helpers for the built-in providers. Labels live in lang/en.yml under the provider's class name, as
 * FIELD_<FIELD KEY> for a field and SECTION_<SECTION KEY> for a section (and SECTION_<KEY>_DESCRIPTION for its text).
 */
abstract class AbstractProvider implements InfoProvider
{
    protected function t(string $key, array $params = []): string
    {
        $entity = $this->entity() . '.' . $key;

        return _t($entity, $entity, $params);
    }

    /**
     * The class whose entry in lang/en.yml holds the labels. A subclass has to provide its own entries, or override
     * this method to point at the class whose entries it wants to reuse. An anonymous class has no entries of its
     * own, so the class it extends is used.
     */
    protected function entity(): string
    {
        $class = static::class;
        while ((new ReflectionClass($class))->isAnonymous()) {
            $class = (string) get_parent_class($class);
        }

        return $class;
    }

    /**
     * @param string|int|float|bool|array<string, string|int|float|bool> $value
     * @param string|int|float|bool|array<string, string|int|float|bool>|null $debug
     */
    protected function field(
        string $key,
        string|int|float|bool|array $value,
        bool $private = false,
        string|int|float|bool|array|null $debug = null
    ): InfoField {
        return new InfoField($this->t('FIELD_' . strtoupper($key)), $value, $private, $debug);
    }

    /**
     * @param array<string, InfoField> $fields
     */
    protected function section(string $key, array $fields, bool $showCount = false, bool $describe = false): InfoSection
    {
        $name = strtoupper(str_replace('-', '_', $key));

        return new InfoSection(
            key: $key,
            label: $this->t('SECTION_' . $name),
            fields: $fields,
            description: $describe ? $this->t('SECTION_' . $name . '_DESCRIPTION') : '',
            showCount: $showCount,
        );
    }

    protected function notAvailable(): string
    {
        return $this->t('NOT_AVAILABLE');
    }
}
