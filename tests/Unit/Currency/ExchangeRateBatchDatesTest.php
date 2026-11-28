<?php
declare(strict_types=1);

namespace Tests\Unit\Currency;

use PHPUnit\Framework\TestCase;

/** How the batch rate endpoint treats a date that is already tomorrow on the server, as it is for a user east of it. */
final class ExchangeRateBatchDatesTest extends TestCase
{
    private const TODAY = '2026-11-28';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../api/_exchange_rate_sources.php';
    }

    public function testDatesAreSortedByWhereTheyFallFromTheServersToday(): void
    {
        [$lookup, $ahead, $future] = exchange_rates_sort_batch_dates(
            ['2026-11-27', '2026-11-28', '2026-11-29', '2026-12-09', 'not a date', 5, '2026-11-29'],
            self::TODAY
        );

        $this->assertSame(['2026-11-27', '2026-11-28'], $lookup);
        $this->assertSame(['2026-11-29'], $ahead);
        $this->assertSame(['2026-12-09'], $future);
    }

    public function testADayAheadGetsTodaysRatesUnderItsOwnDate(): void
    {
        [$results, $failed] = exchange_rates_answer_ahead(
            [self::TODAY => ['EUR' => 0.9]], [], ['2026-11-29'], [], self::TODAY, todayRequested: false
        );

        $this->assertSame(['2026-11-29' => ['EUR' => 0.9]], $results);
        $this->assertSame([], $failed);
    }

    public function testTodayStaysInTheAnswerWhenItWasAskedFor(): void
    {
        [$results, $failed] = exchange_rates_answer_ahead(
            [self::TODAY => ['EUR' => 0.9]], [], ['2026-11-29'], ['2026-12-09'], self::TODAY, todayRequested: true
        );

        $this->assertSame([self::TODAY, '2026-11-29'], array_keys($results));
        $this->assertSame(['2026-12-09'], $failed);
    }

    public function testADayAheadIsListedAsFailedWhenTodayCouldNotBePriced(): void
    {
        [$results, $failed] = exchange_rates_answer_ahead([], [self::TODAY], ['2026-11-29'], [], self::TODAY, todayRequested: false);

        $this->assertSame([], $results);
        $this->assertSame(['2026-11-29'], $failed);
    }
}
