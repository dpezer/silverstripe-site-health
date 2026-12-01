# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

No version has been tagged yet: install `dev-main`. When a release is tagged, rename this heading to the version
and date.

### Added

- Site Health screen in the CMS (`/admin/site-health`) with an overall score, checks passed, warnings, critical issues
  and a score per category. Access needs the `VIEW_SITE_HEALTH` permission.
- 21 checks: Silverstripe version, Composer packages, known vulnerabilities, development packages, PHP version, PHP
  extensions, PHP memory limit, file uploads, database server version, email sending, email addresses, writable
  directories, free disk space, error log, HTTPS, web server document root, allowed hosts, files in the web root,
  resources folder, environment type and default admin account.
- `HealthCheck` interface and `CheckRegistry` so other modules can register their own checks in YAML.
- `ReleaseData` interface, with a default implementation that asks Packagist and endoflife.date and caches the answers
  (12 hours, 5 minutes after a failure). Replaceable through Injector.
- Scoring with the WordPress Site Health formula.
- Requires Silverstripe CMS 6.2 or newer and PHP 8.3 or newer. Silverstripe 6.1 is not supported because every
  release of it has known security vulnerabilities.

[Unreleased]: https://github.com/dpezer/silverstripe-site-health/commits/main
