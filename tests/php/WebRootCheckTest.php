<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\Status;
use Dpws\SiteHealth\Check\WebRootCheck;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\SimpleCache\CacheInterface;
use SilverStripe\Core\Config\Config;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

class WebRootCheckTest extends HealthTestCase
{
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    private function createCheck(?string $documentRoot, string $public): WebRootCheck
    {
        return new class ($documentRoot, $public) extends WebRootCheck {
            public function __construct(private ?string $documentRoot, private string $public)
            {
            }

            protected function getDocumentRoot(): ?string
            {
                return $this->documentRoot;
            }

            protected function getPublicPath(): string
            {
                return $this->public;
            }
        };
    }

    /**
     * @return array{0: string, 1: string} Project folder and its public/ folder
     */
    private function createProject(): array
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php', '.env', 'composer.json', 'vendor/autoload.php');

        return [$project, $project . '/public'];
    }

    public function testDocumentRootIsPublic(): void
    {
        [, $public] = $this->createProject();

        $this->assertSame(Status::Good, $this->createCheck($public, $public)->run()->status);
        $this->assertSame(Status::Good, $this->createCheck($public . '/', $public)->run()->status, 'trailing slash');
    }

    public function testASymlinkedDocumentRootPointingAtPublicIsStillPublic(): void
    {
        [, $public] = $this->createProject();
        $links = $this->makeTemporaryDirectory();
        symlink($public, $links . '/current');

        $this->assertSame(Status::Good, $this->createCheck($links . '/current', $public)->run()->status);
    }

    public function testDocumentRootBeingTheProjectFolderExposesEverything(): void
    {
        [$project, $public] = $this->createProject();

        $result = $this->createCheck($project, $public)->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(2, $result->details);
    }

    public function testDocumentRootAboveTheProjectFolderExposesEverything(): void
    {
        [$project, $public] = $this->createProject();

        $this->assertSame(Status::Critical, $this->createCheck(dirname($project), $public)->run()->status);
    }

    public function testAnUnrelatedDocumentRootIsOnlyRecommended(): void
    {
        [, $public] = $this->createProject();
        $other = $this->makeTemporaryDirectory();

        $this->assertSame(Status::Recommended, $this->createCheck($other, $public)->run()->status);
    }

    public function testAFolderThatMerelyStartsWithTheSameTextIsNotAnAncestor(): void
    {
        $base = $this->makeTemporaryDirectory();
        $this->createPaths($base, 'site/public/index.php', 'sit/index.php');

        $result = $this->createCheck($base . '/sit', $base . '/site/public')->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testWithoutADocumentRootNothingCanBeJudged(): void
    {
        [, $public] = $this->createProject();

        $this->assertSame(Status::Recommended, $this->createCheck(null, $public)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('', $public)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck('/does/not/exist', $public)->run()->status);
    }

    /** @var array<int, array{request: Request}> */
    private array $history = [];

    /**
     * A check whose HTTP requests are answered from a queue and recorded in $this->history. Responses are used in
     * the order of the files of the test project: .env, composer.json, vendor/autoload.php.
     *
     * @param array<int, Response|\Throwable> $responses
     */
    private function createProbingCheck(
        string $documentRoot,
        string $project,
        array $responses,
        ?string $origin = 'https://example.test',
        ?CacheInterface $cache = null
    ): WebRootCheck {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $client = new Client(['handler' => $stack]);

        return new class (
            $documentRoot,
            $project,
            $origin,
            $client,
            $cache ?? new Psr16Cache(new ArrayAdapter())
        ) extends WebRootCheck {
            public function __construct(
                private string $documentRoot,
                private string $project,
                private ?string $origin,
                Client $client,
                CacheInterface $cache
            ) {
                parent::__construct($client, $cache);
            }

            protected function getDocumentRoot(): ?string
            {
                return $this->documentRoot;
            }

            protected function getPublicPath(): string
            {
                return $this->project . '/public';
            }

            protected function getProjectPath(): string
            {
                return $this->project;
            }

            protected function getOrigin(): ?string
            {
                return $this->origin;
            }
        };
    }

    private function blocked(int $status = 403): Response
    {
        return new Response($status, ['Content-Type' => 'text/html']);
    }

    /**
     * @return string[] Method and URL of every request that was made
     */
    private function requests(): array
    {
        return array_map(
            static fn (array $entry) => $entry['request']->getMethod() . ' ' . $entry['request']->getUri(),
            $this->history
        );
    }

    public function testFilesThatAreRefusedMakeItOnlyARecommendation(): void
    {
        [$project] = $this->createProject();

        $result = $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(403), $this->blocked(404), $this->blocked()]
        )
            ->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('its files are not served', $result->label);
        $this->assertStringContainsString('Only rewrite rules', $result->description);
        $this->assertContains('/.env is not served (HTTP 403)', $result->details);
        $this->assertContains('/composer.json is not served (HTTP 404)', $result->details);
        $this->assertContains('/vendor/autoload.php is not served (HTTP 403)', $result->details);
        $this->assertCount(5, $result->details, 'the two folders and the three files');
    }

    public function testOnlyHeadRequestsAreMadeSoNoFileIsEverDownloaded(): void
    {
        [$project] = $this->createProject();

        $this->createProbingCheck($project, $project, [$this->blocked(), $this->blocked(), $this->blocked()])->run();

        $this->assertSame(
            [
                'HEAD https://example.test/.env',
                'HEAD https://example.test/composer.json',
                'HEAD https://example.test/vendor/autoload.php',
            ],
            $this->requests()
        );
    }

    public function testADownloadableFileIsCriticalAndNamed(): void
    {
        [$project] = $this->createProject();
        $served = new Response(200, ['Content-Type' => 'application/octet-stream', 'Content-Length' => '120']);

        $result = $this->createProbingCheck($project, $project, [$served, $this->blocked(), $this->blocked()])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('can be downloaded over HTTP', $result->label);
        $this->assertContains('/.env can be downloaded (HTTP 200)', $result->details);
        $this->assertNotContains('/composer.json can be downloaded (HTTP 200)', $result->details);
    }

    public function testAPageOfTheSiteShownForEveryAddressIsNotTheFile(): void
    {
        [$project] = $this->createProject();
        $page = new Response(200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Length' => '5120']);

        $result = $this->createProbingCheck($project, $project, [$page, $page, $page])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertContains('/.env is not served (HTTP 200)', $result->details);
    }

    public function testAnHtmlAnswerWithExactlyTheSizeOfTheFileIsTheFile(): void
    {
        [$project] = $this->createProject();
        file_put_contents($project . '/composer.json', str_repeat('x', 321));
        $same = new Response(200, ['Content-Type' => 'text/html', 'Content-Length' => '321']);

        $result = $this->createProbingCheck($project, $project, [$this->blocked(), $same, $this->blocked()])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertContains('/composer.json can be downloaded (HTTP 200)', $result->details);
    }

    public function testARedirectIsNotFollowedAndIsNotTheFile(): void
    {
        [$project] = $this->createProject();
        $redirect = new Response(301, ['Location' => 'https://example.test/']);

        $result = $this->createProbingCheck($project, $project, [$redirect, $redirect, $redirect])->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertCount(3, $this->history, 'the redirect was not followed');
    }

    public function testRequestsThatFailLeaveItCriticalAndSayItWasNotTested(): void
    {
        [$project] = $this->createProject();
        $failure = new ConnectException('Connection refused', new Request('HEAD', 'https://example.test/.env'));

        $result = $this->createProbingCheck($project, $project, [$failure, $failure, $failure])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertStringContainsString('contains the whole project', $result->label);
        $details = $result->details;
        $this->assertStringContainsString('could not be requested over HTTP', end($details));
        $this->assertStringNotContainsString('refused', implode(' ', $result->details), 'no exception message');
    }

    public function testAServerErrorOrAMethodNotAllowedProvesNothing(): void
    {
        [$project] = $this->createProject();

        $result = $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(403), new Response(405), new Response(502)]
        )->run();

        $this->assertSame(Status::Critical, $result->status);
    }

    public function testADownloadableFileBeatsARequestThatFailed(): void
    {
        [$project] = $this->createProject();
        $served = new Response(200, ['Content-Type' => 'application/json']);
        $failure = new ConnectException('timeout', new Request('HEAD', 'https://example.test/.env'));

        $result = $this->createProbingCheck($project, $project, [$failure, $served, $this->blocked()])->run();

        $this->assertStringContainsString('can be downloaded', $result->label);
    }

    public function testNothingIsRequestedOnTheCommandLine(): void
    {
        [$project] = $this->createProject();

        $result = $this->createProbingCheck($project, $project, [], null)->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(2, $result->details, 'no probe, no extra lines');
        $this->assertSame([], $this->requests());
    }

    public function testNothingIsRequestedWhenTheDocumentRootIsThePublicFolder(): void
    {
        [$project] = $this->createProject();

        $result = $this->createProbingCheck($project . '/public', $project, [])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertSame([], $this->requests());
    }

    public function testTheProbeCanBeSwitchedOff(): void
    {
        Config::modify()->set(WebRootCheck::class, 'probe', false);
        [$project] = $this->createProject();

        $result = $this->createProbingCheck($project, $project, [])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertSame([], $this->requests());
    }

    public function testOnlyFilesThatExistAreRequested(): void
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php', 'composer.lock');

        $this->createProbingCheck($project, $project, [$this->blocked()])->run();

        $this->assertSame(['HEAD https://example.test/composer.lock'], $this->requests());
    }

    public function testWithoutAnyFileToAskForNothingIsRequested(): void
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php');

        $result = $this->createProbingCheck($project, $project, [])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertSame([], $this->requests());
    }

    public function testAProjectInAFolderBelowTheDocumentRootIsAskedForByItsPath(): void
    {
        $base = $this->makeTemporaryDirectory();
        $this->createPaths($base, 'app/public/index.php', 'app/.env', 'app/composer.json');

        $this->createProbingCheck($base, $base . '/app', [$this->blocked(), $this->blocked()])->run();

        $this->assertSame(
            ['HEAD https://example.test/app/.env', 'HEAD https://example.test/app/composer.json'],
            $this->requests()
        );
    }

    public function testASymlinkedFileIsStillAskedFor(): void
    {
        $project = $this->makeTemporaryDirectory();
        $shared = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/index.php');
        $this->createPaths($shared, '.env');
        symlink($shared . '/.env', $project . '/.env');

        $this->createProbingCheck($project, $project, [$this->blocked()])->run();

        $this->assertSame(['HEAD https://example.test/.env'], $this->requests());
    }

    public function testTheAnswerIsReusedSoThePageDoesNotAskAgain(): void
    {
        [$project] = $this->createProject();
        $cache = new Psr16Cache(new ArrayAdapter());

        $first = $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(), $this->blocked(), $this->blocked()],
            'https://example.test',
            $cache
        )
            ->run();
        $made = count($this->history);
        $second = $this->createProbingCheck($project, $project, [], 'https://example.test', $cache)->run();

        $this->assertSame(3, $made);
        $this->assertSame([], $this->requests(), 'the second run asked nobody');
        $this->assertEquals($first->details, $second->details);
        $this->assertSame(Status::Recommended, $second->status);
    }

    public function testADifferentAddressOfTheSiteIsNotServedFromTheCache(): void
    {
        [$project] = $this->createProject();
        $cache = new Psr16Cache(new ArrayAdapter());
        $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(), $this->blocked(), $this->blocked()],
            'https://one.test',
            $cache
        )->run();

        $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(), $this->blocked(), $this->blocked()],
            'https://two.test:8443',
            $cache
        )->run();

        $this->assertSame('HEAD https://two.test:8443/.env', $this->requests()[0]);
    }

    public function testAnUnclearAnswerIsRememberedForAShorterTimeThanAClearOne(): void
    {
        Config::modify()->set(WebRootCheck::class, 'probe_lifetime', 600);
        Config::modify()->set(WebRootCheck::class, 'probe_failure_lifetime', 1);
        [$project] = $this->createProject();
        $cache = new Psr16Cache(new ArrayAdapter());
        $failure = new ConnectException('x', new Request('HEAD', 'https://example.test/.env'));

        $this->createProbingCheck(
            $project,
            $project,
            [$failure, $failure, $failure],
            'https://example.test',
            $cache
        )->run();
        sleep(2);
        $this->createProbingCheck(
            $project,
            $project,
            [$this->blocked(), $this->blocked(), $this->blocked()],
            'https://example.test',
            $cache
        )->run();

        $this->assertCount(3, $this->history, 'asked again after the short wait');
    }

    public function testTheShippedConfigurationListsTheFilesThatMatter(): void
    {
        $files = (array) WebRootCheck::config()->get('probe_files');

        $this->assertContains('.env', $files);
        $this->assertContains('composer.json', $files);
        $this->assertContains('vendor/autoload.php', $files);
        $this->assertTrue(WebRootCheck::config()->get('probe'));
    }
}
