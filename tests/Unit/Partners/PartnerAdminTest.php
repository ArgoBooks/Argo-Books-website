<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/partners/lib/partner_admin.php';

/**
 * What the admin partners page accepts before it writes a partner, a dashboard account link or a checkout code.
 */
final class PartnerAdminTest extends DatabaseTestCase
{
    private mixed $savedAppEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
    }

    protected function tearDown(): void
    {
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    private function partnerPost(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'pba',
            'name' => 'Prairie Bookkeepers Association',
            'badge_text' => 'pba',
            'badge_color' => 'emerald',
            'source_code' => '',
            'offer' => 'free_year',
            'offer_months' => '12',
            'plan_tier' => 'premium',
            'status' => 'live',
            'check_list' => '1',
            'email_domains' => '',
            'number_label' => '',
            'report_email' => 'Office@PrairieBookkeepers.ca',
            'report_enabled' => '1',
        ], $overrides);
    }

    private function discountPost(array $overrides = []): array
    {
        return array_merge([
            'code' => ' prairie biz ',
            'code_type' => 'partner',
            'partner_id' => '7',
            'label' => 'Prairie Business Advice Centre',
            'free_months' => '3',
            'percent_off' => '30',
            'percent_off_months' => '12',
            'plans' => ['premium', 'premium_payroll'],
            'new_customers_only' => '1',
            'active' => '1',
            'expires_at' => '',
        ], $overrides);
    }

    private function insertPartner(string $slug, string $source): int
    {
        $this->pdo->prepare("INSERT INTO partners (slug, name, source_code, status, environment) VALUES (?, ?, ?, 'live', 'sandbox')")
            ->execute([$slug, 'Partner ' . $slug, $source]);
        return (int) $this->pdo->lastInsertId();
    }

    public function testAGoodPartnerFormIsCleanedForTheTable(): void
    {
        ['values' => $values, 'errors' => $errors] = partner_admin_clean_partner($this->partnerPost());

        $this->assertSame([], $errors);
        $this->assertSame('pba', $values['source_code'], 'A blank tracking code takes the page address.');
        $this->assertSame('PBA', $values['badge_text']);
        $this->assertSame('Membership number', $values['number_label']);
        $this->assertSame('office@prairiebookkeepers.ca', $values['report_email']);
        $this->assertSame(0, $values['check_number']);
        $this->assertNull($values['discount_id'], 'A key offer never points at a checkout code.');
    }

    public function testTheDashboardAndLibraryFoldersCanNeverBeAPartnerAddress(): void
    {
        foreach (['dashboard', 'lib'] as $slug) {
            $errors = partner_admin_clean_partner($this->partnerPost(['slug' => $slug, 'source_code' => 'x' . $slug]))['errors'];
            $this->assertNotSame([], $errors, "$slug must be refused");
            $this->assertStringContainsString('part of the site', $errors[0]);
        }
    }

    public function testAKeyOfferNeedsAMemberCheckAndADomainCheckNeedsADomain(): void
    {
        $errors = partner_admin_clean_partner($this->partnerPost(['check_list' => '']))['errors'];
        $this->assertContains('Turn on at least one member check, so the claim form can tell who is a member.', $errors);

        $errors = partner_admin_clean_partner($this->partnerPost(['check_domain' => '1']))['errors'];
        $this->assertContains('The email domain check needs at least one domain.', $errors);
    }

    public function testACodeOfferNeedsACodeButNoMemberCheck(): void
    {
        $errors = partner_admin_clean_partner($this->partnerPost(['offer' => 'code', 'check_list' => '']))['errors'];
        $this->assertSame(["Pick the checkout code this partner's offer uses."], $errors);

        ['values' => $values, 'errors' => $errors] = partner_admin_clean_partner($this->partnerPost(['offer' => 'code', 'check_list' => '', 'discount_id' => '4']));
        $this->assertSame([], $errors);
        $this->assertSame(4, $values['discount_id']);
    }

    public function testEmailDomainsAreListedOnceInLowercaseWithoutTheAtSign(): void
    {
        $this->assertSame('prairiebookkeepers.ca,pba.org', partner_admin_domains('@PrairieBookkeepers.ca; pba.org, prairiebookkeepers.ca'));
        $this->assertSame('', partner_admin_domains('  '));
        $this->assertNull(partner_admin_domains('not a domain'));
    }

    public function testLaunchIsSetOnceAndTheEndOnlyWhileEnded(): void
    {
        $now = '2027-01-15 09:00:00';
        $this->assertSame(['launched_at' => null, 'ended_at' => null], partner_admin_status_dates(null, 'draft', $now));
        $this->assertSame(['launched_at' => $now, 'ended_at' => null], partner_admin_status_dates(null, 'live', $now));

        $live = ['launched_at' => '2026-12-01 10:00:00', 'ended_at' => null];
        $this->assertSame(['launched_at' => '2026-12-01 10:00:00', 'ended_at' => $now], partner_admin_status_dates($live, 'ended', $now));

        $ended = ['launched_at' => '2026-12-01 10:00:00', 'ended_at' => '2027-01-01 00:00:00'];
        $this->assertSame('2027-01-01 00:00:00', partner_admin_status_dates($ended, 'ended', $now)['ended_at'], 'Saving an ended partner keeps the day it ended.');
        $this->assertSame(['launched_at' => '2026-12-01 10:00:00', 'ended_at' => null], partner_admin_status_dates($ended, 'live', $now));
    }

    public function testAGoodCodeFormIsCleanedForTheTable(): void
    {
        ['values' => $values, 'errors' => $errors] = partner_admin_clean_discount($this->discountPost(['expires_at' => '2027-06-30']));

        $this->assertSame([], $errors);
        $this->assertSame('PRAIRIEBIZ', $values['code']);
        $this->assertSame(7, $values['partner_id']);
        $this->assertSame(30.0, $values['percent_off']);
        $this->assertSame(12, $values['percent_off_months']);
        $this->assertSame('premium,premium_payroll', $values['plans']);
        $this->assertSame('2027-06-30 23:59:59', $values['expires_at']);
    }

    public function testABlankPercentLengthMeansForAsLongAsTheySubscribe(): void
    {
        $values = partner_admin_clean_discount($this->discountPost(['free_months' => '0', 'percent_off_months' => '']))['values'];
        $this->assertNull($values['percent_off_months']);
    }

    public function testACodeThatGivesNothingOrNeverEndsFreeIsRefused(): void
    {
        $errors = partner_admin_clean_discount($this->discountPost(['free_months' => '0', 'percent_off' => '0']))['errors'];
        $this->assertContains('A code needs free months, a percentage off, or both.', $errors);

        $errors = partner_admin_clean_discount($this->discountPost(['percent_off_months' => '3']))['errors'];
        $this->assertContains('The percentage would end before the free months do. Its months count from checkout, free months included.', $errors);

        $errors = partner_admin_clean_discount($this->discountPost(['percent_off' => '100', 'percent_off_months' => '']))['errors'];
        $this->assertContains('100% off for as long as they subscribe makes Premium free for good. Set how many months it lasts.', $errors);
    }

    public function testAPartnerCodeNeedsItsPartnerAPlanAndARealDate(): void
    {
        $errors = partner_admin_clean_discount($this->discountPost(['partner_id' => '', 'plans' => [], 'expires_at' => '30/06/2027']))['errors'];
        $this->assertContains('Pick the partner this code belongs to.', $errors);
        $this->assertContains('Pick at least one plan the code works on.', $errors);
        $this->assertContains('The end date is written as YYYY-MM-DD.', $errors);
    }

    public function testThePreviewWordsBothBillingCyclesAsTheReviewPageDoes(): void
    {
        $preview = partner_admin_discount_preview(['id' => 1, 'free_months' => 3, 'percent_off' => '30.00', 'percent_off_months' => 12]);

        $this->assertSame('3 months free, then CA$10.50 a month for the rest of your first year. Then CA$15 a month.', $preview['monthly']);
        $this->assertSame('3 months free, then CA$105 for your first paid year. Then CA$150 a year.', $preview['yearly']);
    }

    public function testATakenAddressOrTrackingCodeIsFoundBeforeSaving(): void
    {
        $taken = $this->insertPartner('pa-test-taken', 'pa-test-taken-src');
        $values = partner_admin_clean_partner($this->partnerPost(['slug' => 'pa-test-taken', 'source_code' => 'pa-test-taken-src']))['values'];

        $errors = partner_admin_partner_conflicts($this->pdo, $values, null);
        $this->assertContains('Another partner already has that address.', $errors);
        $this->assertContains('Another partner already has that tracking code.', $errors);
        $this->assertSame([], array_values(array_filter(
            partner_admin_partner_conflicts($this->pdo, $values, $taken),
            fn($e) => str_starts_with($e, 'Another partner')
        )), 'A partner never conflicts with itself.');
    }

    public function testATrackingCodeOwnedByAnotherKindOfReferralLinkIsRefused(): void
    {
        $this->pdo->prepare("INSERT INTO referral_links (source_code, name, category, target_url) VALUES ('pa-test-aff', 'Someone', 'affiliate', 'https://argorobots.com/')")->execute();
        $values = partner_admin_clean_partner($this->partnerPost(['slug' => 'pa-test-new', 'source_code' => 'pa-test-aff']))['values'];

        $this->assertContains('That tracking code already belongs to another referral link.', partner_admin_partner_conflicts($this->pdo, $values, null));
    }

    public function testAnAccountIsLinkedOnceByEmailOrUsername(): void
    {
        $partnerId = $this->insertPartner('pa-test-link', 'pa-test-link-src');
        $suffix = bin2hex(random_bytes(4));
        $this->pdo->prepare("INSERT INTO community_users (username, email, password_hash, role, email_verified, created_at) VALUES (?, ?, 'x', 'user', 1, NOW())")
            ->execute(["pa_link_$suffix", "pa_link_$suffix@example.test"]);
        $userId = (int) $this->pdo->lastInsertId();

        $this->assertNull(partner_admin_link_user($this->pdo, $partnerId, "pa_link_$suffix@example.test"));
        $this->assertNull(partner_admin_link_user($this->pdo, $partnerId, "pa_link_$suffix"), 'Linking twice is harmless.');
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM partner_users WHERE partner_id = ? AND user_id = ?');
        $count->execute([$partnerId, $userId]);
        $this->assertSame(1, (int) $count->fetchColumn());

        $this->assertStringStartsWith('No Argo account', (string) partner_admin_link_user($this->pdo, $partnerId, 'nobody_' . $suffix));

        partner_admin_unlink_user($this->pdo, $partnerId, $userId);
        $count->execute([$partnerId, $userId]);
        $this->assertSame(0, (int) $count->fetchColumn());
    }

    public function testATakenCodeIsFoundBeforeSaving(): void
    {
        $this->pdo->prepare("INSERT INTO checkout_discounts (code, label, free_months, environment) VALUES ('PATESTTAKEN', 'Someone', 3, 'sandbox')")->execute();
        $values = partner_admin_clean_discount($this->discountPost(['code' => 'patesttaken', 'partner_id' => '']))['values'];

        $this->assertContains('That code is already in use.', partner_admin_discount_conflicts($this->pdo, $values, null));
    }
}
