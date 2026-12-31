<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/checkout_discounts.php';
require_once PROJECT_ROOT . '/partners/lib/partner_page.php';
require_once PROJECT_ROOT . '/partners/lib/pdf.php';

/** The arithmetic of checkout codes and the words the partner pages build from an offer; none of it touches the database. */
final class CheckoutDiscountTest extends TestCase
{
    private const START = 1800014400; // 15 January 2027, noon UTC

    private function discount(array $overrides = []): array
    {
        return $overrides + [
            'id' => 4, 'code' => 'PRAIRIEBIZ', 'code_type' => 'partner', 'label' => 'Prairie Business Advice Centre', 'partner_name' => 'Prairie Business Advice Centre',
            'free_months' => 3, 'percent_off' => '30.00', 'percent_off_months' => 12, 'plans' => 'premium,premium_payroll', 'new_customers_only' => 1,
        ];
    }

    private function partner(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1, 'slug' => 'pba', 'name' => 'Prairie Bookkeepers Association', 'badge_text' => 'PBA', 'badge_color' => 'emerald', 'source_code' => 'pba',
            'offer' => 'free_year', 'offer_months' => 12, 'plan_tier' => 'premium', 'check_list' => 1, 'check_number' => 1, 'check_domain' => 0,
            'email_domains' => '', 'number_label' => 'Membership number', 'number_example' => 'PBA-04127',
        ];
    }

    public function testMonthlyFreeMonthsThenThirtyPercentForTheRestOfTheFirstYear(): void
    {
        $schedule = checkout_discount_schedule($this->discount(), 15.0, 'monthly', 'CAD', self::START);

        $this->assertSame(0.0, $schedule['today']);
        $this->assertSame(checkout_discount_add_months(self::START, 3), $schedule['first_payment_at']);
        $this->assertSame(10.5, $schedule['first_payment_amount']);
        $this->assertSame($schedule['first_payment_at'] - 7 * 86400, $schedule['reminder_at']);
        $this->assertCount(2, $schedule['phases']);
        [$reduced, $full] = $schedule['phases'];
        $this->assertSame(9, $reduced[3]);
        $this->assertSame(checkout_discount_add_months(self::START, 12), $reduced[1]);
        $this->assertSame(15.0, $full[2]);
        $this->assertNull($full[1]);
        $this->assertSame('3 months free, then CA$10.50 a month for the rest of your first year. Then CA$15 a month.', checkout_discount_summary($schedule));
    }

    public function testYearlyFreeMonthsThenOneDiscountedYear(): void
    {
        $schedule = checkout_discount_schedule($this->discount(), 150.0, 'yearly', 'CAD', self::START);

        [$reduced, $full] = $schedule['phases'];
        $this->assertSame(1, $reduced[3]);
        $this->assertSame(105.0, $reduced[2]);
        $this->assertSame(checkout_discount_add_months(self::START, 15), $full[0]);
        $this->assertSame('3 months free, then CA$105 for your first paid year. Then CA$150 a year.', checkout_discount_summary($schedule));
    }

    public function testAPercentageForeverHasOnePhase(): void
    {
        $schedule = checkout_discount_schedule($this->discount(['free_months' => 0, 'percent_off' => '50.00', 'percent_off_months' => null]), 15.0, 'monthly', 'CAD', self::START);

        $this->assertCount(1, $schedule['phases']);
        $this->assertSame(7.5, $schedule['today']);
        $this->assertNull($schedule['reminder_at']);
        $this->assertSame('CA$7.50 a month for as long as you keep Premium.', checkout_discount_summary($schedule));
    }

    public function testFreeMonthsAlone(): void
    {
        $schedule = checkout_discount_schedule($this->discount(['percent_off' => '0.00', 'percent_off_months' => null]), 15.0, 'monthly', 'CAD', self::START);

        $this->assertCount(1, $schedule['phases']);
        $this->assertSame(15.0, $schedule['first_payment_amount']);
        $this->assertSame('3 months free, then CA$15 a month.', checkout_discount_summary($schedule));
    }

    public function testZeroDecimalCurrencyRoundsToWholeUnits(): void
    {
        $this->assertSame(624.0, checkout_discount_reduced(891.0, 30.0, 'JPY'));
        $this->assertSame(10.5, checkout_discount_reduced(15.0, 30.0, 'CAD'));
    }

    public function testCouponIdNamesItsTerms(): void
    {
        $this->assertSame('argo_d4_30_12', checkout_discount_coupon_id($this->discount()));
        $this->assertSame('argo_d4_12_5_forever', checkout_discount_coupon_id($this->discount(['percent_off' => '12.50', 'percent_off_months' => null])));
    }

    public function testEveryAccountantsHalfPriceSharesOneCoupon(): void
    {
        $half = ['id' => null, 'code_type' => 'accountant', 'percent_off' => 50.0, 'percent_off_months' => 12];

        $this->assertSame('argo_acct_50_12', checkout_discount_coupon_id($half));
    }

    public function testAnAccountantsHalfPriceIsHalfOfEveryPaymentInTheFirstYearWithNoFreeMonth(): void
    {
        $half = ['id' => null, 'code_type' => 'accountant', 'free_months' => 0, 'percent_off' => 50.0, 'percent_off_months' => 12];

        $monthly = checkout_discount_schedule($half, 15.0, 'monthly', 'CAD', self::START);
        $this->assertSame(7.5, $monthly['today']);
        $this->assertNull($monthly['reminder_at']);
        $this->assertSame(12, $monthly['phases'][0][3]);
        $this->assertSame('CA$7.50 a month for the rest of your first year. Then CA$15 a month.', checkout_discount_summary($monthly));

        $yearly = checkout_discount_schedule($half, 150.0, 'yearly', 'CAD', self::START);
        $this->assertSame(75.0, $yearly['today']);
        $this->assertSame('CA$75 for your first year. Then CA$150 a year.', checkout_discount_summary($yearly));
    }

    public function testCodesAreNormalised(): void
    {
        $this->assertSame('PRAIRIEBIZ', checkout_discount_normalise_code(' prairie biz '));
        $this->assertSame('', checkout_discount_normalise_code('drop table;'));
        $this->assertSame('', checkout_discount_normalise_code('A'));
    }

    public function testReviewLinesMatchTheSchedule(): void
    {
        $schedule = checkout_discount_schedule($this->discount(), 15.0, 'monthly', 'CAD', self::START);
        $lines = checkout_review_lines($schedule, 15.0, 'monthly', 'CAD', 'Premium', self::START);

        $this->assertSame(0.0, $lines['today']);
        $this->assertStringStartsWith('3 months free, until ', $lines['today_note']);
        $this->assertSame(['CA$10.50 a month', '30% off, 9 monthly payments', 'CA$15.00'], array_slice($lines['pay'][0], 1));
        $this->assertSame([['Plan', 'Premium, monthly'], ['Free months', '3'], ['Then, for 9 months', 'CA$10.50 a month'], ['After your first year', 'CA$15.00 a month']], $lines['summary']);

        $plain = checkout_review_lines(null, 15.0, 'monthly', 'CAD', 'Premium', self::START);
        $this->assertSame(15.0, $plain['today']);
        $this->assertSame([['Plan', 'Premium, monthly'], ['Price', 'CA$15.00 a month']], $plain['summary']);
    }

    public function testTheOneTypeAppliesWithThePartnersName(): void
    {
        $type = checkout_discount_type('partner');
        $this->assertSame('Partner code', $type['field_label']);
        $this->assertSame('Prairie Business Advice Centre offer applied', $type['applied']($this->discount()));
        $this->assertSame($type, checkout_discount_type('unknown'));
    }

    public function testHeadlines(): void
    {
        $this->assertSame('A free year of Argo Books Premium for your practice', partner_offer_headline($this->partner(), null));
        $this->assertSame('6 months free of Argo Books Premium for your practice', partner_offer_headline($this->partner(['offer_months' => 6]), null));
        $this->assertSame('3 months of Argo Books Premium free, then 30% off your first year', partner_offer_headline($this->partner(), $this->discount()));
        $this->assertSame('50% off Argo Books Premium', partner_offer_headline($this->partner(), $this->discount(['free_months' => 0, 'percent_off' => '50.00', 'percent_off_months' => null])));
    }

    public function testNameReadsNaturallyInASentence(): void
    {
        $this->assertSame('the Prairie Bookkeepers Association', partner_name_ref($this->partner()));
        $this->assertSame('The Prairie Bookkeepers Association', partner_name_ref($this->partner(), true));
        $this->assertSame('CPA Saskatchewan', partner_name_ref($this->partner(['name' => 'CPA Saskatchewan'])));
        $this->assertSame('The Small Business Hub', partner_name_ref($this->partner(['name' => 'The Small Business Hub']), true));
    }

    public function testNumberFieldFollowsTheChecks(): void
    {
        $this->assertSame(['asked' => true, 'required' => false, 'label' => 'Membership number'], partner_number_field($this->partner()));
        $this->assertTrue(partner_number_field($this->partner(['check_list' => 0]))['required']);
        $this->assertFalse(partner_number_field($this->partner(['check_number' => 0]))['asked']);
    }

    public function testSlugsAndBadges(): void
    {
        $this->assertTrue(partner_slug_valid('pba'));
        $this->assertTrue(partner_slug_valid('prairie-biz'));
        $this->assertFalse(partner_slug_valid('dashboard'));
        $this->assertFalse(partner_slug_valid('-pba'));
        $this->assertFalse(partner_slug_valid('PBA'));
        $this->assertSame('PBA', partner_badge_text($this->partner(['badge_text' => ''])));
        $this->assertStringContainsString('pk-badge-long', partner_badge_html($this->partner(['badge_text' => 'PBAC'])));
        $this->assertSame("j\u{2022}\u{2022}\u{2022}@northfieldbooks.ca", partner_mask_email('jordan@northfieldbooks.ca'));
    }

    public function testMemberHashesIgnoreCaseAndSpacesButNotThePartner(): void
    {
        $saved = $_ENV['PORTAL_ENCRYPTION_KEY'] ?? null;
        $_ENV['PORTAL_ENCRYPTION_KEY'] = str_repeat('ab', 32);
        try {
            $this->assertSame(partner_member_hash(1, 'email', 'Jordan@NorthfieldBooks.ca '), partner_member_hash(1, 'email', 'jordan@northfieldbooks.ca'));
            $this->assertSame(partner_member_hash(1, 'number', 'pba 04127'), partner_member_hash(1, 'number', '#PBA04127'));
            $this->assertNotSame(partner_member_hash(1, 'email', 'a@b.ca'), partner_member_hash(2, 'email', 'a@b.ca'));
            $this->assertNotSame(partner_member_hash(1, 'email', 'a@b.ca'), partner_member_hash(1, 'number', 'a@b.ca'));
        } finally {
            if ($saved === null) {
                unset($_ENV['PORTAL_ENCRYPTION_KEY']);
            } else {
                $_ENV['PORTAL_ENCRYPTION_KEY'] = $saved;
            }
        }
    }

    public function testAClaimByAMemberWhoPaysReadsLikeAKeyInUse(): void
    {
        $state = partner_claim_state(['free_year_status' => 'credit_applied', 'free_year_ends_at' => '2028-05-01 00:00:00']);
        $this->assertSame('in_use', $state['key']);
        $this->assertSame('In use', $state['label']);
        $this->assertSame('Key sent', partner_claim_state(['free_year_status' => 'key_sent', 'redeemed_at' => null])['label']);
    }

    public function testPdfHasItsPagesAndText(): void
    {
        $blocks = [['title', 'May 2027 report'], ['kv', [['Members who entered their key', '41']]], ['table', ['headers' => ['Month', 'Claimed'], 'rows' => [['May 2027', '4']]]]];
        for ($i = 0; $i < 40; $i++) {
            $blocks[] = ['p', "Line $i"];
        }
        $pdf = pdf_document($blocks, ['title' => 'Report', 'footer' => 'PBA']);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertStringContainsString('(May 2027 report) Tj', $pdf);
        $this->assertStringContainsString('(Page 2 of 2)', str_replace('PBA    ', '', $pdf));
    }
}
