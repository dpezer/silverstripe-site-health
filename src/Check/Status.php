<?php

namespace Dpws\SiteHealth\Check;

enum Status: string
{
    case Critical = 'critical';
    case Recommended = 'recommended';
    case Good = 'good';

    /**
     * Lower number means more severe. Used to order results, most severe first.
     */
    public function severity(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::Recommended => 1,
            self::Good => 2,
        };
    }
}
