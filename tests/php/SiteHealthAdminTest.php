<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Admin\SiteHealthAdmin;
use Dpws\SiteHealth\Check\CheckRegistry;
use Dpws\SiteHealth\Tests\Fake\GoodCheck;
use Dpws\SiteHealth\Tests\Fake\RecommendedFakeCheck;
use Dpws\SiteHealth\Tests\Fake\XssCheck;
use SilverStripe\Core\Config\Config;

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
}
