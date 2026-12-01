<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Admin\SiteHealthAdmin;
use Dpws\SiteHealth\Check\Category;
use Dpws\SiteHealth\Check\CheckRegistry;
use Dpws\SiteHealth\Info\InfoRegistry;
use Dpws\SiteHealth\Version\DataRefresher;
use Dpws\SiteHealth\Tests\Fake\CustomBadgeCheck;
use Dpws\SiteHealth\Tests\Fake\FakeInfoProvider;
use Dpws\SiteHealth\Tests\Fake\GoodCheck;
use Dpws\SiteHealth\Tests\Fake\RecommendedFakeCheck;
use Dpws\SiteHealth\Tests\Fake\UncategorisedCheck;
use Dpws\SiteHealth\Tests\Fake\XssCheck;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Config\Config;
use SilverStripe\Security\SecurityToken;

class SiteHealthAdminTest extends HealthTestCase
{
    /**
     * @param string[] $checks
     */
    private function render(array $checks): string
    {
        Config::modify()->set(CheckRegistry::class, 'checks', $checks);
        Config::modify()->set(CheckRegistry::class, 'disabled_checks', []);

        $admin = SiteHealthAdmin::create();

        return (string) $admin->renderWith($admin->getTemplatesWithSuffix('_Content'));
    }

