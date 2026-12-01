<?php

namespace Dpws\SiteHealth\Info\Provider;

use DNADesign\Elemental\Models\BaseElement;
use Dpws\SiteHealth\Info\InfoField;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Folder;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\Model\Locale;
use Throwable;

/**
 * How much content the site holds: pages, Elemental blocks, files, users, groups and locales.
 *
 * This is the one provider that reads the database, and only through the ORM (`DataList::count()` and one
 * `columnUnique()`), never raw SQL. The counts run when the Info screen is opened. Counts of things whose module is
 * not installed (Elemental, Fluent, the CMS) are left out. A count that cannot be read says so instead of failing.
 */
class ContentProvider extends AbstractProvider
{
    public function getSections(): array
    {
        $fields = [];
        $this->add($fields, 'pages', fn () => $this->countPages(false));
        $this->add($fields, 'pages_published', fn () => $this->countPages(true));
        $this->add($fields, 'elemental_blocks', fn () => $this->countElementalBlocks());
        $this->add($fields, 'elemental_block_types', fn () => $this->countElementalBlockTypes());
        $this->add($fields, 'files', fn () => $this->countFiles());
        $this->add($fields, 'folders', fn () => $this->countFolders());
        $this->add($fields, 'members', fn () => $this->countMembers());
        $this->add($fields, 'groups', fn () => $this->countGroups());
        $this->add($fields, 'administrators', fn () => $this->countAdministrators());
        $this->add($fields, 'locales', fn () => $this->countLocales());
        $this->add($fields, 'locale_codes', fn () => $this->getLocaleCodes());

        return [$this->section('content', $fields, false, true)];
    }

    /**
     * @param array<string, InfoField> $fields
     */
    private function add(array &$fields, string $key, callable $read): void
    {
        try {
            $value = $read();
        } catch (Throwable) {
            $fields[$key] = $this->field($key, $this->t('COULD_NOT_READ'));

            return;
        }

        // Null means "does not apply here": the module that provides it is not installed
        if ($value !== null) {
            $fields[$key] = $this->field($key, $value);
        }
    }

    /**
     * Pages in the draft stage, or only the published ones.
     */
    protected function countPages(bool $published): ?int
    {
        return class_exists(SiteTree::class) ? $this->countInStage(SiteTree::class, $published) : null;
    }

    protected function countElementalBlocks(): ?int
    {
        return class_exists(BaseElement::class) ? $this->countInStage(BaseElement::class, false) : null;
    }

    /**
     * How many different block types are in use.
     */
    protected function countElementalBlockTypes(): ?int
    {
        if (!class_exists(BaseElement::class)) {
            return null;
        }

        return Versioned::withVersionedMode(static function () {
            Versioned::set_stage(Versioned::DRAFT);

            return count(BaseElement::get()->columnUnique('ClassName'));
        });
    }

    protected function countFiles(): ?int
    {
        if (!class_exists(File::class)) {
            return null;
        }

        return Versioned::withVersionedMode(static function () {
            Versioned::set_stage(Versioned::DRAFT);

            return File::get()->exclude('ClassName', Folder::class)->count();
        });
    }

    protected function countFolders(): ?int
    {
        return class_exists(Folder::class) ? $this->countInStage(Folder::class, false) : null;
    }

    protected function countMembers(): int
    {
        return Member::get()->count();
    }

    protected function countGroups(): int
    {
        return Group::get()->count();
    }

    protected function countAdministrators(): int
    {
        return Permission::get_members_by_permission('ADMIN')->count();
    }

    protected function countLocales(): ?int
    {
        return class_exists(Locale::class) ? Locale::get()->count() : null;
    }

    protected function getLocaleCodes(): ?string
    {
        return class_exists(Locale::class) ? implode(', ', Locale::get()->column('Locale')) : null;
    }

    /**
     * @param class-string $class A versioned DataObject
     */
    private function countInStage(string $class, bool $published): int
    {
        return Versioned::withVersionedMode(static function () use ($class, $published) {
            Versioned::set_stage($published ? Versioned::LIVE : Versioned::DRAFT);

            return $class::get()->count();
        });
    }
}
