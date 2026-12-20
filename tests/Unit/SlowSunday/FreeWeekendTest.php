<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use DateTimeImmutable;
use DateTimeZone;

require_once PROJECT_ROOT . '/slowsunday/lib/free_weekend.php';

final class FreeWeekendTest extends StoreTestCase
{
    private const EMAIL = 'fan@example.com';

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone(SLOWSUNDAY_FREE_WEEKEND['zone']));
    }

    private function subscribers(): int
    {
        return $this->countRows('SELECT COUNT(*) FROM slowsunday_subscribers WHERE email = ? AND environment = ?', [self::EMAIL, 'sandbox']);
    }

    public function test_the_window_opens_and_closes_in_toronto_time(): void
    {
        $this->assertSame('before', slowsunday_free_weekend_state($this->at('2026-12-24 23:59:59')));
        $this->assertSame('open', slowsunday_free_weekend_state($this->at('2026-12-25 00:00')));
        $this->assertSame('open', slowsunday_free_weekend_state($this->at('2026-12-27 23:59:59')));
        $this->assertSame('over', slowsunday_free_weekend_state($this->at('2026-12-28 00:00')));
        $this->assertSame('before', slowsunday_free_weekend_state(new DateTimeImmutable('2026-12-25 04:59', new DateTimeZone('UTC'))));
    }

    public function test_a_claim_in_the_window_gives_a_copy_that_unlocks_through_restore(): void
    {
        $claim = slowsunday_claim_free_weekend($this->pdo, 'Fan@Example.com', false, $this->at('2026-12-26 12:00'));

        $this->assertSame(['result' => 'given', 'emailed' => true], $claim);
        $this->assertSame(slowsunday_free_weekend_note(), slowsunday_purchases_for_email($this->pdo, self::EMAIL)[0]['note']);
        $this->assertCount(1, $this->mails);
        $this->assertSame(self::EMAIL, $this->mails[0]['to']);
        $this->assertStringContainsString('Restore purchase', $this->mails[0]['text']);
        $this->assertSame(0, $this->subscribers());

        $code = slowsunday_issue_restore_code($this->pdo, self::EMAIL);
        $this->assertSame('owned', slowsunday_restore($this->pdo, self::EMAIL, $code, slowsunday_game(SLOWSUNDAY_FREE_WEEKEND['game']), $this->install()));
    }

    public function test_before_and_after_the_window_nothing_is_given(): void
    {
        $this->assertSame('before', slowsunday_claim_free_weekend($this->pdo, self::EMAIL, true, $this->at('2026-12-24 12:00'))['result']);
        $this->assertSame('over', slowsunday_claim_free_weekend($this->pdo, self::EMAIL, true, $this->at('2026-12-28 00:01'))['result']);

        $this->assertSame([], slowsunday_purchases_for_email($this->pdo, self::EMAIL));
        $this->assertCount(0, $this->mails);
        $this->assertSame(0, $this->subscribers());
    }

    public function test_an_owner_is_told_they_have_it_and_gets_no_second_copy(): void
    {
        slowsunday_record_paid_session($this->pdo, $this->payAtStripe(SLOWSUNDAY_FREE_WEEKEND['game'], $this->install(), self::EMAIL));
        $this->mails = [];

        $claim = slowsunday_claim_free_weekend($this->pdo, self::EMAIL, false, $this->at('2026-12-25 09:00'));

        $this->assertSame(['result' => 'owned', 'emailed' => false], $claim);
        $this->assertCount(1, slowsunday_purchases_for_email($this->pdo, self::EMAIL));
        $this->assertCount(0, $this->mails);
    }

    public function test_opting_in_signs_the_address_up_for_news(): void
    {
        slowsunday_claim_free_weekend($this->pdo, self::EMAIL, true, $this->at('2026-12-27 20:00'));

        $this->assertSame(1, $this->subscribers());
        $this->assertCount(2, $this->mails);
        $this->assertSame('Confirm your email for Slow Sunday Games news', $this->mails[1]['subject']);
    }

    public function test_a_bad_address_is_refused(): void
    {
        $this->assertSame('bad_email', slowsunday_claim_free_weekend($this->pdo, 'not an email', true, $this->at('2026-12-26 12:00'))['result']);
    }
}
