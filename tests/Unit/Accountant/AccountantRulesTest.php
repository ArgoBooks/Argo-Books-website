<?php
declare(strict_types=1);

namespace Tests\Unit\Accountant;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/accountant_functions.php';

// The Argo accountants rules that need no database: codes, levels, the decline grace, credit, the reward choice and sign-up checks.
final class AccountantRulesTest extends TestCase
{
    public function testCodesAreLowercaseLettersAndDigits(): void
    {
        $this->assertSame('shahco', accountant_normalize_code(' Shah-Co! '));
        $this->assertTrue(accountant_code_valid('shahco'));
        $this->assertFalse(accountant_code_valid('abc'));
        $this->assertFalse(accountant_code_valid(str_repeat('a', 21)));
        $this->assertFalse(accountant_code_valid('Shah-co'));
    }

    public function testSuggestedCodeDropsFillerWords(): void
    {
        $this->assertSame('shahco', accountant_suggest_code('Shah & Co. Bookkeeping'));
        $this->assertSame('lakeshore', accountant_suggest_code('Lakeshore Accounting Services Ltd.'));
        $this->assertSame('abpriya', accountant_suggest_code('AB Tax', 'Priya'));
    }

    public function testFreeCodeAddsTheLowestFreeNumber(): void
    {
        $taken = ['shahco' => true, 'shahco2' => true];
        $this->assertSame('shahco3', accountant_free_code('shahco', fn(string $c) => isset($taken[$c])));
        $this->assertSame('newcode', accountant_free_code('newcode', fn(string $c) => false));
        $this->assertSame(20, strlen(accountant_free_code(str_repeat('a', 20), fn(string $c) => $c === str_repeat('a', 20))));
    }

    public function testSourceCodeRoundTrip(): void
    {
        $this->assertSame('acct-shahco', accountant_source_code('shahco'));
        $this->assertSame('shahco', accountant_code_from_source('acct-shahco'));
        $this->assertNull(accountant_code_from_source('aff-shahco'));
        $this->assertNull(accountant_code_from_source(null));
        $this->assertSame('argorobots.com/a/shahco', accountant_referral_display('shahco'));
    }

    public function testLevelsFollowClientsOnPremium(): void
    {
        $this->assertNull(accountant_level_for(30, false));
        $this->assertSame('verified', accountant_level_for(0, true));
        $this->assertSame('verified', accountant_level_for(ACCOUNTANT_SILVER_CLIENTS - 1, true));
        $this->assertSame('silver', accountant_level_for(ACCOUNTANT_SILVER_CLIENTS, true));
        $this->assertSame('silver', accountant_level_for(ACCOUNTANT_GOLD_CLIENTS - 1, true));
        $this->assertSame('gold', accountant_level_for(ACCOUNTANT_GOLD_CLIENTS, true));
    }

    public function testDeclinedKeepsAccessForThirtyDaysThenEnds(): void
    {
        $declined = ['status' => 'rejected', 'reviewed_at' => '2026-12-01 10:00:00'];
        $this->assertSame(['state' => 'declined', 'declined_until' => '2026-12-31'], accountant_state_for($declined, '2026-12-20 00:00:00'));
        $this->assertSame('ended', accountant_state_for($declined, '2027-01-01 00:00:00')['state']);
        $this->assertSame('verified', accountant_state_for(['status' => 'approved'])['state']);
        $this->assertSame('pending', accountant_state_for(['status' => 'pending'])['state']);
        $this->assertSame('pending', accountant_state_for(null)['state']);
    }

    public function testCreditRule(): void
    {
        $linked = '2026-10-01 12:00:00';
        $this->assertSame(['credited' => 1, 'paying_before_link' => 0], accountant_client_credit('link', $linked, '2025-01-01 00:00:00'));
        $this->assertSame(['credited' => 0, 'paying_before_link' => 1], accountant_client_credit('invite', $linked, '2026-09-01 00:00:00'));
        $this->assertSame(['credited' => 1, 'paying_before_link' => 0], accountant_client_credit('copy', $linked, '2026-10-20 00:00:00'));
        $this->assertSame(['credited' => 0, 'paying_before_link' => 0], accountant_client_credit('kept', $linked, '2026-11-15 00:00:00'));
        $this->assertSame(['credited' => 0, 'paying_before_link' => 0], accountant_client_credit('invite', $linked, null));
    }

    public function testRewardModeAtATimeUsesTheLatestChangeBeforeIt(): void
    {
        $changes = [
            ['reward_mode' => 'client_discount', 'changed_at' => '2026-11-01 00:00:00'],
            ['reward_mode' => 'payout', 'changed_at' => '2026-10-01 00:00:00'],
            ['reward_mode' => 'payout', 'changed_at' => '2026-12-01 00:00:00'],
        ];
        $this->assertSame('payout', accountant_reward_mode_at($changes, '2026-09-15 00:00:00'));
        $this->assertSame('payout', accountant_reward_mode_at($changes, '2026-10-15 00:00:00'));
        $this->assertSame('client_discount', accountant_reward_mode_at($changes, '2026-11-15 00:00:00'));
        $this->assertSame('payout', accountant_reward_mode_at($changes, '2026-12-15 00:00:00'));
        $this->assertSame('payout', accountant_reward_mode_at([], '2026-12-15 00:00:00'));
    }

