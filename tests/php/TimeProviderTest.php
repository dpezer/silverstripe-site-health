<?php

namespace Dpws\SiteHealth\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Dpws\SiteHealth\Info\InfoFormatter;
use Dpws\SiteHealth\Info\Provider\TimeProvider;

class TimeProviderTest extends HealthTestCase
{
    use AssertsTranslatedInfo;

    private function createProvider(string $time, string $timezone): TimeProvider
    {
        return new class ($time, $timezone) extends TimeProvider {
            public function __construct(private string $time, private string $timezone)
            {
            }

            protected function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->time, new DateTimeZone($this->timezone));
            }
        };
    }

    public function testItShowsTheLocalTimeTheUtcTimeAndTheTimezone(): void
    {
        $sections = $this->createProvider('2026-12-01 21:30:15', 'Europe/Ljubljana')->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertTrue($sections[0]->description !== '', 'it tells how to use the time');
        $this->assertSame('Europe/Ljubljana', $fields['time.timezone']->value);
        $this->assertSame('2026-12-01 21:30:15 CET (+01:00)', $fields['time.server_time']->value);
        $this->assertSame('2026-12-01 20:30:15', $fields['time.server_time_utc']->value);
        $this->assertSame(1796157015, $fields['time.unix_timestamp']->value);
    }

    public function testSummerTimeIsReflectedInTheOffset(): void
    {
        $fields = $this->fieldsOf($this->createProvider('2026-07-01 12:00:00', 'Europe/Ljubljana')->getSections());

        $this->assertSame('2026-07-01 12:00:00 CEST (+02:00)', $fields['time.server_time']->value);
        $this->assertSame('2026-07-01 10:00:00', $fields['time.server_time_utc']->value);
    }

    public function testUtcAndTheLocalTimeAreTheSameMomentInTwoNotations(): void
    {
        $fields = $this->fieldsOf($this->createProvider('2026-12-01 03:00:00', 'America/New_York')->getSections());

        $this->assertStringStartsWith('2026-12-01 03:00:00 EST (-05:00)', $fields['time.server_time']->value);
        $this->assertSame('2026-12-01 08:00:00', $fields['time.server_time_utc']->value);
    }

    public function testNothingHereIsPrivateAndAllOfItIsExported(): void
    {
        $sections = $this->byKey($this->createProvider('2026-12-01 21:30:15', 'UTC')->getSections());

        $text = InfoFormatter::toText($sections);

        $this->assertStringContainsString("### time ###\n", $text);
        $this->assertStringContainsString('server_time: 2026-12-01 21:30:15 UTC (+00:00)', $text);
        $this->assertStringContainsString('timezone: UTC', $text);
        $this->assertCount(4, $sections['time']->exportableFields());
    }

    public function testTheRealClockIsWithinAMinuteOfNow(): void
    {
        $sections = (new TimeProvider())->getSections();
        $fields = $this->fieldsOf($sections);

        $this->assertTranslated($sections);
        $this->assertEqualsWithDelta(time(), $fields['time.unix_timestamp']->value, 60);
        $this->assertSame(date_default_timezone_get(), $fields['time.timezone']->value);
    }
}
