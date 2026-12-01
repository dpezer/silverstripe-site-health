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

The **Info** tab (`/admin/site-health/info`) is a second view of the same admin class:

```
SiteHealthAdmin::info()
  └─ InfoRegistry::getProviders()    the classes listed in YAML, created through Injector
  └─ InfoCollector::collect()        asks every provider for sections, isolates failures
  └─ SiteHealthAdmin_Info.ss         one <details> per section; the copy button reads ExportText()
SiteHealthAdmin::export()            the same data as a JSON download (InfoFormatter::toJson)
```

`client/dist/js/site-health.js` has two parts. The copy button is handled on the document, so it works after the CMS
loads the tab through PJAX. `<site-health-clock>` is a custom element that `SiteHealthAdmin::Clock()` fills with the
server time and the (translated) messages; it compares them with the browser clock when the CMS inserts it, and builds
its text with `textContent`, never `innerHTML`.

## Classes

| Class | Role |
|---|---|
| `Dpws\SiteHealth\Check\HealthCheck` | Interface of a check: `getID()`, `getTitle()`, `getCategory()`, `run()` |
| `Dpws\SiteHealth\Check\CheckResult` | Immutable result: status, label, description, optional badge text, `actions`, `details` (all plain text) |
| `Dpws\SiteHealth\Check\Status` | `good`, `recommended`, `critical` |
| `Dpws\SiteHealth\Check\Category` | Category keys and their translated labels |
| `Dpws\SiteHealth\Check\CheckRegistry` | Reads `checks` and `disabled_checks`, rejects classes that are not a `HealthCheck` |
| `Dpws\SiteHealth\Check\HealthRunner` | Catches exceptions from a check: it becomes a "could not be completed" result and the message goes to the log |
| `Dpws\SiteHealth\Check\HealthScore` / `HealthReport` | Score calculation and the per-category breakdown |
| `Dpws\SiteHealth\Admin\SiteHealthAdmin` | The CMS section. `Dashboard()` and `Groups()` feed the template |
| `Dpws\SiteHealth\Info\InfoProvider` | Interface of an Info source: `getSections()` returns `InfoSection` objects |
| `Dpws\SiteHealth\Info\InfoSection` / `InfoField` | Immutable section and field. A field can be `private` (shown, never exported) and carry a separate `debug` value for the export |
| `Dpws\SiteHealth\Info\InfoRegistry` | Reads `providers` and `disabled_providers`, rejects classes that are not an `InfoProvider` |
| `Dpws\SiteHealth\Info\InfoCollector` | Catches exceptions from a provider: it becomes an "error" section and the message only goes to the log |
| `Dpws\SiteHealth\Info\InfoFormatter` | The text report (plain text in a code fence) and the JSON export, both without private fields |
| `Dpws\SiteHealth\Info\Provider\AbstractProvider` | Helpers for the built-in providers: translated labels from `FIELD_<KEY>` and `SECTION_<KEY>` |
| `Dpws\SiteHealth\Version\ReleaseData` | Where release, advisory and end-of-life information comes from |
| `Dpws\SiteHealth\Version\RemoteReleaseData` | Default `ReleaseData`: Packagist, the Packagist advisory API and endoflife.date |
| `Dpws\SiteHealth\Version\Versions` | Version helpers (normalising `v1.6` to `1.6.0`, picking the latest release) |

## Score

A critical issue weighs 1.5 and a recommendation counts for half a failure:

```
total  = good + recommended + 1.5 × critical
failed = 0.5 × recommended + 1.5 × critical
score  = 100 − ceil(failed / total × 100)
```

The site is *Good* at a score of 80 or more with no critical issue. Categories are scored the same way.

## Release data and caching

Every entry in the `sitehealth` cache is `['data' => ..., 'at' => <unix time>]`. `RemoteReleaseData` implements
`ReportsDataAge` and remembers the oldest `at` it served in the request, which is the age the Status tab shows; an entry
without `at` (cached by an older version) makes the age unknown rather than wrong, and a remembered failure does not
count. `SiteHealthAdmin::refresh()` (POST only, security token checked) calls `DataRefresher::refresh()`, which clears
the namespace and writes a short-lived marker so two refreshes cannot follow each other within `cooldown` seconds.
A `ReleaseData` of your own can implement `ReportsDataAge` too; without it no age is shown.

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
2. Add its strings to `lang/en.yml` under the class name (at least `TITLE`).
3. Register it in `_config/config.yml` under `Dpws\SiteHealth\Check\CheckRegistry.checks`.
4. Add tests. `CheckRegistryTest` already fails if a registered check has no translated title or category.

## Adding an Info provider

1. Implement `InfoProvider` (extend `AbstractProvider` to get the translated labels).
2. Collect only what you choose. Never read the whole environment or a configuration file. Anything that is a secret
   is shown as set or not set, and anything that identifies the server (host names, paths, addresses) is a field with
   `private: true`.
3. Reach the outside world through protected methods, so a test can replace them without touching a database or
   the network.
4. Register the class under `Dpws\SiteHealth\Info\InfoRegistry.providers` and add `SECTION_<KEY>` and `FIELD_<KEY>`
   entries for it to your lang file. `AssertsTranslatedInfo` in the tests fails when one is missing.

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
- `WebRootCheck` asks its own site over HTTP. Tests inject a Guzzle client with a `MockHandler` and replace `getOrigin()`
  (null on the command line, so a test that does not replace it asks nobody); none of them touches the network.
- `ContentProvider` counts through protected methods (`countPages()`, `countMembers()`, ...) that the tests replace, so
  no test reads the database either.

## Coding style

PSR-12, checked with `vendor/bin/phpcs` (`phpcs.xml.dist`). The one exception is the template-facing methods of
`SiteHealthAdmin` (`Groups()`, `Dashboard()`), which start with a capital letter like other Silverstripe template
methods.
