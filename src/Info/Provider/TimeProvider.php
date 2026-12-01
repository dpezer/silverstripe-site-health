<?php

namespace Dpws\SiteHealth\Info\Provider;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The clock of the server. A server that is an hour behind or ahead usually has a timezone that is set differently in
 * PHP, the system or the database, and it shows in log entries and in the publish times of pages. Compare the time
 * shown here with the clock of your own device.
 */
class TimeProvider extends AbstractProvider
{
    public function getSections(): array
    {
        $now = $this->now();

        return [
            $this->section('time', [
                'timezone' => $this->field('timezone', $now->getTimezone()->getName()),
                'server_time' => $this->field('server_time', $now->format('Y-m-d H:i:s T (P)')),
                'server_time_utc' => $this->field(
                    'server_time_utc',
                    $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')
                ),
                'unix_timestamp' => $this->field('unix_timestamp', $now->getTimestamp()),
            ], false, true),
        ];
    }

    /**
     * The current time in the timezone PHP is using.
     */
    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
    }
}
