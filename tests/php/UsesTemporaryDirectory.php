<?php

namespace Dpws\SiteHealth\Tests;

/**
 * Builds throwaway folder structures for tests and removes them afterwards.
 */
trait UsesTemporaryDirectory
{
    /**
     * @var string[]
     */
    private array $temporaryDirectories = [];

    /**
     * @return string Absolute, symlink-free path of a new empty folder
     */
    protected function makeTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/site-health-test-' . uniqid('', true);
        mkdir($directory, 0775, true);
        $this->temporaryDirectories[] = $directory;

        return realpath($directory);
    }

    /**
     * Creates empty files, or folders when the path ends in "/".
     */
    protected function createPaths(string $base, string ...$paths): void
    {
        foreach ($paths as $path) {
            $full = $base . '/' . $path;
            if (str_ends_with($path, '/')) {
                mkdir($full, 0775, true);
                continue;
            }
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0775, true);
            }
            file_put_contents($full, '');
        }
    }

    protected function removeTemporaryDirectories(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            $this->removeRecursively($directory);
        }
        $this->temporaryDirectories = [];
    }

    private function removeRecursively(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        @chmod($path, 0775);
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->removeRecursively($path . '/' . $entry);
            }
        }
        @rmdir($path);
    }
}
