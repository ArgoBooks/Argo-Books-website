<?php
declare(strict_types=1);

namespace Tests\Unit\Affiliate;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/community/affiliate/payout_methods.php';

// The PayPal or Wise payout choice: which currencies Wise pays by email, checking the details it needs otherwise, and showing only their last four characters.
final class PayoutMethodsTest extends TestCase
{
    private ?string $savedKey = null;

    protected function setUp(): void
    {
        $this->savedKey = $_ENV['PORTAL_ENCRYPTION_KEY'] ?? null;
        $_ENV['PORTAL_ENCRYPTION_KEY'] = str_repeat('cd', 32);
    }

    protected function tearDown(): void
    {
        if ($this->savedKey === null) {
            unset($_ENV['PORTAL_ENCRYPTION_KEY']);
        } else {
            $_ENV['PORTAL_ENCRYPTION_KEY'] = $this->savedKey;
        }
    }

    private function lkr(array $extra = []): array
    {
        return $extra + [
            'payout_method' => 'wise', 'wise_currency' => 'LKR', 'wise_account_name' => 'Nimal Perera',
            'wise_bank_name' => 'Bank of Ceylon', 'wise_branch' => 'Kandy', 'wise_account_number' => '0012 3456 7890',
        ];
    }

    /** The partner row a saved choice leaves behind. */
    private function saved(array $choice): array
    {
        [$method, $email, $currency, $details, $last4] = payout_columns($choice);
        return ['id' => 4, 'payout_method' => $method, 'payout_email' => $email, 'payout_currency' => $currency, 'payout_details' => $details, 'payout_details_last4' => $last4];
    }

    public function testWisePaysMostCurrenciesByEmail(): void
    {
        foreach (['EUR', 'GBP', 'INR', 'USD', 'AUD', 'CAD', 'NGN', 'PHP'] as $code) {
            $this->assertTrue(wise_payout_by_email($code), $code);
            $this->assertSame([], wise_payout_detail_fields($code), $code);
        }
        $this->assertTrue(wise_payout_by_email('eur'));
    }

    public function testCurrenciesWiseCannotPayByEmailAskForDetails(): void
    {
        $this->assertSame(['account_name', 'bank_name', 'branch', 'account_number'], wise_payout_detail_fields('LKR'));
        $this->assertSame(['account_name', 'iban', 'address'], wise_payout_detail_fields('UAH'));
        $this->assertSame(['account_name', 'mobile_network', 'mobile_number'], wise_payout_detail_fields('GHS'));
        foreach (['LKR', 'UAH', 'GHS'] as $code) {
            $this->assertFalse(wise_payout_by_email($code), $code);
        }
        $this->assertSame('account_number', wise_payout_key_field('LKR'));
        $this->assertSame('iban', wise_payout_key_field('UAH'));
        $this->assertSame('mobile_number', wise_payout_key_field('GHS'));
        $this->assertNull(wise_payout_key_field('EUR'));
    }

    public function testCurrenciesWiseCannotPayAPartnerAreNotOffered(): void
    {
        foreach (['BDT', 'COP', 'PKR', 'CNY', 'BWP', 'XYZ'] as $code) {
            $this->assertArrayNotHasKey($code, wise_payout_currencies(), $code);
            $this->assertFalse(wise_payout_by_email($code), $code);
        }
        $this->assertSame('Choose the currency you want Wise to pay you in.', payout_validate(['payout_method' => 'wise', 'wise_currency' => 'BDT'])[1]);
    }

    public function testPayPalNeedsAValidEmail(): void
    {
        [$choice, $error] = payout_validate(['payout_method' => 'paypal', 'paypal_email' => ' Ana@Example.COM ']);
        $this->assertNull($error);
        $this->assertSame(['payout_method' => 'paypal', 'payout_email' => 'ana@example.com', 'payout_currency' => null, 'details' => null, 'keep_details' => false], $choice);

        $this->assertSame('Enter the PayPal email your payouts should go to.', payout_validate(['paypal_email' => 'not-an-email'])[1]);
    }

