<?php

namespace Dpws\SiteHealth\Tests;

use Dpws\SiteHealth\Check\DiskSpaceCheck;
use Dpws\SiteHealth\Check\Status;
use PHPUnit\Framework\Attributes\DataProvider;

class DiskSpaceCheckTest extends HealthTestCase
{
    private const MB = 1024 * 1024;

    private const GB = 1024 * 1024 * 1024;

    /**
     * @param array<int, array{paths: string[], free: float|null, total: float|null}> $filesystems
     */
    private function createCheck(array $filesystems): DiskSpaceCheck
    {
        return new class ($filesystems) extends DiskSpaceCheck {
            public function __construct(private array $filesystems)
            {
            }

            protected function getFilesystems(): array
            {
                return $this->filesystems;
            }
        };
    }

    private function disk(float $free, ?float $total = 100 * self::GB, string $name = 'Project'): array
    {
        return ['paths' => [$name], 'free' => $free, 'total' => $total];
    }

    public static function provideFreeSpace(): array
    {
        return [
            'plenty' => [50 * self::GB, Status::Good],
            'exactly the recommended amount' => [self::GB, Status::Good],
            'just below the recommended amount' => [self::GB - 1, Status::Recommended],
            'half a gigabyte' => [500 * self::MB, Status::Recommended],
            'exactly the critical amount' => [200 * self::MB, Status::Recommended],
            'just below the critical amount' => [200 * self::MB - 1, Status::Critical],
            'almost nothing' => [10 * self::MB, Status::Critical],
            'completely full' => [0, Status::Critical],
        ];
    }

    #[DataProvider('provideFreeSpace')]
    public function testStatus(float $free, Status $expected): void
    {
        $this->assertSame($expected, $this->createCheck([$this->disk($free)])->run()->status);
    }

    public function testTheFullestDiskDecides(): void
    {
        $result = $this->createCheck([
            $this->disk(80 * self::GB, 100 * self::GB, 'Project'),
            $this->disk(100 * self::MB, 10 * self::GB, 'Assets'),
        ])->run();

        $this->assertSame(Status::Critical, $result->status);
        $this->assertCount(2, $result->details, 'every disk is listed');
        $this->assertStringContainsString('Assets', $result->details[1]);
    }

    public function testASpaceThatCannotBeReadDoesNotHideTheOthers(): void
    {
        $result = $this->createCheck([
            $this->disk(50 * self::GB),
            ['paths' => ['Assets'], 'free' => null, 'total' => null],
        ])->run();

        $this->assertSame(Status::Good, $result->status);
        $this->assertStringContainsString('Assets', implode("\n", $result->details));
    }

    public function testNothingReadableCannotBeJudged(): void
    {
        $result = $this->createCheck([['paths' => ['Project'], 'free' => null, 'total' => null]])->run();

        $this->assertSame(Status::Recommended, $result->status);
    }

    public function testThresholdsAreConfigurable(): void
    {
        \SilverStripe\Core\Config\Config::modify()->set(DiskSpaceCheck::class, 'critical_free_bytes', 5 * self::GB);

        $this->assertSame(Status::Critical, $this->createCheck([$this->disk(2 * self::GB)])->run()->status);
    }

    public function testDetailsShowFreeTotalAndPercentage(): void
    {
        $details = $this->createCheck([$this->disk(25 * self::GB, 100 * self::GB)])->run()->details;

        $this->assertStringContainsString('25 GB', $details[0]);
        $this->assertStringContainsString('100 GB', $details[0]);
        $this->assertStringContainsString('25%', $details[0]);
    }

    public static function provideSizes(): array
    {
        return [
            [0, '0 B'],
            [512, '512 B'],
            [1024, '1 KB'],
            [5 * self::MB, '5 MB'],
            [230 * self::MB, '230 MB'],
            [1.5 * self::GB, '1.5 GB'],
            [self::GB, '1 GB'],
            [2.25 * self::GB * 1024, '2.3 TB'],
        ];
    }

    #[DataProvider('provideSizes')]
    public function testFormatBytes(float $bytes, string $expected): void
    {
        $this->assertSame($expected, DiskSpaceCheck::formatBytes($bytes));
    }

    public function testTheRealFilesystemsAreReadableAndEachDiskIsListedOnce(): void
    {
        $check = new class extends DiskSpaceCheck {
            public function filesystems(): array
            {
                return $this->getFilesystems();
            }
        };

        $filesystems = $check->filesystems();
        $this->assertNotEmpty($filesystems);
        foreach ($filesystems as $filesystem) {
            $this->assertNotEmpty($filesystem['paths']);
            $this->assertIsFloat($filesystem['free']);
            $this->assertGreaterThan(0, $filesystem['free']);
        }
        // Project, assets and temp together can be on at most three disks
        $this->assertLessThanOrEqual(3, count($filesystems));
        $this->assertSame(
            3,
            array_sum(array_map(static fn (array $filesystem) => count($filesystem['paths']), $filesystems)),
            'every folder is accounted for exactly once'
        );
    }
}
