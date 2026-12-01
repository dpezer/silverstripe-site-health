<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Info\Provider\ContentProvider;
use RuntimeException;

/**
 * Every count is a protected method that the tests replace: nothing here reads the database.
 */
class ContentProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    /**
     * @param array<string, int|string|null|callable> $values Result per method; null means "module not installed"
     */
    private function createProvider(array $values): ContentProvider
    {
        return new class ($values) extends ContentProvider {
            public function __construct(private array $values)
            {
            }

            private function value(string $name): mixed
            {
                $value = $this->values[$name] ?? null;

                return is_callable($value) ? $value() : $value;
            }

            protected function countPages(bool $published): ?int
            {
                return $this->value($published ? 'pagesPublished' : 'pages');
            }

            protected function countElementalBlocks(): ?int
            {
                return $this->value('blocks');
            }

            protected function countElementalBlockTypes(): ?int
            {
                return $this->value('blockTypes');
            }

            protected function countFiles(): ?int
            {
                return $this->value('files');
            }

            protected function countFolders(): ?int
            {
                return $this->value('folders');
            }

            protected function countMembers(): int
            {
                return $this->value('members');
            }

            protected function countGroups(): int
            {
                return $this->value('groups');
            }

            protected function countAdministrators(): int
            {
                return $this->value('administrators');
            }

            protected function countLocales(): ?int
            {
                return $this->value('locales');
            }

            protected function getLocaleCodes(): ?string
            {
                return $this->value('localeCodes');
            }
        };
    }

    private function everything(): array
    {
        return [
            'pages' => 42,
            'pagesPublished' => 40,
            'blocks' => 310,
            'blockTypes' => 12,
            'files' => 1200,
            'folders' => 35,
            'members' => 9,
            'groups' => 4,
            'administrators' => 2,
            'locales' => 2,
            'localeCodes' => 'sl_SI, en_GB',
        ];
    }

    public function testItCountsEverythingThatIsInstalled(): void
    {
        $sections = $this->byKey($this->createProvider($this->everything())->getSections());
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertSame(['content'], array_keys($sections));
        $this->assertSame(42, $fields['content.pages']->value);
        $this->assertSame(40, $fields['content.pages_published']->value);
        $this->assertSame(310, $fields['content.elemental_blocks']->value);
        $this->assertSame(12, $fields['content.elemental_block_types']->value);
        $this->assertSame(9, $fields['content.members']->value);
        $this->assertSame(2, $fields['content.administrators']->value);
        $this->assertSame('sl_SI, en_GB', $fields['content.locale_codes']->value);
    }

    public function testCountsForModulesThatAreNotInstalledAreLeftOut(): void
    {
        $values = $this->everything();
        $values['blocks'] = $values['blockTypes'] = $values['locales'] = $values['localeCodes'] = null;

        $fields = $this->fieldsOf($this->createProvider($values)->getSections());

        $this->assertArrayNotHasKey('content.elemental_blocks', $fields);
        $this->assertArrayNotHasKey('content.elemental_block_types', $fields);
        $this->assertArrayNotHasKey('content.locales', $fields);
        $this->assertArrayHasKey('content.pages', $fields);
        $this->assertArrayHasKey('content.members', $fields);
    }

    public function testACountThatFailsSaysSoAndTheOthersStillWork(): void
    {
        $values = $this->everything();
        $values['members'] = static function (): never {
            throw new RuntimeException('SQLSTATE[HY000] access denied for user "root"@"localhost" using password: YES');
        };

        $fields = $this->fieldsOf($this->createProvider($values)->getSections());

        $this->assertSame('could not be read', $fields['content.members']->value);
        $this->assertStringNotContainsString('root', (string) $fields['content.members']->value);
        $this->assertSame(42, $fields['content.pages']->value);
        $this->assertSame(4, $fields['content.groups']->value);
    }

    public function testTheContentCountsAreNotPrivateBecauseTheyAreNotSensitive(): void
    {
        foreach ($this->createProvider($this->everything())->getSections()[0]->fields as $field) {
            $this->assertFalse($field->private);
        }
    }
}
