<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';
require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/pay.php';

final class PayTest extends DatabaseTestCase
{
    private mixed $savedAppEnv;
    /** @var list<array{0: string, 1: array}> every email the code tried to send */
    private array $mail = [];
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        $this->mail = [];
        premium_mail_fake(function (string $function, array $args): bool {
            $this->mail[] = [$function, $args];
            return true;
        });
        premium_stripe_fake(function (string $op, mixed $arg): ?array {
            if ($op !== 'checkout.create') {
                return null;
            }
            $this->created[] = $arg;
            return ['id' => 'cs_test_abc', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_abc'];
        });
    }

    protected function tearDown(): void
    {
        premium_mail_fake(null);
        premium_stripe_fake(null);
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    /** A job whose books are built, with its row as the endpoints load it. */
    private function job(string $source = ''): array
    {
        $made = cu_create_job($this->pdo, 'owner', 'Coffee roaster', '203.0.113.9', $source);
        cu_save_books($this->pdo, $made['id'], ['currency' => 'CAD', 'lines' => [['id' => 1], ['id' => 2]]], 'ready');
        return ['token' => $made['token'], 'row' => cu_job_by_token($this->pdo, $made['token'])];
    }

    private function row(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT *, TIMESTAMPDIFF(HOUR, NOW(), expires_at) AS hours_left FROM catchup_jobs WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private static function session(array $job, string $token, array $change = []): array
    {
        return array_replace_recursive([
            'id' => 'cs_test_abc', 'livemode' => false, 'mode' => 'payment', 'payment_status' => 'paid',
            'currency' => 'cad', 'amount_total' => 11187,
            'customer_details' => ['email' => 'Buyer@Example.com'],
            'metadata' => ['argo_product' => 'catchup', 'catchup_job' => (string) $job['id'], 'environment' => 'sandbox'],
            'success_url' => cu_books_url($token) . '&paid={CHECKOUT_SESSION_ID}',
        ], $change);
    }

    public function testTheLinkOpensTheJobAndNothingElseDoes(): void
    {
        $job = $this->job();

        $this->assertSame('ready', $job['row']['status']);
        $this->assertSame('Coffee roaster', cu_job_business($job['row']));
        $this->assertNull(cu_job_by_token($this->pdo, cu_new_token()));
        $this->assertNull(cu_job_by_token($this->pdo, 'not-a-token'));
        $this->assertNull(cu_job_by_token($this->pdo, ['array']));
    }

    public function testTheLinkItselfIsNeverStored(): void
    {
        $job = $this->job();

        $stored = json_encode($this->row((int) $job['row']['id']));

        $this->assertStringNotContainsString($job['token'], $stored);
        $this->assertStringNotContainsString('Coffee roaster', $stored);
        $this->assertStringNotContainsString('203.0.113.9', $stored);
    }

    public function testAJobFromTheOtherEnvironmentCannotBeOpened(): void
    {
        $job = $this->job();
        $this->pdo->prepare("UPDATE catchup_jobs SET environment = 'production' WHERE id = ?")->execute([$job['row']['id']]);

        $this->assertNull(cu_job_by_token($this->pdo, $job['token']));
    }

    public function testAnExpiredJobCannotBeOpenedAndIsDeletedWithItsFiles(): void
    {
        $job = $this->job();
        $id = (int) $job['row']['id'];
        cu_save_file($this->pdo, $id, 'a.pdf', 10, hash('sha256', 'a'), ['kind' => 'statement', 'status' => 'done', 'lines' => [], 'check' => null, 'message' => '']);
        $other = $this->job();
        $this->pdo->prepare('UPDATE catchup_jobs SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?')->execute([$id]);

        $this->assertNull(cu_job_by_token($this->pdo, $job['token']));
        $this->assertSame(1, cu_purge_expired($this->pdo));
        $this->assertSame([], cu_job_files($this->pdo, $id));
        $this->assertNotNull(cu_job_by_token($this->pdo, $other['token']));
    }

    public function testBooksComeBackOutOfStorageExactlyAsTheyWentIn(): void
    {
        $made = cu_create_job($this->pdo, 'accountant', '', '203.0.113.9', '');
        $books = ['currency' => 'CAD', 'lines' => [['id' => 1, 'desc' => 'CAFÉ "Zoë" <b>', 'amount' => -12.5], ['id' => 2, 'desc' => '', 'amount' => 1000.0]]];

        cu_save_books($this->pdo, $made['id'], $books, 'ready');
        $row = cu_job_by_token($this->pdo, $made['token']);

        $this->assertSame($books, cu_load_books($row));
        $this->assertSame(2, (int) $row['line_count']);
        $this->assertSame('accountant', $row['audience']);
        $this->assertStringNotContainsString('Zoë', (string) $row['books']);
    }

    public function testThePaymentIsOneChargeInTheSitesCurrencyThatLeadsBackToTheBooks(): void
    {
        $job = $this->job('ag-1234');

        $url = cu_start_checkout($this->pdo, $job['row'], $job['token']);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_abc', $url);
        $sent = $this->created[0];
        $price = cu_price();
        $this->assertSame('payment', $sent['mode']);
        $this->assertSame($price['cents'], $sent['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(strtolower($price['currency']), $sent['line_items'][0]['price_data']['currency']);
        $this->assertSame(['argo_product' => 'catchup', 'catchup_job' => (string) $job['row']['id'], 'environment' => 'sandbox', 'source_code' => 'ag-1234'], $sent['metadata']);
        $this->assertSame($sent['metadata'], $sent['payment_intent_data']['metadata']);
        $this->assertSame(cu_books_url($job['token']) . '&paid={CHECKOUT_SESSION_ID}', $sent['success_url']);
        $this->assertSame('cs_test_abc', $this->row((int) $job['row']['id'])['stripe_session_id']);
    }

    public function testAPaidSessionUnlocksTheBooksAndKeepsThemLonger(): void
    {
        $job = $this->job();

        $this->assertFalse(cu_is_paid($job['row']));
        $this->assertTrue(cu_fulfil_checkout($this->pdo, self::session($job['row'], $job['token'])));

        $row = $this->row((int) $job['row']['id']);
        $this->assertTrue(cu_is_paid($row));
        $this->assertSame(['buyer@example.com', 11187, 'CAD'], [$row['email'], (int) $row['amount_cents'], $row['paid_currency']]);
        $this->assertEqualsWithDelta(CU_PAID_DAYS * 24, (int) $row['hours_left'], 1);
    }

    public function testTheBuyerIsEmailedTheirLinkOnceHoweverManyTimesStripeSaysSo(): void
    {
        $job = $this->job();
        $session = self::session($job['row'], $job['token']);

        $this->assertTrue(cu_fulfil_checkout($this->pdo, $session));
        $this->assertTrue(cu_fulfil_checkout($this->pdo, $session));
        $this->assertTrue(cu_fulfil_checkout($this->pdo, $session));

        $this->assertSame(['cu_send_books_email', 'cu_notify_admin_of_sale'], array_column($this->mail, 0));
        $this->assertSame(['buyer@example.com', $job['token']], $this->mail[0][1]);
    }

    public function testASessionThatIsNotAPaidCatchUpSaleUnlocksNothing(): void
    {
        $job = $this->job();
        $wrong = [
            'not paid yet' => ['payment_status' => 'unpaid'],
            'a subscription' => ['mode' => 'subscription'],
            'another product' => ['metadata' => ['argo_product' => 'premium']],
            'the live site' => ['metadata' => ['environment' => 'production']],
            'a live payment on a test server' => ['livemode' => true],
            'no job' => ['metadata' => ['catchup_job' => 'abc']],
            'a job that does not exist' => ['metadata' => ['catchup_job' => '999999999']],
        ];

        foreach ($wrong as $why => $change) {
            $this->assertFalse(cu_fulfil_checkout($this->pdo, self::session($job['row'], $job['token'], $change)), $why);
        }
        $this->assertFalse(cu_is_paid($this->row((int) $job['row']['id'])));
        $this->assertSame([], $this->mail);
    }

    public function testAFullRefundLocksTheBooksAgain(): void
    {
        $job = $this->job();
        $id = (int) $job['row']['id'];
        cu_fulfil_checkout($this->pdo, self::session($job['row'], $job['token']));
        $charge = ['livemode' => false, 'refunded' => true, 'metadata' => ['argo_product' => 'catchup', 'catchup_job' => (string) $id, 'environment' => 'sandbox']];

        cu_record_refund($this->pdo, ['refunded' => false] + $charge);
        $this->assertTrue(cu_is_paid($this->row($id)));

        cu_record_refund($this->pdo, $charge);
        $this->assertFalse(cu_is_paid($this->row($id)));
        $this->assertFalse(cu_fulfil_checkout($this->pdo, self::session($job['row'], $job['token'])));
    }

    public function testTheBooksLinkAndThePriceLabel(): void
    {
        $token = cu_new_token();

        $this->assertStringEndsWith('/catch-up-bookkeeping/books/?job=' . $token, cu_books_url($token));
        $this->assertMatchesRegularExpression('/^\$\d[\d,.]* [A-Z]{3}$/', cu_price_label());
    }
}
