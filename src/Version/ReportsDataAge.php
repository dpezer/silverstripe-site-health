<?php

namespace Dpws\SiteHealth\Version;

/**
 * Implemented by a {@link ReleaseData} that can tell how old its information is, so the screen can show it. A
 * ReleaseData that does not implement it simply shows no age.
 */
interface ReportsDataAge
{
    /**
     * When the oldest information used so far in this request was fetched.
     *
     * @return int|null Seconds since 1970. Null when nothing has been used yet, or when the age of any of it is
     *         unknown.
     */
    public function getOldestDataTimestamp(): ?int;
}
