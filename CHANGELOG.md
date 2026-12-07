# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-12-07

First release.

### Added

- Site Health screen in the CMS (`/admin/site-health`) with an overall score, checks passed, warnings, critical issues
  and a score per category. Access needs the `VIEW_SITE_HEALTH` permission.
- 21 checks: Silverstripe version, Composer packages, known vulnerabilities, development packages, PHP version, PHP
  extensions, PHP memory limit, file uploads, database server version, email sending, email addresses, writable
  directories, free disk space, error log, HTTPS, web server document root, allowed hosts, files in the web root,
  resources folder, environment type and default admin account.
- Server clock box on the Info tab: compares the time of the server with the clock of the browser and warns when they
  differ by a minute or more.
- Date and time section on the Info tab: timezone, server time, server time in UTC and the Unix timestamp.
- **Check again** button on the Status tab that clears the cached Packagist, endoflife.date and SMTP results (POST with
  security token, a pause of 60 seconds between two refreshes), and a line that says how old the release data is.
- The document root check asks the site over HTTP (HEAD, nothing is downloaded) whether `.env`, `composer.json` and
  similar files can be downloaded when the document root is the project folder. Files that are refused (for example by an
  `.htaccess` file) make it a recommendation instead of critical, files that can be downloaded are named.
- `ignore_menuitem: true` on `SiteHealthAdmin` hides the menu entry while the screen stays reachable by its address.
- Every result has a badge with the category of its check (Security, Silverstripe & packages, Server & PHP, Database,
  Email, Files & Storage, Performance), each in its own colour. A check can still set its own badge text.
- `HealthCheck` interface and `CheckRegistry` so other modules can register their own checks in YAML.
- `ReleaseData` interface, with a default implementation that asks Packagist and endoflife.date and caches the answers
  (12 hours, 5 minutes after a failure). Replaceable through Injector.
- Scoring: a critical issue weighs 1.5 and a recommendation counts for half a failure.
- Info tab (`/admin/site-health/info`) with Silverstripe, server and PHP, Composer packages, database, content counts,
  filesystem, environment, email and health result sections. The text report and a JSON download are made for
  support: secrets are never collected and private fields stay on the screen. Other modules add sections through
  `InfoProvider` and `InfoRegistry`.
- Requires Silverstripe CMS 6.2 or newer and PHP 8.3 or newer. Silverstripe 6.1 is not supported because every
  release of it has known security vulnerabilities.

[Unreleased]: https://github.com/dpezer/silverstripe-site-health/compare/1.0.0...HEAD
[1.0.0]: https://github.com/dpezer/silverstripe-site-health/releases/tag/1.0.0