    public function testWiseByEmailKeepsTheCurrencyAndEmail(): void
    {
        [$choice, $error] = payout_validate(['payout_method' => 'wise', 'wise_currency' => 'eur', 'wise_email' => 'Ana@Example.com', 'paypal_email' => 'old@example.com']);
        $this->assertNull($error);
        $this->assertSame('wise', $choice['payout_method']);
        $this->assertSame('EUR', $choice['payout_currency']);
        $this->assertSame('ana@example.com', $choice['payout_email']);
        $this->assertNull($choice['details']);

        $this->assertSame('Enter the email address Wise should send your payouts to.', payout_validate(['payout_method' => 'wise', 'wise_currency' => 'EUR', 'wise_email' => ''])[1]);
    }

    public function testBankDetailsAreCleanedAndChecked(): void
    {
        [$choice, $error] = payout_validate($this->lkr(), ['payout_email' => 'nimal@example.lk']);
        $this->assertNull($error);
        $this->assertSame('001234567890', $choice['details']['account_number']);
        $this->assertSame('nimal@example.lk', $choice['payout_email']);

        $this->assertSame('Your account number should be 6 to 15 digits.', payout_validate($this->lkr(['wise_account_number' => '12345']))[1]);
        $this->assertSame('Enter the name of your bank.', payout_validate($this->lkr(['wise_bank_name' => ' ']))[1]);
    }

    public function testUkrainianIbanNeedsValidCheckDigits(): void
    {
        $this->assertTrue(payout_iban_valid('UA213223130000026007233566001'));
        $this->assertFalse(payout_iban_valid('UA213223130000026007233566002'));
        $this->assertFalse(payout_iban_valid('GB29NWBK60161331926819'));

        $uah = ['payout_method' => 'wise', 'wise_currency' => 'UAH', 'wise_account_name' => 'Shevchenko Olena', 'wise_iban' => 'ua21 3223 1300 0002 6007 2335 6600 1', 'wise_address' => 'Khreshchatyk St 1, Kyiv 01001'];
        [$choice, $error] = payout_validate($uah);
        $this->assertNull($error);
        $this->assertSame('UA213223130000026007233566001', $choice['details']['iban']);
        $this->assertStringContainsString('IBAN', (string) payout_validate(['wise_iban' => 'UA00'] + $uah)[1]);
    }

    public function testGhanaWalletNeedsANetworkAndALocalNumber(): void
    {
        $this->assertSame('+233241234567', payout_ghana_mobile('024 123 4567'));
        $this->assertSame('+233241234567', payout_ghana_mobile('+233 24 123 4567'));
        $this->assertNull(payout_ghana_mobile('+44 7700 900123'));

        $ghs = ['payout_method' => 'wise', 'wise_currency' => 'GHS', 'wise_account_name' => 'Kwame Mensah', 'wise_mobile_network' => 'mtn', 'wise_mobile_number' => '0241234567'];
        [$choice, $error] = payout_validate($ghs);
        $this->assertNull($error);
        $this->assertSame('MTN', $choice['details']['mobile_network']);
        $this->assertSame('Choose your mobile wallet.', payout_validate(['wise_mobile_network' => 'Vodafone'] + $ghs)[1]);
    }

    public function testSavedDetailsAreEncryptedAndShownByTheirLastFour(): void
    {
        [$choice] = payout_validate($this->lkr(), ['payout_email' => 'nimal@example.lk']);
        $row = $this->saved($choice);

        $this->assertSame('7890', $row['payout_details_last4']);
        $this->assertStringNotContainsString('001234567890', (string) $row['payout_details']);
        $this->assertSame('Wise in LKR to the bank account ending 7890', payout_summary($row));
        $this->assertStringNotContainsString('1234567', payout_summary($row));

        $this->assertSame([
            'Full name on the account' => 'Nimal Perera', 'Bank' => 'Bank of Ceylon', 'Branch' => 'Kandy', 'Account number' => '001234567890',
        ], payout_reveal_details($row));
    }

