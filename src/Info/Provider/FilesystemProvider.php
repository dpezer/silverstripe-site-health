<?php

namespace Dpws\SiteHealth\Info\Provider;

use SilverStripe\Core\Environment;

/**
 * Folder permissions, the user PHP runs as, and the files a Silverstripe web root is expected to have. The location
 * of every folder is a private field: shown on the screen, left out of the export.
 */
class FilesystemProvider extends AbstractProvider
{
    public function getSections(): array
    {
        // The account name identifies the server (on shared hosting it is the customer's account): screen only
        $fields = ['process_user' => $this->field('process_user', $this->getProcessUser(), true)];

        foreach ($this->getFolders() as $key => $path) {
            $fields[$key] = $this->field($key, $this->describe($path));
            $fields[$key . '_path'] = $this->field($key . '_path', $path, true);
        }

        $public = $this->getPublicPath();
        $fields['public_index'] = $this->field('public_index', is_file($public . '/index.php'));
        $fields['public_htaccess'] = $this->field('public_htaccess', is_file($public . '/.htaccess'));
        $fields['public_web_config'] = $this->field('public_web_config', is_file($public . '/web.config'));
        $fields['assets_htaccess'] = $this->field('assets_htaccess', is_file($this->getAssetsPath() . '/.htaccess'));
        $fields['resources_method'] = $this->field('resources_method', $this->getResourcesMethod());

        return [$this->section('filesystem', $fields)];
    }

    /**
     * @return array<string, string> Field key => absolute path
     */
    protected function getFolders(): array
    {
        $folders = [
            'project' => BASE_PATH,
            'public' => $this->getPublicPath(),
            'assets' => $this->getAssetsPath(),
            'temp' => TEMP_PATH,
        ];

        $log = Environment::getEnv('SS_ERROR_LOG');
        if (is_string($log) && $log !== '') {
            // SS_ERROR_LOG is relative to the project folder; what matters is whether its folder can be written
            $folders['log'] = dirname(BASE_PATH . '/' . $log);
        }

        return $folders;
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }

    protected function getAssetsPath(): string
    {
        return ASSETS_PATH;
    }

    protected function getProcessUser(): string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $user = posix_getpwuid(posix_geteuid());
            if (is_array($user)) {
                return (string) $user['name'];
            }
        }

        return get_current_user() ?: $this->notAvailable();
    }

    /**
     * How the module files were put into the resources folder: "auto", "copy", "symlink" ...
     */
    protected function getResourcesMethod(): string
    {
        $file = $this->getPublicPath() . '/' . RESOURCES_DIR . '/.method';

        return is_file($file) ? trim((string) file_get_contents($file)) : $this->notAvailable();
    }

    private function describe(string $path): string
    {
        if (!is_dir($path)) {
            return $this->t('MISSING');
        }

        return is_writable($path) ? $this->t('WRITABLE') : $this->t('READ_ONLY');
    }
}
