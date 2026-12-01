<?php

namespace Dpws\SiteHealth\Admin;

use Dpws\SiteHealth\Check\Category;
use Dpws\SiteHealth\Check\CheckRegistry;
use Dpws\SiteHealth\Check\CheckResult;
use Dpws\SiteHealth\Check\HealthCheck;
use Dpws\SiteHealth\Check\HealthReport;
use Dpws\SiteHealth\Check\HealthRunner;
use Dpws\SiteHealth\Check\HealthScore;
use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Info\InfoCollector;
use Dpws\SiteHealth\Info\InfoField;
use Dpws\SiteHealth\Info\InfoFormatter;
use Dpws\SiteHealth\Info\InfoRegistry;
use Dpws\SiteHealth\Info\InfoSection;
use Dpws\SiteHealth\Version\DataRefresher;
use Dpws\SiteHealth\Version\ReleaseData;
use Dpws\SiteHealth\Version\ReportsDataAge;
use Psr\Log\LoggerInterface;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\SecurityToken;
use SilverStripe\View\Requirements;

/**
 * CMS section with two tabs: Status shows the result of every registered
 * {@link \Dpws\SiteHealth\Check\HealthCheck}, Info lists what the site is made of and how it is set up, with an
 * export for support.
 */
class SiteHealthAdmin extends LeftAndMain
{
    public const PERMISSION_VIEW = 'VIEW_SITE_HEALTH';

    public const TAB_STATUS = 'status';

    public const TAB_INFO = 'info';

    private static string $url_segment = 'site-health';

    private static string $menu_title = 'Site Health';

    private static string $menu_icon_class = 'font-icon-checklist';

    private static string|array $required_permission_codes = self::PERMISSION_VIEW;

    private static array $allowed_actions = ['info', 'export', 'refresh'];

    private string $tab = self::TAB_STATUS;

    /**
     * @var array<string, InfoSection>|null
     */
    private ?array $infoSections = null;

    /**
     * @var array<string, HealthCheck>|null
     */
    private ?array $checks = null;

    /**
     * @var CheckResult[]|null
     */
    private ?array $results = null;

    private ?HealthReport $report = null;

    protected function init()
    {
        parent::init();

        Requirements::css('dpezer/silverstripe-site-health: client/dist/styles/site-health.css');
        Requirements::javascript('dpezer/silverstripe-site-health: client/dist/js/site-health.js');
    }

    /**
     * The Info tab (/admin/site-health/info).
     */
    public function info(HTTPRequest $request): HTTPResponse
    {
        $this->setCurrentTab(self::TAB_INFO);

        return $this->getResponseNegotiator()->respond($request);
    }

    /**
     * The same information as the Info tab, minus the private fields, as a JSON download.
     */
    public function export(HTTPRequest $request): HTTPResponse
    {
        $response = new HTTPResponse(InfoFormatter::toJson($this->getInfoSections()));
        $response->addHeader('Content-Type', 'application/json; charset=utf-8');
        $response->addHeader('Content-Disposition', 'attachment; filename="site-health-info.json"');
        // System information: not for a shared cache
        $response->addHeader('Cache-Control', 'no-store');

        return $response;
    }

    public function setCurrentTab(string $tab): static
    {
        $this->tab = $tab === self::TAB_INFO ? self::TAB_INFO : self::TAB_STATUS;

        return $this;
    }

    public function IsInfo(): bool
    {
        return $this->tab === self::TAB_INFO;
    }

    public function StatusLink(): string
    {
        return $this->Link();
    }

    public function InfoLink(): string
    {
        return $this->Link('info');
    }

    public function ExportLink(): string
    {
        return $this->Link('export');
    }

    public function Breadcrumbs($unlinked = false)
    {
        $items = parent::Breadcrumbs($unlinked);
        if ($this->IsInfo()) {
            $items->push(ArrayData::create([
                'Title' => _t(self::class . '.TAB_INFO', self::class . '.TAB_INFO'),
                'Link' => false,
            ]));
        }

        return $items;
    }

    /**
     * The sections of the Info tab, ready for the template.
     */
    public function InfoSections(): ArrayList
    {
        $sections = ArrayList::create();
        foreach ($this->getInfoSections() as $section) {
            $fields = ArrayList::create();
            foreach ($section->fields as $key => $field) {
                $fields->push($this->fieldToArrayData($key, $field));
            }

            $sections->push(ArrayData::create([
                'Key' => $section->key,
                'Label' => $section->label,
                'Description' => $section->description,
                'ShowCount' => $section->showCount,
                'Count' => count($section->fields),
                'Fields' => $fields,
            ]));
        }

        return $sections;
    }