    public function testOfferForEachRewardChoice(): void
    {
        $this->assertSame(['type' => 'percent_off', 'percent' => 50, 'months' => 12], accountant_offer_for_mode('client_discount', 30));
        $this->assertSame(['type' => 'trial', 'days' => 30], accountant_offer_for_mode('payout', 30));
        $this->assertNull(accountant_offer_for_mode('payout', 0));
    }

    public function testCompanyHashMatchesTheApp(): void
    {
        $id = '3f2b8c1d9e4a4b7c8d6e5f4a3b2c1d0e';
        $this->assertSame(hash('sha256', $id), accountant_company_hash($id));
        $this->assertTrue(accountant_company_hash_valid(accountant_company_hash($id)));
        $this->assertFalse(accountant_company_hash_valid('not-a-hash'));
    }

    public function testCountryRegionAndBodyFromTheAppsNames(): void
    {
        $this->assertSame('CA', accountant_resolve_country('Canada'));
        $this->assertSame('GB', accountant_resolve_country('United Kingdom'));
        $this->assertSame('IE', accountant_resolve_country('ie'));
        $this->assertSame('', accountant_resolve_country('Atlantis'));

        $this->assertSame('ON', accountant_resolve_region('CA', 'Ontario'));
        $this->assertSame('QC', accountant_resolve_region('CA', 'Québec'));
        $this->assertSame('Bavaria', accountant_resolve_region('DE', 'Bavaria'));

        $this->assertSame(['ca-cpa-on', ''], accountant_resolve_body('CA', 'ON', 'CPA'));
        $this->assertSame(['ca-cpa-nt', ''], accountant_resolve_body('CA', 'NU', 'CPA'));
        $this->assertSame(['uk-icaew', ''], accountant_resolve_body('GB', 'ENG', 'ICAEW'));
        $this->assertSame(['in-icai', ''], accountant_resolve_body('IN', 'MH', 'ICAI'));
        $this->assertSame(['bookkeeping-business', ''], accountant_resolve_body('CA', 'ON', null));
        $this->assertSame(['other', 'Guild of Ledgers'], accountant_resolve_body('CA', 'ON', 'Guild of Ledgers'));
    }

    private function application(array $overrides = []): array
    {
        return $overrides + [
            'full_name' => 'Priya Shah', 'firm_name' => 'Shah & Co. Bookkeeping', 'email' => 'Priya@ShahCo.ca',
            'country' => 'CA', 'region' => 'ON', 'city' => 'Toronto', 'body_code' => 'ca-cpa-on',
            'membership_number' => '1832406', 'website' => 'shahco.ca', 'agree_terms' => true,
        ];
    }

    public function testValidApplicationIsCleaned(): void
    {
        [$f, $error] = accountant_validate_application($this->application());
        $this->assertNull($error);
        $this->assertSame('priya@shahco.ca', $f['email']);
        $this->assertSame('https://shahco.ca', $f['website']);
        $this->assertSame('payout', $f['reward_mode']);
    }

    public function testAppSignUpWithBodyName(): void
    {
        [$f, $error] = accountant_validate_application($this->application(['body_code' => '', 'body' => 'CPA', 'country' => 'Canada', 'region' => 'Ontario']));
        $this->assertNull($error);
        $this->assertSame('ca-cpa-on', $f['body_code']);
        $this->assertSame('CA', $f['country']);
        $this->assertSame('ON', $f['region']);
    }

    public function testApplicationErrors(): void
    {
        $this->assertNotNull(accountant_validate_application($this->application(['agree_terms' => false]))[1]);
        $this->assertNotNull(accountant_validate_application($this->application(['body_code' => 'uk-icaew']))[1]);
        $this->assertNotNull(accountant_validate_application($this->application(['body_code' => 'other', 'body_name' => '']))[1]);
        $this->assertNotNull(accountant_validate_application($this->application(['membership_number' => '']))[1]);
        $this->assertNotNull(accountant_validate_application($this->application(['code' => 'ab']))[1]);
        $this->assertNull(accountant_validate_application($this->application(['body_code' => 'bookkeeping-business', 'membership_number' => 'BN 123']))[1]);
    }

    public function testListsAndPayoutDate(): void
    {
        $this->assertSame(['Payroll', 'HST returns'], accountant_list(' Payroll ,, HST   returns, Payroll'));
        $this->assertSame('2027-01-01', accountant_next_payout_date('2026-12-30'));
        $this->assertSame('shah-co-bookkeeping-toronto', accountant_slugify('Shah & Co. Bookkeeping', 'Toronto'));
    }
}
