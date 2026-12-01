<?php

namespace Dpws\SiteHealth\Check;

use DateTimeImmutable;
use SilverStripe\Core\Config\Configurable;

/**
 * Results of one run together with the overall score and a score per category.
 */
final class HealthReport
{
    use Configurable;

    /**
     * Order categories are shown in. Categories that are not listed follow in the order they first appear.
     *
     * @config
     * @var string[]
     */
    private static array $category_order = [
        Category::SECURITY,
        Category::CMS,
        Category::SERVER,
        Category::DATABASE,
        Category::EMAIL,
        Category::FILES,
        Category::PERFORMANCE,
    ];

    /**
     * @param CheckResult[] $results
     * @param array<string, HealthScore> $categories Score per category key, in display order
     */
    private function __construct(
        public readonly array $results,
        public readonly HealthScore $overall,
        public readonly array $categories,
        public readonly DateTimeImmutable $generatedAt,
    ) {
    }

    /**
     * @param CheckResult[] $results
     * @param array<string, string> $categoryByCheck Category key per check ID. Results of unknown checks are
     *        counted in the overall score only.
     */
    public static function create(array $results, array $categoryByCheck, ?DateTimeImmutable $generatedAt = null): self
    {
        $grouped = [];
        foreach ($results as $result) {
            $category = $categoryByCheck[$result->check] ?? null;
            if ($category !== null) {
                $grouped[$category][] = $result;
            }
        }

        $order = (array) static::config()->get('category_order');
        uksort($grouped, static function (string $a, string $b) use ($order): int {
            $positionA = array_search($a, $order, true);
            $positionB = array_search($b, $order, true);
            // Unlisted categories go last, keeping the order they were found in
            $positionA = $positionA === false ? PHP_INT_MAX : $positionA;
            $positionB = $positionB === false ? PHP_INT_MAX : $positionB;

            return $positionA <=> $positionB;
        });

        return new self(
            $results,
            HealthScore::fromResults($results),
            array_map(static fn (array $categoryResults) => HealthScore::fromResults($categoryResults), $grouped),
            $generatedAt ?? new DateTimeImmutable(),
        );
    }
}
