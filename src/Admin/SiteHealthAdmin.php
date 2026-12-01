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
use Psr\Log\LoggerInterface;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\View\Requirements;

/**
 * CMS section that shows the result of every registered {@link \Dpws\SiteHealth\Check\HealthCheck}.
 */
class SiteHealthAdmin extends LeftAndMain
{
    public const PERMISSION_VIEW = 'VIEW_SITE_HEALTH';

    private static string $url_segment = 'site-health';

    private static string $menu_title = 'Site Health';

    private static string $menu_icon_class = 'font-icon-checklist';

    private static string|array $required_permission_codes = self::PERMISSION_VIEW;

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

        return ArrayData::create([
            'Check' => $result->check,
            'Status' => $result->status->value,
            'Label' => $result->label,
            'Description' => $result->description,
            'Badge' => $result->badge,
            'Actions' => $actions,
            'Details' => $details,
        ]);
    }
}