    /**
     * Clears the cached Packagist, endoflife.date and SMTP results so the next view asks again. Only a POST with the
     * security token of the session is accepted, because it makes the server contact other servers.
     */
    public function refresh(HTTPRequest $request): HTTPResponse
    {
        if (!$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400, _t(self::class . '.REFRESH_INVALID', self::class . '.REFRESH_INVALID'));
        }

        $wait = $this->getRefresher()->refresh();

        return $this->redirect(Controller::join_links($this->Link(), '?refreshed=' . ($wait > 0 ? 'wait' : 'done')));
    }

    protected function getRefresher(): DataRefresher
    {
        return Injector::inst()->get(DataRefresher::class);
    }

    /**
     * When the oldest release data on the screen was fetched, if the release data can tell.
     */
    protected function getDataTimestamp(): ?int
    {
        // The checks ask for the data, so they have to have run first
        $this->getResults();
        $data = Injector::inst()->get(ReleaseData::class);

        return $data instanceof ReportsDataAge ? $data->getOldestDataTimestamp() : null;
    }

    /**
     * The "Check again" button, the age of the data and the message after a refresh.
     */
    private function refreshData(): ArrayData
    {
        $text = static fn (string $key, array $params = []): string => _t(
            self::class . '.' . $key,
            self::class . '.' . $key,
            $params
        );

        $at = $this->getDataTimestamp();
        $message = match ($this->getRequest()?->getVar('refreshed')) {
            'done' => $text('REFRESH_DONE'),
            'wait' => $text('REFRESH_WAIT'),
            default => '',
        };

        return ArrayData::create([
            'Link' => $this->Link('refresh'),
            'TokenName' => SecurityToken::inst()->getName(),
            'TokenValue' => SecurityToken::inst()->getValue(),
            'Message' => $message,
            'DataAge' => $at === null ? '' : $text('DATA_AGE', [
                'ago' => (string) DBDatetime::create()->setValue($at)->Ago(false),
                'time' => date('Y-m-d H:i', $at),
            ]),
        ]);
    }

    /**
     * What the clock box on the Info tab needs. The comparison is made in the browser, which is the only place that
     * knows the time of the person looking at the screen. The messages keep their {amount} and {time} placeholders
     * for the script to fill in.
     */
    public function Clock(): ArrayData
    {
        $text = static fn (string $key, array $params = []): string => _t(
            self::class . '.' . $key,
            self::class . '.' . $key,
            $params
        );

        return ArrayData::create([
            'ServerTime' => $this->getServerTime(),
            'Title' => $text('CLOCK_TITLE'),
            'InSync' => $text('CLOCK_IN_SYNC'),
            'ServerBehind' => $text('CLOCK_SERVER_BEHIND', ['amount' => '{amount}']),
            'ServerAhead' => $text('CLOCK_SERVER_AHEAD', ['amount' => '{amount}']),
            'Hint' => $text('CLOCK_HINT'),
            'Browser' => $text('CLOCK_BROWSER', ['time' => '{time}', 'timezone' => '{timezone}']),
        ]);
    }

    /**
     * Seconds since 1970 on this server.
     */
    protected function getServerTime(): int
    {
        return time();
    }

    /**
     * The text of the "Copy site info" button.
     */
    public function ExportText(): string
    {
        return InfoFormatter::toText($this->getInfoSections());
    }

    /**
     * @return array<string, InfoSection>
     */
    protected function getInfoSections(): array
    {
        return $this->infoSections ??= (new InfoCollector(Injector::inst()->get(LoggerInterface::class)))
            ->collect(InfoRegistry::singleton()->getProviders());
    }

    private function fieldToArrayData(string $key, InfoField $field): ArrayData
    {
        $isList = is_array($field->value);
        $values = ArrayList::create();
        if ($isList) {
            foreach ($field->value as $name => $value) {
                $values->push(ArrayData::create(['Name' => (string) $name, 'Value' => $this->formatValue($value)]));
            }
        }

        return ArrayData::create([
            'Key' => $key,
            'Label' => $field->label,
            'Private' => $field->private,
            'IsList' => $isList,
            'Value' => $isList ? '' : $this->formatValue($field->value),
            'Values' => $values,
        ]);
    }

    private function formatValue(string|int|float|bool|null $value): string
    {
        if (is_bool($value)) {
            return $value
                ? _t(self::class . '.VALUE_YES', self::class . '.VALUE_YES')
                : _t(self::class . '.VALUE_NO', self::class . '.VALUE_NO');
        }

        return (string) $value === '' ? _t(
            self::class . '.VALUE_EMPTY',
            self::class . '.VALUE_EMPTY'
        ) : (string) $value;
    }

    public function providePermissions(): array
    {
        return [
            self::PERMISSION_VIEW => [
                'name' => _t(self::class . '.PERMISSION_VIEW', self::class . '.PERMISSION_VIEW'),
                'category' => _t(
                    LeftAndMain::class . '.CMS_ACCESS_CATEGORY',
                    LeftAndMain::class . '.CMS_ACCESS_CATEGORY'
                ),
            ],
        ];
    }

    /**
     * Results grouped by status, most severe first. Empty groups are left out.
     */
    public function Groups(): ArrayList
    {
        $titles = [
            Status::Critical->value => _t(self::class . '.GROUP_CRITICAL', self::class . '.GROUP_CRITICAL'),
            Status::Recommended->value => _t(self::class . '.GROUP_RECOMMENDED', self::class . '.GROUP_RECOMMENDED'),
            Status::Good->value => _t(self::class . '.GROUP_GOOD', self::class . '.GROUP_GOOD'),
        ];

        $groups = ArrayList::create();
        foreach (Status::cases() as $status) {
            $items = ArrayList::create();
            foreach ($this->getResults() as $result) {
                if ($result->status === $status) {
                    $items->push($this->resultToArrayData($result));
                }
            }
            if (!$items->count()) {
                continue;
            }

            $groups->push(ArrayData::create([
                'Status' => $status->value,
                'Title' => $titles[$status->value],
                'Count' => $items->count(),
                // Only the good ones are collapsed, the rest should demand attention
                'Open' => $status !== Status::Good,
                'Results' => $items,
            ]));
        }

        return $groups;
    }

    /**
     * Overall score, the four headline numbers and a score per category for the top of the screen.
     */
    public function Dashboard(): ArrayData
    {
        $report = $this->getReport();
        $overall = $report->overall;

        $categories = ArrayList::create();
        foreach ($report->categories as $key => $score) {
            $categories->push(ArrayData::create([
                'Key' => $key,
                'Title' => Category::label($key),
                'Score' => $score->score,
                'Issues' => $score->issues(),
                'Total' => $score->total(),
                'Class' => $this->scoreClass($score),
            ]));
        }

        return ArrayData::create([
            'Score' => $overall->score,
            'Passed' => $overall->good,
            'Total' => $overall->total(),
            'Warnings' => $overall->recommended,
            'Critical' => $overall->critical,
            'WarningsClass' => $overall->recommended > 0 ? Status::Recommended->value : Status::Good->value,
            'CriticalClass' => $overall->critical > 0 ? Status::Critical->value : Status::Good->value,
            'RatingClass' => $this->scoreClass($overall),
            'RatingLabel' => $overall->isGood()
                ? _t(self::class . '.STATUS_GOOD', self::class . '.STATUS_GOOD')
                : _t(self::class . '.STATUS_ATTENTION', self::class . '.STATUS_ATTENTION'),
            'GeneratedAt' => $report->generatedAt->format('Y-m-d H:i'),
            'Categories' => $categories,
            'Refresh' => $this->refreshData(),
        ]);
    }

    /**
     * Colour of a score: green when healthy, red when anything critical is in it, orange otherwise.
     */
    private function scoreClass(HealthScore $score): string
    {
        if ($score->isGood()) {
            return Status::Good->value;
        }

        return $score->critical > 0 ? Status::Critical->value : Status::Recommended->value;
    }

    /**
     * @return CheckResult[]
     */
    protected function getResults(): array
    {
        // Memoised so Groups() and Dashboard() do not run every check twice per request
        return $this->results ??= $this->getRunner()->run($this->getChecks());
    }

    /**
     * @return array<string, HealthCheck>
     */
    protected function getChecks(): array
    {
        return $this->checks ??= CheckRegistry::singleton()->getChecks();
    }

    protected function getReport(): HealthReport
    {
        return $this->report ??= HealthReport::create(
            $this->getResults(),
            array_map(static fn (HealthCheck $check) => $check->getCategory(), $this->getChecks())
        );
    }

    protected function getRunner(): HealthRunner
    {
        return new HealthRunner(Injector::inst()->get(LoggerInterface::class));
    }

    private function resultToArrayData(CheckResult $result): ArrayData
    {
        $actions = ArrayList::create();
        foreach ($result->actions as $action) {
            $actions->push(ArrayData::create(['Title' => $action['title'], 'Url' => $action['url']]));
        }

        $details = ArrayList::create();
        foreach ($result->details as $detail) {
            $details->push(ArrayData::create(['Text' => $detail]));
        }

        $category = $this->getChecks()[$result->check]?->getCategory() ?? '';

        return ArrayData::create([
            'Check' => $result->check,
            'Status' => $result->status->value,
            'Label' => $result->label,
            'Description' => $result->description,
            // A check can set its own text, otherwise the badge names the category, which also sets its colour
            'Badge' => $result->badge !== '' ? $result->badge : ($category !== '' ? Category::label($category) : ''),
            // Only characters that are safe in a CSS class, whatever key another module has chosen
            'Category' => (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($category)),
            'Actions' => $actions,
            'Details' => $details,
        ]);
    }
}
