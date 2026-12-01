<?php

namespace Dpws\SiteHealth\Info\Provider;

use Composer\InstalledVersions;
use SilverStripe\Admin\AdminRootController;
use SilverStripe\Control\Director;
use SilverStripe\i18n\i18n;
use SilverStripe\View\SSViewer;
use Throwable;

/**
 * Silverstripe itself: versions, environment, locale, themes.
 */
class SilverstripeProvider extends AbstractProvider
{
    public function getSections(): array
    {
        return [
            $this->section('silverstripe', [
                'framework_version' => $this->field('framework_version', $this->getVersion('silverstripe/framework')),
                'cms_version' => $this->field('cms_version', $this->getVersion('silverstripe/cms')),
                'admin_version' => $this->field('admin_version', $this->getVersion('silverstripe/admin')),
                'environment_type' => $this->field('environment_type', $this->getEnvironmentType()),
                'https' => $this->field('https', $this->isHttps()),
                'locale' => $this->field('locale', $this->getLocale()),
                'themes' => $this->field('themes', implode(', ', $this->getThemes())),
                'resources_dir' => $this->field('resources_dir', $this->getResourcesDir()),
                // A custom admin URL is a mild secret
                'admin_url' => $this->field('admin_url', $this->getAdminUrl(), true),
            ]),
        ];
    }

    protected function getVersion(string $package): string
    {
        try {
            return InstalledVersions::isInstalled($package)
                ? (string) InstalledVersions::getPrettyVersion($package)
                : $this->t('NOT_INSTALLED');
        } catch (Throwable) {
            return $this->notAvailable();
        }
    }

    protected function getEnvironmentType(): string
    {
        return Director::get_environment_type();
    }

    protected function isHttps(): bool
    {
        return Director::is_https();
    }

    protected function getLocale(): string
    {
        return (string) i18n::get_locale();
    }

    /**
     * @return string[]
     */
    protected function getThemes(): array
    {
        // SSViewer::get_themes() cannot be used: while the CMS is shown it returns the themes of the CMS itself. The
        // configuration holds the themes of the website, with the same fallback the framework uses.
        $themes = SSViewer::config()->uninherited('theme_enabled') ? SSViewer::config()->uninherited('themes') : null;
        if (!$themes) {
            $themes = [SSViewer::PUBLIC_THEME, SSViewer::DEFAULT_THEME];
        }

        return array_values(array_filter(array_map('strval', $themes)));
    }

    protected function getResourcesDir(): string
    {
        return RESOURCES_DIR;
    }

    protected function getAdminUrl(): string
    {
        return AdminRootController::admin_url();
    }
}
