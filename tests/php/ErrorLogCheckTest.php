<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\ErrorLogCheck;
use Dpws\SiteHealth\Check\Status;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogHandler;
use SilverStripe\Core\Config\Config;

class ErrorLogCheckTest extends HealthTestCase
{
    use UsesTemporaryDirectory;

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectories();
        parent::tearDown();
    }

    /**
     * @param HandlerInterface[]|null $handlers Null for a logger that is not Monolog
     */
    private function createCheck(
        ?array $handlers,
        bool $live,
        string $publicPath = '/definitely/not/here'
    ): ErrorLogCheck {
        return new class ($handlers, $live, $publicPath) extends ErrorLogCheck {
            public function __construct(private ?array $handlers, private bool $live, private string $publicPath)
            {
            }

            protected function getHandlers(): ?array
            {
                return $this->handlers;
            }

            protected function getPublicPath(): string
            {
                return $this->publicPath;
            }

            protected function isLive(): bool
            {
                return $this->live;
            }
        };
    }

    /**
     * @return array{0: string, 1: string} A project folder with a public/ folder and a logs/ folder
     */
    private function createProject(): array
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/', 'logs/');

        return [$project, $project . '/public'];
    }

    public function testNoDestinationIsARecommendationOnALiveSiteAndFineInDevelopment(): void
    {
        $live = $this->createCheck([], true)->run();
        $this->assertSame(Status::Recommended, $live->status);
        $this->assertStringContainsString('SS_ERROR_LOG', implode(' ', $live->details));

        $this->assertSame(Status::Good, $this->createCheck([], false)->run()->status);
    }

    public function testAHandlerThatDiscardsEverythingIsNotADestination(): void
    {
        $this->assertSame(Status::Recommended, $this->createCheck([new NullHandler()], true)->run()->status);
    }

    public function testALoggerThatIsNotMonologCannotBeInspected(): void
    {
        $result = $this->createCheck(null, true)->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('not Monolog', implode(' ', $result->details));
    }

    public function testAWritableLogOutsideThePublicFolderIsGood(): void
    {
        [$project, $public] = $this->createProject();
        file_put_contents($project . '/logs/silverstripe.log', "a line\n");

        $result = $this->createCheck([new StreamHandler($project . '/logs/silverstripe.log')], true, $public)->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('logs/silverstripe.log', $result->details[0]);
    }

    public function testALogThatDoesNotExistYetIsFineWhenItsFolderIsWritable(): void
    {
        [$project, $public] = $this->createProject();

        $this->assertSame(
            Status::Good,
            $this->createCheck([new StreamHandler($project . '/logs/new.log')], true, $public)->run()->status
        );
    }

    public function testTheErrorLogPathIsNormalised(): void
    {
        [$project, $public] = $this->createProject();
        // SS_ERROR_LOG="../logs/x.log" is appended to the base path unresolved
        $unresolved = $project . '/public/../logs/silverstripe.log';

        $result = $this->createCheck([new StreamHandler($unresolved)], true, $public)->run();

        $this->assertSame(Status::Good, $result->status, 'public/../logs is not in public/');
        $this->assertStringNotContainsString('/../', $result->details[0]);
    }

    public function testALogInThePublicFolderIsCritical(): void
    {
        [$project, $public] = $this->createProject();

        foreach (['/public/silverstripe.log', '/public/logs/silverstripe.log'] as $relative) {
            @mkdir(dirname($project . $relative), 0775, true);
            $result = $this->createCheck([new StreamHandler($project . $relative)], true, $public)->run();

            $this->assertSame(Status::Critical, $result->status, $relative);
            $this->assertStringContainsString('download', implode(' ', $result->details));
        }
    }

    public function testAFolderThatMerelyStartsWithPublicIsNotThePublicFolder(): void
    {
        $project = $this->makeTemporaryDirectory();
        $this->createPaths($project, 'public/', 'public-logs/');

        $result = $this->createCheck(
            [new StreamHandler($project . '/public-logs/x.log')],
            true,
            $project . '/public'
        )->run();

        $this->assertSame(Status::Good, $result->status);
    }

    public function testALogThatCannotBeWrittenIsCriticalOnALiveSiteAndARecommendationElsewhere(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write anywhere');
        }

        [$project, $public] = $this->createProject();
        chmod($project . '/logs', 0555);

        $handler = new StreamHandler($project . '/logs/silverstripe.log');
        $this->assertSame(Status::Critical, $this->createCheck([$handler], true, $public)->run()->status);
        $this->assertSame(Status::Recommended, $this->createCheck([$handler], false, $public)->run()->status);

        chmod($project . '/logs', 0775);
    }

    public function testALogInAFolderThatDoesNotExistCannotBeWritten(): void
    {
        $result = $this->createCheck([new StreamHandler('/definitely/not/here/x.log')], true)->run();

        $this->assertSame(Status::Critical, $result->status);
    }

    public function testAHugeLogShouldBeRotated(): void
    {
        [$project, $public] = $this->createProject();
        file_put_contents($project . '/logs/silverstripe.log', str_repeat('x', 200));
        Config::modify()->set(ErrorLogCheck::class, 'max_log_size', 100);

        $result = $this->createCheck([new StreamHandler($project . '/logs/silverstripe.log')], true, $public)->run();

        $this->assertSame(Status::Recommended, $result->status);
        $this->assertStringContainsString('logrotate', implode(' ', $result->details));
    }

    public function testHandlersWithoutAFileAreListedNotJudged(): void
    {
        $result = $this->createCheck(
            [new SyslogHandler('site-health'), new StreamHandler('php://stderr')],
            true
        )->run();

        $this->assertSame(Status::Good, $result->status);
        $details = implode("\n", $result->details);
        $this->assertStringContainsString('SyslogHandler', $details);
        $this->assertStringContainsString('php://stderr', $details);
    }

    public function testTheWorstProblemDecidesButEveryProblemIsListed(): void
    {
        [$project, $public] = $this->createProject();
        file_put_contents($project . '/public/silverstripe.log', str_repeat('x', 200));
        Config::modify()->set(ErrorLogCheck::class, 'max_log_size', 100);

        $result = $this->createCheck([new StreamHandler($project . '/public/silverstripe.log')], true, $public)->run();

        $this->assertSame(Status::Critical, $result->status);
        $details = implode("\n", $result->details);
        $this->assertStringContainsString('download', $details);
        $this->assertStringContainsString('logrotate', $details);
    }

    public function testTheRealLoggerCanBeInspected(): void
    {
        $check = new class extends ErrorLogCheck {
            public function handlers(): ?array
            {
                return $this->getHandlers();
            }
        };

        $handlers = $check->handlers();
        $this->assertTrue($handlers === null || is_array($handlers));
    }
}
