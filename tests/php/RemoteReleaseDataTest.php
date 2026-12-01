<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Version\RemoteReleaseData;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use SilverStripe\Core\Config\Config;
use Symfony\Component\Cache\Psr16Cache;

class RemoteReleaseDataTest extends HealthTestCase
{
    private array $requests = [];

    private function createSource(
        array $responses,
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null
    ): RemoteReleaseData {
        $this->requests = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->requests));

        return new RemoteReleaseData(
            new Client(['handler' => $stack]),
            $cache ?? new Psr16Cache(new ArrayAdapter()),
            $logger ?? new NullLogger()
        );
    }

    public function testFailedRequestsAreLoggedOncePerBatchWithTheReason(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->logicalAnd(
                $this->stringContains('(2)'),
                $this->stringContains('a/one'),
                $this->stringContains('b/two'),
                $this->stringContains('503')
            ));

        $source = $this->createSource([new Response(503), new Response(200, [], 'not json')], null, $logger);

        $this->assertSame(['a/one' => null, 'b/two' => null], $source->getStableVersionsFor(['a/one', 'b/two']));
    }

    public function testSuccessfulRequestsLogNothing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $body = json_encode(['packages' => ['a/one' => [['version' => '1.0.0']]]]);
        $this->createSource([new Response(200, [], $body)], null, $logger)->getStableVersions('a/one');
    }

    public function testStableVersionsAreExtractedFromPackagistMetadata(): void
    {
        $body = json_encode(['packages' => ['silverstripe/framework' => [
            ['version' => '6.3.12'],
            ['version' => '6.3.11'],
            ['version' => '6.4.0-beta1'],
            ['version' => 'dev-main'],
            ['version' => 'v5.4.2'],
        ]]]);

        $versions = $this->createSource([new Response(200, [], $body)])->getStableVersions('silverstripe/framework');

        $this->assertSame(['6.3.12', '6.3.11', '5.4.2'], $versions);
        $this->assertSame(
            'https://repo.packagist.org/p2/silverstripe/framework.json',
            (string) $this->requests[0]['request']->getUri()
        );
        $this->assertSame('silverstripe-site-health', $this->requests[0]['request']->getHeaderLine('User-Agent'));
    }

    public function testResultIsCachedSoTheSecondCallDoesNotAskAgain(): void
    {
        $body = json_encode(['packages' => ['silverstripe/cms' => [['version' => '6.3.1']]]]);
        // Only one response is queued: a second request would fail and make the second result null
        $source = $this->createSource([new Response(200, [], $body)]);

        $this->assertSame(['6.3.1'], $source->getStableVersions('silverstripe/cms'));
        $this->assertSame(['6.3.1'], $source->getStableVersions('silverstripe/cms'));
        $this->assertCount(1, $this->requests);
    }

    public function testFailuresReturnNullAndAreCachedBriefly(): void
    {
        $source = $this->createSource([
            new Response(503),
            new Response(200, [], json_encode(['packages' => ['a/b' => [['version' => '1.0.0']]]])),
        ]);

        $this->assertNull($source->getStableVersions('a/b'));
        // The retry would succeed, but we must not hammer a server that just failed
        $this->assertNull($source->getStableVersions('a/b'));
        $this->assertCount(1, $this->requests);
    }

    public function testMalformedAndUnexpectedResponsesAreTreatedAsUnavailable(): void
    {
        $this->assertNull($this->createSource([new Response(200, [], 'not json')])->getStableVersions('a/b'));
        $this->assertNull($this->createSource([new Response(200, [], '{"packages":{}}')])->getStableVersions('a/b'));
    }

    public function testPackageNamesThatCouldChangeTheUrlAreRejectedWithoutARequest(): void
    {
        $source = $this->createSource([new Response(200, [], '{}')]);

        $this->assertNull($source->getStableVersions('../../evil'));
        $this->assertNull($source->getStableVersions('a/b?x=1'));
        $this->assertNull($source->getStableVersions('nopackage'));
        $this->assertCount(0, $this->requests);
    }

    public function testManyPackagesAreFetchedTogetherAndCachedOnesAreSkipped(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('packagist_' . sha1('cached/pkg'), ['data' => ['9.9.9']]);

        $source = $this->createSource([
            new Response(200, [], json_encode(['packages' => ['a/one' => [['version' => '1.2.3']]]])),
            new Response(404),
            new Response(
                200,
                [],
                json_encode(['packages' => ['c/three' => [['version' => '3.0.0'], ['version' => 'dev-main']]]])
            ),
        ], $cache);

        $result = $source->getStableVersionsFor(['a/one', 'cached/pkg', 'missing/pkg', 'c/three', 'a/one', 'bad name']);

        $this->assertSame(['1.2.3'], $result['a/one']);
        $this->assertSame(['9.9.9'], $result['cached/pkg']);
        $this->assertNull($result['missing/pkg']);
        $this->assertSame(['3.0.0'], $result['c/three']);
        $this->assertNull($result['bad name']);
        $this->assertCount(3, $this->requests, 'cached, duplicate and invalid names make no request');
    }

    public function testPhpCyclesAreNormalised(): void
    {
        $body = json_encode([
            ['cycle' => '8.5', 'eol' => '2029-12-31', 'support' => '2027-12-31', 'latest' => '8.5.13'],
            ['cycle' => '5.6', 'eol' => true, 'support' => false],
            ['nonsense' => 1],
        ]);

        $this->assertSame(
            [
                ['cycle' => '8.5', 'eol' => '2029-12-31', 'support' => '2027-12-31'],
                ['cycle' => '5.6', 'eol' => false, 'support' => false],
            ],
            $this->createSource([new Response(200, [], $body)])->getCycles('php')
        );
        $this->assertSame('https://endoflife.date/api/php.json', (string) $this->requests[0]['request']->getUri());
    }

    private function advisoriesResponse(array $advisories): Response
    {
        return new Response(200, [], json_encode(['advisories' => $advisories]));
    }

    public function testAdvisoriesAreReducedAndPackagesWithoutAnyAreClean(): void
    {
        $source = $this->createSource([$this->advisoriesResponse([
            'a/one' => [[
                'advisoryId' => 'PKSA-1',
                'packageName' => 'a/one',
                'remoteId' => 'a/one/2026-01.yaml',
                'title' => 'Bad thing',
                'link' => 'https://example.com/1',
                'cve' => 'CVE-2026-1',
                'affectedVersions' => '<1.2.0',
                'severity' => 'high',
                'sources' => [['name' => 'x', 'remoteId' => 'y']],
            ], ['nonsense' => true]],
        ])]);

        $result = $source->getSecurityAdvisories(['a/one', 'b/two']);

        $this->assertSame([[
            'advisoryId' => 'PKSA-1',
            'title' => 'Bad thing',
            'link' => 'https://example.com/1',
            'cve' => 'CVE-2026-1',
            'affectedVersions' => '<1.2.0',
            'severity' => 'high',
        ]], $result['a/one']);
        $this->assertSame([], $result['b/two'], 'the API only lists packages that have advisories');
        $this->assertCount(1, $this->requests, 'both packages fit one request');

        $uri = (string) $this->requests[0]['request']->getUri();
        $this->assertStringStartsWith('https://packagist.org/api/security-advisories/?', $uri);
        $this->assertStringContainsString('a%2Fone', $uri);
        $this->assertStringContainsString('b%2Ftwo', $uri);
    }

    public function testAdvisoriesAreRequestedInChunksAndEachChunkFailsOnItsOwn(): void
    {
        Config::modify()->set(RemoteReleaseData::class, 'advisories_chunk_size', 2);
        $source = $this->createSource([
            $this->advisoriesResponse([]),
            new Response(503),
            $this->advisoriesResponse(['e/five' => [[
                'advisoryId' => 'PKSA-5',
                'title' => 'T',
                'affectedVersions' => '<2.0.0',
            ]]]),
        ]);

        $result = $source->getSecurityAdvisories(['a/one', 'b/two', 'c/three', 'd/four', 'e/five']);

        $this->assertCount(3, $this->requests, 'five packages in chunks of two');
        $this->assertSame([], $result['a/one']);
        $this->assertSame([], $result['b/two']);
        $this->assertNull($result['c/three'], 'the failed chunk is unknown, not clean');
        $this->assertNull($result['d/four']);
        $this->assertSame('PKSA-5', $result['e/five'][0]['advisoryId']);
    }

    public function testAdvisoriesAreCachedPerPackageSoOnlyNewPackagesAreAskedFor(): void
    {
        $source = $this->createSource([
            $this->advisoriesResponse(['a/one' => [[
                'advisoryId' => 'PKSA-1',
                'title' => 'T',
                'affectedVersions' => '<2.0.0',
            ]]]),
            $this->advisoriesResponse([]),
        ]);

        $source->getSecurityAdvisories(['a/one']);
        $second = $source->getSecurityAdvisories(['a/one', 'b/two']);

        $this->assertCount(2, $this->requests);
        $this->assertStringNotContainsString('a%2Fone', (string) $this->requests[1]['request']->getUri());
        $this->assertSame('PKSA-1', $second['a/one'][0]['advisoryId']);
        $this->assertSame([], $second['b/two']);
    }

    public function testAnUnexpectedAdvisoriesResponseIsUnknownAndInvalidNamesMakeNoRequest(): void
    {
        $source = $this->createSource([new Response(200, [], '{"something":"else"}')]);

        $this->assertSame(['a/one' => null], $source->getSecurityAdvisories(['a/one']));
        $this->assertSame(['../x' => null], $source->getSecurityAdvisories(['../x']));
        $this->assertCount(1, $this->requests);
    }

    public function testCyclesAreCachedPerProductAndProductNamesAreValidated(): void
    {
        $body = json_encode([['cycle' => '8.0', 'eol' => '2026-04-30', 'support' => '2026-04-30']]);
        $source = $this->createSource([new Response(200, [], $body)]);

        $this->assertNotNull($source->getCycles('mysql'));
        $this->assertNotNull($source->getCycles('mysql'));
        $this->assertCount(1, $this->requests);
        $this->assertSame('https://endoflife.date/api/mysql.json', (string) $this->requests[0]['request']->getUri());

        $this->assertNull($source->getCycles('../etc/passwd'));
        $this->assertNull($source->getCycles('MySQL'));
        $this->assertCount(1, $this->requests);
    }

    public function testNothingIsOlderThanNothing(): void
    {
        $this->assertNull($this->createSource([])->getOldestDataTimestamp());
    }

    public function testFreshlyFetchedDataIsAsOldAsNow(): void
    {
        $body = json_encode(['packages' => ['a/one' => [['version' => '1.0.0']]]]);
        $source = $this->createSource([new Response(200, [], $body)]);

        $source->getStableVersions('a/one');

        $this->assertEqualsWithDelta(time(), $source->getOldestDataTimestamp(), 5);
    }

    public function testCachedDataKeepsTheTimeItWasFetchedAndTheOldestWins(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('packagist_' . sha1('a/one'), ['data' => ['1.0.0'], 'at' => 1000000], 3600);
        $cache->set('packagist_' . sha1('b/two'), ['data' => ['2.0.0'], 'at' => 500000], 3600);
        $cache->set('packagist_' . sha1('c/three'), ['data' => ['3.0.0'], 'at' => 2000000], 3600);
        $source = $this->createSource([], $cache);

        $source->getStableVersionsFor(['a/one', 'b/two', 'c/three']);

        $this->assertSame(500000, $source->getOldestDataTimestamp());
        $this->assertCount(0, $this->requests, 'all of it came from the cache');
    }

    public function testRememberedFailuresDoNotCountAsData(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('packagist_' . sha1('a/one'), ['data' => null, 'at' => 100], 300);
        $cache->set('packagist_' . sha1('b/two'), ['data' => ['2.0.0'], 'at' => 700000], 3600);
        $source = $this->createSource([], $cache);

        $source->getStableVersionsFor(['a/one', 'b/two']);

        $this->assertSame(700000, $source->getOldestDataTimestamp());
    }

    public function testDataCachedBeforeTheTimeWasRecordedMakesTheAgeUnknown(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('packagist_' . sha1('a/one'), ['data' => ['1.0.0']], 3600);
        $cache->set('packagist_' . sha1('b/two'), ['data' => ['2.0.0'], 'at' => 700000], 3600);
        $source = $this->createSource([], $cache);

        $source->getStableVersionsFor(['a/one', 'b/two']);

        $this->assertNull($source->getOldestDataTimestamp(), 'better no age than a wrong one');
    }

    public function testTheAgeOfAdvisoriesAndCyclesCountsToo(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $cache->set('advisories_' . sha1('a/one'), ['data' => [], 'at' => 300000], 3600);
        $cache->set(
            'cycles_php',
            ['data' => [['cycle' => '8.3', 'eol' => '2027-12-31', 'support' => '2025-12-31']], 'at' => 200000],
            3600
        );
        $source = $this->createSource([], $cache);

        $source->getSecurityAdvisories(['a/one']);
        $source->getCycles('php');

        $this->assertSame(200000, $source->getOldestDataTimestamp());
    }
}