    public function testContentTemplateGroupsResultsByStatusAndEscapesOutput(): void
    {
        $html = $this->render([XssCheck::class, GoodCheck::class]);

        $this->assertStringContainsString('site-health__group--critical', $html);
        $this->assertStringContainsString('site-health__group--good', $html);
        $this->assertStringContainsString('data-check="xss"', $html);

        // Critical group is open, passed group is collapsed
        $this->assertMatchesRegularExpression(
            '/<details class="site-health__group site-health__group--critical" open>/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression('/site-health__group--good"[^>]* open/', $html);

        // Plain text from checks must never become markup
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testDashboardShowsTheHeadlineNumbersAndAScorePerCategory(): void
    {
        // XssCheck is critical (security), GoodCheck passes (server): 1 of 2 passed, score 40
        $html = $this->render([XssCheck::class, GoodCheck::class]);

        $this->assertStringContainsString('site-health__pill--critical', $html);
        $this->assertMatchesRegularExpression(
            '#site-health__card-value site-health__value--critical">\s*40 / 100#',
            $html
        );
        $this->assertMatchesRegularExpression('#site-health__card-value">\s*1 / 2#', $html);

        // One critical issue: the overall card and the Critical issues card are both red, the Warnings card is not
        $this->assertSame(2, substr_count($html, 'site-health__card--critical'));
        $this->assertStringContainsString('site-health__card site-health__card--good', $html, 'no warnings: green');

        $this->assertStringContainsString('data-category="security"', $html);
        $this->assertStringContainsString('data-category="server"', $html);
        $this->assertStringContainsString('style="width: 0%"', $html, 'the security category has a score of 0');
        $this->assertStringContainsString('style="width: 100%"', $html, 'the server category has a score of 100');
        $this->assertLessThan(
            strpos($html, 'data-category="server"'),
            strpos($html, 'data-category="security"'),
            'security is listed first'
        );
    }

    public function testEverythingSitsInOnePanelUnderATitle(): void
    {
        $html = $this->render([XssCheck::class, GoodCheck::class]);

        $this->assertSame(1, substr_count($html, 'class="site-health__panel"'));
        $this->assertSame(1, substr_count($html, '<h1 class="site-health__title">'));
        $this->assertStringContainsString('Health check', strip_tags($html));

        // Title first, then the dashboard, then the individual results, all inside the panel
        $panel = strpos($html, 'class="site-health__panel"');
        $title = strpos($html, 'site-health__title');
        $cards = strpos($html, 'site-health__cards');
        $results = strpos($html, 'site-health__group--critical');
        $this->assertTrue($panel < $title && $title < $cards && $cards < $results);
        $this->assertGreaterThan(
            strrpos($html, 'site-health__result'),
            strrpos($html, '</div>'),
            'the panel is closed after the last result'
        );
    }

    public function testRecommendationsAloneDoNotLookCritical(): void
    {
        $html = $this->render([RecommendedFakeCheck::class, GoodCheck::class]);

        $this->assertStringContainsString('site-health__pill--recommended', $html);
        $this->assertStringNotContainsString('site-health__group--critical', $html);
        $this->assertStringNotContainsString('site-health__value--critical', $html);
    }

    public function testAHealthySiteIsMarkedGoodWithAFullScore(): void
    {
        $html = $this->render([GoodCheck::class]);

        $this->assertStringContainsString('site-health__pill--good', $html);
        $this->assertMatchesRegularExpression(
            '#site-health__card-value site-health__value--good">\s*100 / 100#',
            $html
        );
    }

    private function createInfoAdmin(): SiteHealthAdmin
    {
        Config::modify()->set(CheckRegistry::class, 'checks', [GoodCheck::class]);
        Config::modify()->set(CheckRegistry::class, 'disabled_checks', []);
        Config::modify()->set(InfoRegistry::class, 'providers', [FakeInfoProvider::class]);
        Config::modify()->set(InfoRegistry::class, 'disabled_providers', []);

        return SiteHealthAdmin::create();
    }

    private function renderInfo(): string
    {
        $admin = $this->createInfoAdmin()->setCurrentTab('info');

        return (string) $admin->renderWith($admin->getTemplatesWithSuffix('_Content'));
    }

    private function exportedText(string $html): string
    {
        $this->assertSame(
            1,
            preg_match('#<textarea[^>]*id="site-health-export-text"[^>]*>(.*?)</textarea>#s', $html, $m)
        );

        $this->assertStringNotContainsString('<br', $m[1], 'new lines must stay new lines in the copied text');
        $this->assertStringContainsString("\n", $m[1]);

        return html_entity_decode($m[1]);
    }

    public function testBothTabsAreLinkedAndTheCurrentOneIsMarked(): void
    {
        $status = $this->render([GoodCheck::class]);
        $this->assertMatchesRegularExpression(
            '#site-health__tab site-health__tab--active"[^>]*aria-current="page">\s*Status#',
            $status
        );
        $this->assertStringContainsString('site-health/info', $status);

        $info = $this->renderInfo();
        $this->assertMatchesRegularExpression(
            '#site-health__tab site-health__tab--active"[^>]*aria-current="page">\s*Info#',
            $info
        );
        $this->assertSame(1, substr_count($info, 'aria-current="page"'));
    }

    public function testTheInfoTabShowsSectionsAndNotTheStatusDashboard(): void
    {
        $html = $this->renderInfo();

        $this->assertStringContainsString('Fake section', $html);
        $this->assertStringContainsString('Visible field', $html);
        $this->assertStringContainsString('About the fake section', $html);
        $this->assertStringNotContainsString('site-health__cards', $html);
        $this->assertStringNotContainsString('site-health__group--', $html);
        $this->assertSame(1, substr_count($html, 'class="site-health__panel"'));
    }

    public function testValuesAreFormattedAndEverythingIsEscaped(): void
    {
        $html = $this->renderInfo();

        $this->assertMatchesRegularExpression('#A flag\s*</th>\s*<td>\s*Yes#', $html);
        $this->assertStringContainsString('alpha: 1', $html);
        $this->assertStringContainsString('beta: No', $html);
        $this->assertStringContainsString(
            'class="site-health__count">5<',
            $html,
            'the section shows how many fields it has'
        );

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>Label</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testPrivateFieldsAreShownOnScreenMarkedAndLeftOutOfTheCopyText(): void
    {
        $html = $this->renderInfo();

        $this->assertStringContainsString(
            'secret.example.com',
            $html,
            'private fields are visible to the administrator'
        );
        $this->assertStringContainsString('site-health__row--private', $html);
        $this->assertStringContainsString('site-health__private', $html);

        $text = $this->exportedText($html);
        $this->assertStringContainsString('visible: shown and exported', $text);
        $this->assertStringContainsString('### fake (4) ###', $text);
        $this->assertStringNotContainsString('secret.example.com', $text);
        $this->assertStringNotContainsString('hidden:', $text);
    }

    public function testTheCopyButtonPointsAtTheExportTextAndTheDownloadAtTheExportAction(): void
    {
        $html = $this->renderInfo();

        $this->assertStringContainsString('data-site-health-copy="site-health-export-text"', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*site-health/export"[^>]*download#', $html);
    }

    public function testTheExportActionDownloadsJsonWithoutPrivateFields(): void
    {
        $response = $this->createInfoAdmin()->export(new HTTPRequest('GET', 'export'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->getHeader('Content-Type'));
        $this->assertStringContainsString('attachment', $response->getHeader('Content-Disposition'));
        $this->assertStringContainsString('.json', $response->getHeader('Content-Disposition'));
        $this->assertSame('no-store', $response->getHeader('Cache-Control'));

        $data = json_decode($response->getBody(), true);
        $this->assertSame('shown and exported', $data['sections']['fake']['fields']['visible']);
        $this->assertArrayNotHasKey('hidden', $data['sections']['fake']['fields']);
        $this->assertStringNotContainsString('secret.example.com', $response->getBody());
    }

    public function testTheBreadcrumbNamesTheInfoTab(): void
    {
        $admin = $this->createInfoAdmin();
        $this->assertCount(1, $admin->Breadcrumbs());

        $crumbs = $admin->setCurrentTab('info')->Breadcrumbs();
        $this->assertCount(2, $crumbs);
        $this->assertSame('Info', $crumbs->last()->Title);
    }

    public function testAnUnknownTabFallsBackToStatus(): void
    {
        $this->assertFalse($this->createInfoAdmin()->setCurrentTab('nonsense')->IsInfo());
    }

    public function testTheBadgeNamesTheCategoryOfTheCheckAndCarriesItsColourClass(): void
    {
        $html = $this->render([GoodCheck::class]);

        // The label has an ampersand, which the template writes as an entity
        $label = htmlspecialchars(Category::label('server'), ENT_QUOTES);
        $this->assertStringContainsString(
            '<span class="site-health__badge site-health__badge--server">' . $label . '</span>',
            $html
        );
    }

    public function testACheckCanStillSetItsOwnBadgeText(): void
    {
        $html = $this->render([CustomBadgeCheck::class]);

        $this->assertMatchesRegularExpression('#site-health__badge[^"]*">\s*Custom text\s*</span>#', $html);
    }

    public function testACategoryKeyIsReducedToCharactersThatAreSafeInAClass(): void
    {
        $html = $this->render([CustomBadgeCheck::class]);

        $this->assertStringContainsString('site-health__badge site-health__badge--mymoduleb"', $html);
        $this->assertStringContainsString(
            'data-category="My Module!&quot;&gt;&lt;b&gt;"',
            $html,
            'still escaped elsewhere'
        );
        $this->assertStringNotContainsString('"><b>', $html);
    }

    public function testACheckWithoutACategoryHasNoBadge(): void
    {
        $html = $this->render([UncategorisedCheck::class]);

        $this->assertStringContainsString('data-check="uncategorised"', $html);
        $this->assertStringNotContainsString('class="site-health__badge', $html);
    }

    public function testTheClockDataHasTheServerTimeAndMessagesWithPlaceholders(): void
    {
        $admin = new class extends SiteHealthAdmin {
            protected function getServerTime(): int
            {
                return 1796157015;
            }
        };

        $clock = $admin->Clock();

        $this->assertSame(1796157015, $clock->ServerTime);
        $this->assertSame('Server clock', $clock->Title);
        $this->assertStringContainsString('{amount}', $clock->ServerBehind);
        $this->assertStringContainsString('{amount}', $clock->ServerAhead);
        $this->assertStringContainsString('{time}', $clock->Browser);
        $this->assertStringContainsString('{timezone}', $clock->Browser);
        $this->assertStringNotContainsString('SiteHealthAdmin.', $clock->InSync . $clock->Hint, 'translated');
    }

    public function testTheInfoTabRendersTheClockElementForTheBrowserToFill(): void
    {
        $html = $this->renderInfo();

        $this->assertSame(1, substr_count($html, '<site-health-clock '));
        $this->assertSame(1, preg_match('#<site-health-clock [^>]*data-server-time="(\d+)"#', $html, $m));
        $this->assertEqualsWithDelta(time(), (int) $m[1], 60);
        foreach (['title', 'in-sync', 'server-behind', 'server-ahead', 'hint', 'browser'] as $attribute) {
            $this->assertMatchesRegularExpression('#<site-health-clock [^>]*data-' . $attribute . '="[^"]+"#', $html);
        }
        $this->assertStringContainsString('data-server-behind="The clock of the server is {amount} behind', $html);
        $this->assertStringNotContainsString('SiteHealthAdmin.CLOCK', $html, 'no untranslated keys');
    }

    public function testTheStatusTabHasNoClock(): void
    {
        $this->assertStringNotContainsString('site-health-clock', $this->render([GoodCheck::class]));
    }

    private function createRefreshAdmin(int $wait = 0, ?int $dataTimestamp = null): SiteHealthAdmin
    {
        Config::modify()->set(CheckRegistry::class, 'checks', [GoodCheck::class]);
        Config::modify()->set(CheckRegistry::class, 'disabled_checks', []);

        $refresher = new class ($wait) extends DataRefresher {
            public int $calls = 0;

            public function __construct(private int $wait)
            {
            }

            public function refresh(): int
            {
                $this->calls++;

                return $this->wait;
            }
        };

        return new class ($refresher, $dataTimestamp) extends SiteHealthAdmin {
            public function __construct(public DataRefresher $refresher, private ?int $dataTimestamp)
            {
                parent::__construct();
            }

            protected function getRefresher(): DataRefresher
            {
                return $this->refresher;
            }

            protected function getDataTimestamp(): ?int
            {
                return $this->dataTimestamp;
            }
        };
    }

    private function postRefresh(array $postVars): HTTPRequest
    {
        return new HTTPRequest('POST', 'refresh', [], $postVars);
    }

    private function tokenVars(): array
    {
        return [SecurityToken::inst()->getName() => SecurityToken::inst()->getValue()];
    }

    private function renderAdmin(SiteHealthAdmin $admin): string
    {
        return (string) $admin->renderWith($admin->getTemplatesWithSuffix('_Content'));
    }

    public function testTheRefreshActionClearsTheDataAndComesBackWithAMessage(): void
    {
        $admin = $this->createRefreshAdmin();

        $response = $admin->refresh($this->postRefresh($this->tokenVars()));

        $this->assertSame(1, $admin->refresher->calls);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('site-health?refreshed=done', $response->getHeader('Location'));
    }

    public function testARefreshInsideTheCooldownSaysSo(): void
    {
        $admin = $this->createRefreshAdmin(40);

        $response = $admin->refresh($this->postRefresh($this->tokenVars()));

        $this->assertStringContainsString('refreshed=wait', $response->getHeader('Location'));
    }

    public function testTheRefreshActionRefusesARequestWithoutTheSecurityToken(): void
    {
        $admin = $this->createRefreshAdmin();

        try {
            $admin->refresh($this->postRefresh([]));
            $this->fail('A POST without a token must be refused');
        } catch (HTTPResponse_Exception $e) {
            $this->assertSame(400, $e->getResponse()->getStatusCode());
        }

        $this->assertSame(0, $admin->refresher->calls, 'nothing was cleared');
    }

    public function testTheRefreshActionRefusesAGetEvenWithAValidToken(): void
    {
        $admin = $this->createRefreshAdmin();

        try {
            $admin->refresh(new HTTPRequest('GET', 'refresh', $this->tokenVars()));
            $this->fail('A GET must be refused');
        } catch (HTTPResponse_Exception $e) {
            $this->assertSame(400, $e->getResponse()->getStatusCode());
        }

        $this->assertSame(0, $admin->refresher->calls);
    }

    public function testTheRefreshActionIsAllowedOnlyThroughTheAdminPermission(): void
    {
        $this->assertArrayHasKey('refresh', array_flip((array) SiteHealthAdmin::config()->get('allowed_actions')));
        $this->assertSame(['VIEW_SITE_HEALTH'], (array) SiteHealthAdmin::config()->get('required_permission_codes'));
    }

    public function testTheStatusTabHasACheckAgainButtonInAPostFormWithTheToken(): void
    {
        $html = $this->renderAdmin($this->createRefreshAdmin());

        $this->assertMatchesRegularExpression(
            '#<form class="site-health__refresh-form" method="post" action="[^"]*refresh"#',
            $html
        );
        $this->assertMatchesRegularExpression('#<button type="submit"[^>]*>Check again</button>#', $html);
        $name = SecurityToken::inst()->getName();
        $this->assertMatchesRegularExpression('#<input type="hidden" name="' . $name . '" value="[^"]+"#', $html);
    }

    public function testTheAgeOfTheDataIsShownWhenItIsKnown(): void
    {
        $html = $this->renderAdmin($this->createRefreshAdmin(0, time() - 3 * 3600));

        $expected = 'Release and security data \(Packagist, endoflife\.date\) was fetched 3 hours ago '
            . '\(\d{4}-\d\d-\d\d \d\d:\d\d\)\.';
        $this->assertMatchesRegularExpression('#class="site-health__data-age">' . $expected . '#', $html);
    }

    public function testNoAgeIsShownWhenItIsNotKnown(): void
    {
        $html = $this->renderAdmin($this->createRefreshAdmin(0, null));

        $this->assertStringNotContainsString('site-health__data-age', $html);
        $this->assertStringContainsString('Check again', $html, 'the button is there anyway');
    }

    public function testTheMessageAfterARefreshComesFromAFixedList(): void
    {
        $done = $this->createRefreshAdmin();
        $done->setRequest(new HTTPRequest('GET', '/', ['refreshed' => 'done']));
        $wait = $this->createRefreshAdmin();
        $wait->setRequest(new HTTPRequest('GET', '/', ['refreshed' => 'wait']));
        $other = $this->createRefreshAdmin();
        $other->setRequest(new HTTPRequest('GET', '/', ['refreshed' => '<script>alert(1)</script>']));

        $this->assertStringContainsString('role="status">The data was refreshed.<', $this->renderAdmin($done));
        $this->assertStringContainsString('Try again in a minute.', $this->renderAdmin($wait));
        $this->assertStringNotContainsString('site-health__refresh-message', $this->renderAdmin($other));
        $this->assertStringNotContainsString('alert(1)', $this->renderAdmin($other));
    }
}
