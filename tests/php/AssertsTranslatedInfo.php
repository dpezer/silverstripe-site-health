<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\InfoSection;

/**
 * A label that has no entry in lang/en.yml comes back as its own key ("...Provider.FIELD_X"), which shows up on the
 * screen as a code. These tests would not notice it, so they check.
 */
trait AssertsTranslatedInfo
{
    /**
     * @param InfoSection[] $sections
     */
    protected function assertTranslated(array $sections): void
    {
        $this->assertNotEmpty($sections);
        foreach ($sections as $section) {
            $this->assertDoesNotMatchRegularExpression('/\.(FIELD|SECTION)_/', $section->label, $section->key);
            $this->assertDoesNotMatchRegularExpression('/\.SECTION_/', $section->description, $section->key);
            foreach ($section->fields as $key => $field) {
                $this->assertDoesNotMatchRegularExpression('/\.(FIELD|SECTION)_/', $field->label, "$section->key.$key");
                if (is_string($field->value)) {
                    $this->assertDoesNotMatchRegularExpression(
                        '/Provider\.[A-Z_]+$/',
                        $field->value,
                        "$section->key.$key"
                    );
                }
            }
        }
    }

    /**
     * @param InfoSection[] $sections
     * @return array<string, \Dpws\SiteHealth\Info\InfoField> All fields of all sections, keyed "section.field"
     */
    protected function fieldsOf(array $sections): array
    {
        $fields = [];
        foreach ($sections as $section) {
            foreach ($section->fields as $key => $field) {
                $fields[$section->key . '.' . $key] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param InfoSection[] $sections
     * @return array<string, InfoSection>
     */
    protected function byKey(array $sections): array
    {
        $keyed = [];
        foreach ($sections as $section) {
            $keyed[$section->key] = $section;
        }

        return $keyed;
    }
}
