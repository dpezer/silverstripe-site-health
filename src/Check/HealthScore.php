<?php

namespace Dpws\SiteHealth\Check;

/**
 * Score of a set of results, calculated the way WordPress Site Health does it: a critical issue weighs 1.5 and a
 * recommendation counts for half a failure, so one critical issue costs more than several recommendations.
 */
final readonly class HealthScore
{
    /**
     * Score from which a site counts as healthy, as long as it has no critical issue.
     */
    public const GOOD_FROM = 80;

    public function __construct(
        public int $score,
        public int $good,
        public int $recommended,
        public int $critical,
    ) {
    }

    /**
     * @param CheckResult[] $results
     */
    public static function fromResults(array $results): self
    {
        $counts = [Status::Good->value => 0, Status::Recommended->value => 0, Status::Critical->value => 0];
        foreach ($results as $result) {
            $counts[$result->status->value]++;
        }

        $good = $counts[Status::Good->value];
        $recommended = $counts[Status::Recommended->value];
        $critical = $counts[Status::Critical->value];

        $weighted = $good + $recommended + $critical * 1.5;
        $score = $weighted > 0
            ? 100 - (int) ceil(($recommended * 0.5 + $critical * 1.5) / $weighted * 100)
            : 100;

        return new self(max(0, min(100, $score)), $good, $recommended, $critical);
    }

    public function total(): int
    {
        return $this->good + $this->recommended + $this->critical;
    }

    /**
     * Checks that are not fine: recommendations and critical issues.
     */
    public function issues(): int
    {
        return $this->recommended + $this->critical;
    }

    public function isGood(): bool
    {
        return $this->score >= self::GOOD_FROM && $this->critical === 0;
    }
}
