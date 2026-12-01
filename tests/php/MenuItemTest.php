<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Admin\SiteHealthAdmin;
use SilverStripe\Admin\AdminController;
use SilverStripe\Admin\AdminRootController;
use SilverStripe\Admin\CMSMenu;
use SilverStripe\Core\Config\Config;

/**
 * Hiding Site Health from the CMS menu is the framework's own `ignore_menuitem` setting. These tests keep us honest
 * about what the README promises: the menu entry goes away, the screen and its permission stay.
 */
class MenuItemTest extends HealthTestCase
{
    public function testItIsInTheMenuByDefault(): void
    {
        $this->assertArrayHasKey(CMSMenu::get_menu_code(SiteHealthAdmin::class), CMSMenu::get_menu_items());
    }

    public function testIgnoreMenuItemRemovesItFromTheMenu(): void
    {
        Config::modify()->set(SiteHealthAdmin::class, 'ignore_menuitem', true);

        $this->assertArrayNotHasKey(CMSMenu::get_menu_code(SiteHealthAdmin::class), CMSMenu::get_menu_items());
    }

    public function testTheScreenIsStillRoutedWhenItIsHiddenFromTheMenu(): void
    {
        Config::modify()->set(SiteHealthAdmin::class, 'ignore_menuitem', true);

        $routed = CMSMenu::get_cms_classes(AdminController::class, true, CMSMenu::URL_PRIORITY);

        $this->assertContains(SiteHealthAdmin::class, $routed, 'the URL keeps working for anyone who may view it');
        $this->assertContains(SiteHealthAdmin::class, AdminRootController::rules());
    }

    public function testHidingItDoesNotGrantOrRemoveAccess(): void
    {
        $permission = SiteHealthAdmin::config()->get('required_permission_codes');
        Config::modify()->set(SiteHealthAdmin::class, 'ignore_menuitem', true);

        $this->assertSame(
            $permission,
            SiteHealthAdmin::config()->get('required_permission_codes'),
            'the menu setting does not touch the permission'
        );
        $this->assertSame(['VIEW_SITE_HEALTH'], (array) $permission);
    }

    public function testTheShippedConfigurationDoesNotHideIt(): void
    {
        $this->assertFalse((bool) SiteHealthAdmin::config()->get('ignore_menuitem'));
    }
}