    public function testEmptyDetailFieldsKeepWhatIsSavedForTheSameCurrency(): void
    {
        [$choice] = payout_validate($this->lkr(), ['payout_email' => 'nimal@example.lk']);
        $row = $this->saved($choice);

        [$again, $error] = payout_validate(['payout_method' => 'wise', 'wise_currency' => 'LKR'], $row);
        $this->assertNull($error);
        $this->assertTrue($again['keep_details']);

        $this->assertSame('Enter the full name on the account.', payout_validate(['payout_method' => 'wise', 'wise_currency' => 'UAH'], $row)[1]);
    }

    public function testMovingAwayFromBankDetailsClearsThem(): void
    {
        [$choice] = payout_validate(['payout_method' => 'wise', 'wise_currency' => 'EUR', 'wise_email' => 'ana@example.com']);
        $this->assertSame(['wise', 'ana@example.com', 'EUR', null, null], payout_columns($choice));

        [$choice] = payout_validate(['payout_method' => 'paypal', 'paypal_email' => 'ana@example.com']);
        $this->assertSame(['paypal', 'ana@example.com', null, null, null], payout_columns($choice));
    }

    public function testSummaries(): void
    {
        $this->assertSame('PayPal to ana@example.com', payout_summary(['payout_method' => 'paypal', 'payout_email' => 'ana@example.com']));
        $this->assertSame('PayPal', payout_summary(['payout_method' => 'paypal', 'payout_email' => null]));
        $this->assertSame('Wise in EUR to ana@example.com', payout_summary(['payout_method' => 'wise', 'payout_currency' => 'EUR', 'payout_email' => 'ana@example.com']));
        $this->assertSame('Wise in GHS to the mobile wallet ending 4567', payout_summary(['payout_method' => 'wise', 'payout_currency' => 'GHS', 'payout_details' => 'x', 'payout_details_last4' => '4567']));
        $this->assertSame('Wise', payout_method_label(['payout_method' => 'wise']));
        $this->assertSame('PayPal', payout_method_label([]));
        $this->assertNull(payout_reveal_details(['payout_method' => 'paypal']));
    }

    public function testUnreadableDetailsRevealNothing(): void
    {
        $this->assertNull(payout_reveal_details(['id' => 1, 'payout_method' => 'wise', 'payout_currency' => 'LKR', 'payout_details' => 'not-encrypted']));
    }

    public function testFormStartsFromTheSavedChoiceOrWhatWasPosted(): void
    {
        $row = ['payout_method' => 'wise', 'payout_currency' => 'EUR', 'payout_email' => 'ana@example.com', 'payout_details' => null, 'payout_details_last4' => null];
        $state = payout_form_state($row, [], 'account@example.com');
        $this->assertSame('wise', $state['method']);
        $this->assertSame('EUR', $state['currency']);
        $this->assertSame('ana@example.com', $state['wise_email']);
        $this->assertNull($state['saved_destination']);

        $posted = payout_form_state($row, ['payout_method' => 'paypal', 'paypal_email' => 'typed@example.com'], 'account@example.com');
        $this->assertSame('paypal', $posted['method']);
        $this->assertSame('typed@example.com', $posted['paypal_email']);

        $new = payout_form_state(null, [], 'account@example.com');
        $this->assertSame('paypal', $new['method']);
        $this->assertSame('account@example.com', $new['paypal_email']);

        [$choice] = payout_validate($this->lkr(), ['payout_email' => 'nimal@example.lk']);
        $saved = payout_form_state($this->saved($choice), [], 'x@example.com');
        $this->assertSame('LKR', $saved['saved_currency']);
        $this->assertSame('the bank account ending 7890', $saved['saved_destination']);
        $this->assertSame('', $saved['details']['account_number']);
    }
}
