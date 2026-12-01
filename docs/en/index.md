# Silverstripe Site Health — developer notes

## How a request flows

```
SiteHealthAdmin (LeftAndMain, /admin/site-health)
  └─ CheckRegistry::getChecks()      the classes listed in YAML, created through Injector, keyed by check ID
  └─ HealthRunner::run()             runs every check, isolates failures, orders the results by severity
  └─ HealthReport::create()          overall score and a score per category
  └─ SiteHealthAdmin_Content.ss      dashboard, then the results grouped by status
```

Nothing is stored and nothing runs in the background: the checks run when the screen is opened.

## Classes

| Class | Role |
|---|---|
| `Dpws\SiteHealth\Check\HealthCheck` | Interface of a check: `getID()`, `getTitle()`, `getCategory()`, `run()` |
| `Dpws\SiteHealth\Check\CheckResult` | Immutable result: status, label, description, badge, `actions`, `details` (all plain text) |
| `Dpws\SiteHealth\Check\Status` | `good`, `recommended`, `critical` |
| `Dpws\SiteHealth\Check\Category` | Category keys and their translated labels |
| `Dpws\SiteHealth\Check\CheckRegistry` | Reads `checks` and `disabled_checks`, rejects classes that are not a `HealthCheck` |
| `Dpws\SiteHealth\Check\HealthRunner` | Catches exceptions from a check: it becomes a "could not be completed" result and the message goes to the log |
| `Dpws\SiteHealth\Check\HealthScore` / `HealthReport` | Score calculation and the per-category breakdown |
| `Dpws\SiteHealth\Admin\SiteHealthAdmin` | The CMS section. `Dashboard()` and `Groups()` feed the template |
| `Dpws\SiteHealth\Version\ReleaseData` | Where release, advisory and end-of-life information comes from |
| `Dpws\SiteHealth\Version\RemoteReleaseData` | Default `ReleaseData`: Packagist, the Packagist advisory API and endoflife.date |
| `Dpws\SiteHealth\Version\Versions` | Version helpers (normalising `v1.6` to `1.6.0`, picking the latest release) |

## Score

A critical issue weighs 1.5 and a recommendation counts for half a failure, as in WordPress Site Health:

```
total  = good + recommended + 1.5 × critical
failed = 0.5 × recommended + 1.5 × critical
score  = 100 − ceil(failed / total × 100)
```

The site is *Good* at a score of 80 or more with no critical issue. Categories are scored the same way.

## Release data and caching

Checks that need information from the internet ask a `ReleaseData` service, never the network directly:

- `getStableVersions()` / `getStableVersionsFor()`: latest stable releases of Composer packages (Packagist `p2` metadata)
- `getSecurityAdvisories()`: advisories per package. The API returns every advisory ever published, so the check matches
  the installed version against `affectedVersions` with `composer/semver`
- `getCycles($product)`: end-of-life dates (endoflife.date) for `php`, `mysql`, `mariadb` and `postgresql`

`RemoteReleaseData` fetches concurrently (Guzzle `Pool`), caches **per package** in the `sitehealth` cache namespace (12
hours; 5 minutes after a failure so an offline server does not retry on every view), and writes one `warning` per batch
of failed requests to the log. Only package and product names are sent. The cache is not cleared by `?flush=1`.

## Conventions for a check

- **Plain text only.** The template escapes everything. Links from external data must be `https://`.
- **Never show an exception message.** Mailer and database exceptions can contain credentials. Show your own text, or a
  sanitised message (see `EmailTransportCheck::sanitise()`).
- **No SQL.** Use framework APIs or the ORM. The database check reads the version of the open connection and runs no query.
- **Stricter on a live site.** Use `Director::isLive()`: something that only matters in production is a recommendation
  or nothing in development.
- **Unknown is not good.** If something could not be checked, say so (usually *recommended*) instead of reporting a pass.
- **Put the outside world behind protected methods** (`isLive()`, `getPublicPath()`, `today()`, `getTransport()` ...) so
  tests can replace it.
- **Strings** go through `_t(self::class . '.KEY', self::class . '.KEY')` with the text in `lang/en.yml`. In `.ss`
  templates use `<%t Ns\Class.KEY 'Ns\\Class.KEY' %>`.

### Adding a check

1. Create the class (see the README for a complete example) with an ID, a category and the strings it needs.
2. Add its strings to `lang/en.yml` under the class name (at least `TITLE` and `BADGE`).
3. Register it in `_config/config.yml` under `Dpws\SiteHealth\Check\CheckRegistry.checks`.
4. Add tests. `CheckRegistryTest` already fails if a registered check has no translated title or category.

## Tests

```bash
composer install
vendor/bin/phpunit          # add SS_PHPUNIT_FLUSH=1 after adding classes
vendor/bin/phpcs            # PSR-12
```

- All test classes extend `HealthTestCase`. It stops `SapphireTest` from connecting to a database (its teardown
  otherwise checks for a temporary database), so the suite works without one.
- Checks are tested by subclassing them anonymously and replacing the protected methods that reach the outside world.
- `UsesTemporaryDirectory` builds real folder structures (including symlinks) for the file checks.
- `RemoteReleaseData` is tested with Guzzle's `MockHandler`; the email check also runs once against a throwaway SMTP
  responder on `127.0.0.1`.
- Never call `DB::get_conn()` from a test: it connects lazily.

## Coding style

PSR-12, checked with `vendor/bin/phpcs` (`phpcs.xml.dist`). The one exception is the template-facing methods of
`SiteHealthAdmin` (`Groups()`, `Dashboard()`), which start with a capital letter like other Silverstripe template
methods.
