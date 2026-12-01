<?php

namespace Dpws\SiteHealth\Check;

/**
 * The Silverstripe 6 server requirements say the web server's document root has to be the project's public/
 * folder. If it is the project root (or a parent of it), .env, composer.json, vendor/ and the rest of the
 * project can be requested over HTTP.
 *
 * This looks at the document root the web server reports for the current request, so it can only judge web
 * requests, not the command line.
 */
class WebRootCheck implements HealthCheck
{
    public function getID(): string
    {
        return 'web_root';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', self::class . '.TITLE');
    }

    public function getCategory(): string
    {
        return Category::SECURITY;
    }

    public function run(): CheckResult
    {
        $badge = _t(self::class . '.BADGE', self::class . '.BADGE');
        $description = _t(self::class . '.DESCRIPTION', self::class . '.DESCRIPTION');

        $documentRoot = $this->normalise($this->getDocumentRoot());
        $public = $this->normalise($this->getPublicPath());

        if ($documentRoot === null || $public === null) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Recommended,
                label: _t(self::class . '.LABEL_UNKNOWN', self::class . '.LABEL_UNKNOWN'),
                description: $description,
                badge: $badge,
            );
        }

        if ($documentRoot === $public) {
            return new CheckResult(
                check: $this->getID(),
                status: Status::Good,
                label: _t(self::class . '.LABEL_GOOD', self::class . '.LABEL_GOOD'),
                description: $description,
                badge: $badge,
            );
        }

        // The document root contains public/, so everything next to it (.env, vendor, ...) is inside the web root
        $exposesProject = str_starts_with($public, $documentRoot . '/');

        return new CheckResult(
            check: $this->getID(),
            status: $exposesProject ? Status::Critical : Status::Recommended,
            label: $exposesProject
                ? _t(self::class . '.LABEL_EXPOSES_PROJECT', self::class . '.LABEL_EXPOSES_PROJECT')
                : _t(self::class . '.LABEL_DIFFERENT', self::class . '.LABEL_DIFFERENT'),
            description: $description,
            badge: $badge,
            details: [
                _t(
                    self::class . '.DETAIL_DOCUMENT_ROOT',
                    self::class . '.DETAIL_DOCUMENT_ROOT',
                    ['path' => $documentRoot]
                ),
                _t(self::class . '.DETAIL_PUBLIC', self::class . '.DETAIL_PUBLIC', ['path' => $public]),
            ],
        );
    }

    /**
     * Resolves symlinks (a "current" release link, MAMP aliases ...) so equal folders compare as equal.
     */
    private function normalise(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $real = realpath($path);

        return $real === false ? null : rtrim(str_replace('\\', '/', $real), '/');
    }

    protected function getDocumentRoot(): ?string
    {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? null;

        return is_string($root) ? $root : null;
    }

    protected function getPublicPath(): string
    {
        return PUBLIC_PATH;
    }
}
