<?php
declare(strict_types=1);

namespace Tests\Unit\PixelTwin;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/pixeltwin/lib/steam_txn.php';

final class PurchaseTest extends DatabaseTestCase
{
    private const STEAM_ID = '76561198000000042';
    private const KEYS = ['APP_ENV', 'PIXELTWIN_DEV_BYPASS', 'PIXELTWIN_STEAM_WEB_API_KEY', 'PIXELTWIN_STEAM_APP_ID'];

    private array $savedEnv = [];
    private mixed $savedAddr;
    /** @var array<int, array{method:string, url:string, body:?string}> */
    private array $calls = [];
    private array $userInfo = ['currency' => 'CAD', 'country' => 'CA', 'status' => 'Active'];
    private bool $initOk = true;
    private bool $finalizeOk = true;
    private int $finalizeFailures = 0;
    /** What QueryTxn answers about a purchase; null when Steam cannot be asked. */
    private ?string $queryStatus = 'Init';
    private ?\Closure $duringSteamCall = null;
    private string $rawBody = '';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->savedEnv[$k] = $_ENV[$k] ?? null;
        }
        $this->savedAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        $_ENV['PIXELTWIN_STEAM_WEB_API_KEY'] = 'test-key';
        $_ENV['PIXELTWIN_STEAM_APP_ID'] = '480';
        unset($_ENV['PIXELTWIN_DEV_BYPASS']);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        pixeltwin_http_fake(function (string $method, string $url, array $headers, ?string $body): array {
            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => $body];
            if ($this->rawBody !== '') {
                return ['status' => 200, 'body' => $this->rawBody];
            }
            if ($this->duringSteamCall !== null && !str_contains($url, '/GetUserInfo/')) {
                ($this->duringSteamCall)();
            }
            if (str_contains($url, '/GetUserInfo/')) {
                return $this->ok(['params' => $this->userInfo]);
            }
            if (str_contains($url, '/InitTxn/')) {
                return $this->initOk ? $this->ok(['params' => ['orderid' => '1', 'transid' => '987654321']]) : $this->steamFailure();
            }
            if (str_contains($url, '/FinalizeTxn/')) {
                if ($this->finalizeFailures > 0) {
                    $this->finalizeFailures--;
                    return ['status' => 0, 'body' => ''];
                }
                return $this->finalizeOk ? $this->ok(['params' => ['orderid' => '1', 'transid' => '987654321']]) : $this->steamFailure();
            }
            if (str_contains($url, '/QueryTxn/')) {
                return $this->queryStatus === null ? ['status' => 0, 'body' => ''] : $this->ok(['params' => ['orderid' => '1', 'transid' => '987654321', 'status' => $this->queryStatus]]);
            }
            return ['status' => 404, 'body' => ''];
        });
    }

    protected function tearDown(): void
    {
        pixeltwin_http_fake(null);
        foreach ($this->savedEnv as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
            } else {
                $_ENV[$k] = $v;
            }
        }
        if ($this->savedAddr === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->savedAddr;
        }
        parent::tearDown();
    }

    private function ok(array $response): array
    {
        return ['status' => 200, 'body' => json_encode(['response' => ['result' => 'OK'] + $response])];
    }

    private function steamFailure(): array
    {
        return ['status' => 200, 'body' => json_encode(['response' => ['result' => 'Failure', 'error' => ['errorcode' => 8, 'errordesc' => 'Invalid parameter']]])];
    }

    private function makeOrder(string $status = 'checked'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO pixeltwin_orders (environment, steam_id, status, species, short_name, description, last_used_at)
             VALUES ('sandbox', ?, ?, 'dog', 'brown dog', 'A brown dog.', '2020-01-01 00:00:00')"
        );
        $stmt->execute([self::STEAM_ID, $status]);
        return (int) $this->pdo->lastInsertId();
    }

    private function row(int $id): array
    {
        return $this->pdo->query('SELECT * FROM pixeltwin_orders WHERE id = ' . $id)->fetch();
    }

    private function bodyOf(string $urlPart): array
    {
        foreach ($this->calls as $c) {
            if (str_contains($c['url'], $urlPart)) {
                parse_str((string) $c['body'], $fields);
                return $fields;
            }
        }
        $this->fail("no call to $urlPart");
    }

    private function callsTo(string $urlPart): array
    {
        return array_values(array_filter($this->calls, static fn($c) => str_contains($c['url'], $urlPart)));
    }

    public function test_buy_moves_checked_to_paying_with_users_currency(): void
    {
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(200, $r['status']);
        $this->assertTrue($r['body']['success']);
        $this->assertSame('paying', $r['body']['status']);
        $row = $this->row($id);
        $this->assertSame('paying', $row['status']);
        $this->assertSame('CAD', $row['currency']);
        $this->assertSame(299, (int) $row['amount_cents']);
        $this->assertSame('987654321', $row['steam_transid']);
        $this->assertSame((string) $row['steam_order_id'], $r['body']['steamOrderId']);
        $init = $this->bodyOf('/InitTxn/v3/');
        $this->assertSame($r['body']['steamOrderId'], $init['orderid']);
        $this->assertSame('299', $init['amount']['0'] ?? $init['amount[0]'] ?? null);
        $this->assertSame('client', $init['usersession']);
        $this->assertNotSame('2020-01-01 00:00:00', $row['last_used_at']);
    }

    public function test_buy_refuses_unknown_currency(): void
    {
        $this->userInfo['currency'] = 'XXX';
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(409, $r['status']);
        $this->assertSame('CURRENCY_UNSUPPORTED', $r['body']['errorCode']);
        $this->assertSame("Purchases aren't available in your Steam currency yet.", $r['body']['message']);
        $this->assertSame('checked', $this->row($id)['status']);
        $this->assertCount(0, $this->callsTo('/InitTxn/'));
    }

    public function test_buy_refuses_locked_account(): void
    {
        $this->userInfo['status'] = 'Locked';
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(403, $r['status']);
        $this->assertSame('STEAM_ACCOUNT_LOCKED', $r['body']['errorCode']);
        $this->assertSame("Your Steam account can't make purchases right now.", $r['body']['message']);
        $this->assertSame('checked', $this->row($id)['status']);
        $this->assertCount(0, $this->callsTo('/InitTxn/'));
    }

    public function test_init_failure_leaves_order_checked(): void
    {
        $this->initOk = false;
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(502, $r['status']);
        $this->assertSame('STEAM_ERROR', $r['body']['errorCode']);
        $this->assertSame('checked', $this->row($id)['status']);
        $this->assertNull($this->row($id)['steam_transid']);
    }

    public function test_buy_on_a_non_checked_order_is_a_conflict(): void
    {
        $id = $this->makeOrder('paid');
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(409, $r['status']);
        $this->assertCount(0, $this->calls);
    }

    public function test_getuserinfo_is_a_get_and_init_and_finalize_are_posts(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame('GET', $this->callsTo('/GetUserInfo/v2/')[0]['method']);
        $this->assertSame('POST', $this->callsTo('/InitTxn/v3/')[0]['method']);
        $this->assertSame('POST', $this->callsTo('/FinalizeTxn/v2/')[0]['method']);
    }

    public function test_sandbox_uses_sandbox_interface(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        foreach ($this->calls as $c) {
            $this->assertStringContainsString('/ISteamMicroTxnSandbox/', $c['url']);
        }
        $_ENV['APP_ENV'] = 'production';
        $this->assertSame('https://partner.steam-api.com/ISteamMicroTxn/InitTxn/v3/', pixeltwin_steam_url('InitTxn/v3'));
    }

    public function test_each_buy_attempt_gets_a_new_steam_order_id(): void
    {
        $id = $this->makeOrder();
        $first = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english')['body']['steamOrderId'];
        pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame('checked', $this->row($id)['status']);
        $second = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english')['body']['steamOrderId'];
        $this->assertNotSame($first, $second);
        $this->assertSame($second, (string) $this->row($id)['steam_order_id']);
    }

    public function test_language_mapping(): void
    {
        $this->assertSame('en', pixeltwin_language_code('english'));
        $this->assertSame('zh', pixeltwin_language_code('schinese'));
        $this->assertSame('ko', pixeltwin_language_code('koreana'));
        $this->assertSame('pt', pixeltwin_language_code('brazilian'));
        $this->assertSame('es', pixeltwin_language_code('latam'));
        $this->assertSame('en', pixeltwin_language_code('klingon'));
        $this->assertSame('en', pixeltwin_language_code(''));

        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'koreana');
        $this->assertSame('ko', $this->bodyOf('/InitTxn/')['language']);
    }

    public function test_price_table_follows_steam_units(): void
    {
        $this->assertSame(299, pixeltwin_price('CAD'));
        $this->assertSame(199, pixeltwin_price('USD'));
        $this->assertNull(pixeltwin_price('XXX'));
        foreach (['EUR', 'GBP', 'AUD', 'NZD', 'JPY', 'KRW', 'CNY', 'BRL', 'MXN', 'PLN', 'CHF', 'NOK', 'INR', 'IDR', 'PHP', 'SGD', 'HKD', 'TWD', 'THB', 'MYR', 'VND', 'ZAR', 'UAH', 'KZT', 'SAR', 'AED', 'ILS', 'CLP', 'PEN', 'COP', 'CRC', 'UYU', 'KWD', 'QAR'] as $c) {
            $this->assertGreaterThan(0, pixeltwin_price($c), $c);
        }
        $increments = ['JPY' => 100, 'IDR' => 100, 'INR' => 100, 'KZT' => 100, 'TWD' => 100, 'UAH' => 100, 'UYU' => 100, 'CLP' => 100, 'COP' => 100, 'KRW' => 1000, 'CRC' => 500, 'VND' => 50000];
        foreach ($increments as $c => $step) {
            $this->assertSame(0, pixeltwin_price($c) % $step, "$c must be a multiple of $step");
        }
    }

    public function test_finalize_authorized_pays_three_tries(): void
    {
        $id = $this->makeOrder();
        $steamOrderId = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english')['body']['steamOrderId'];
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertNotNull($row['paid_at']);
        $this->assertSame($steamOrderId, $this->bodyOf('/FinalizeTxn/')['orderid']);
    }

    public function test_finalize_failure_leaves_order_paying(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->finalizeOk = false;
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame(502, $r['status']);
        $this->assertSame('STEAM_ERROR', $r['body']['errorCode']);
        $this->assertSame('paying', $this->row($id)['status']);
    }

    public function test_finalize_declined_returns_to_checked(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame('checked', $r['body']['status']);
        $this->assertSame('checked', $this->row($id)['status']);
        $this->assertCount(0, $this->callsTo('/FinalizeTxn/'));
    }

    public function test_finalize_declined_on_checked_order_just_returns_state(): void
    {
        $id = $this->makeOrder();
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame(200, $r['status']);
        $this->assertSame('checked', $r['body']['status']);
        $this->assertCount(0, $this->calls);
    }

    public function test_finalize_twice_is_idempotent(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $first = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $second = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame($first['body'], $second['body']);
        $this->assertCount(1, $this->callsTo('/FinalizeTxn/'));
    }

    public function test_finalize_on_other_statuses_is_a_conflict(): void
    {
        $id = $this->makeOrder('checked');
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame(409, $r['status']);
        $id = $this->makeOrder('drawing');
        $this->assertSame(409, pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false)['status']);
    }

    public function test_other_players_order_is_not_found(): void
    {
        $id = $this->makeOrder();
        $this->assertSame(404, pixeltwin_buy($this->pdo, '76561198000000099', $id, 'english')['status']);
        $this->assertSame(404, pixeltwin_finalize($this->pdo, '76561198000000099', $id, true)['status']);
    }

    public function test_second_buy_while_first_is_in_flight_is_refused(): void
    {
        $id = $this->makeOrder();
        $inner = null;
        $this->duringSteamCall = function () use ($id, &$inner): void {
            $this->duringSteamCall = null;
            $inner = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        };
        $outer = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(409, $inner['status']);
        $this->assertSame('ORDER_STATE', $inner['body']['errorCode']);
        $this->assertSame(200, $outer['status']);
        $this->assertCount(1, $this->callsTo('/InitTxn/'));
        $row = $this->row($id);
        $this->assertSame($outer['body']['steamOrderId'], (string) $row['steam_order_id']);
        $this->assertSame('987654321', $row['steam_transid']);
    }

    public function test_failed_buy_reverts_only_its_own_claim(): void
    {
        $this->initOk = false;
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(502, $r['status']);
        $this->assertSame('checked', $this->row($id)['status']);

        $this->duringSteamCall = function () use ($id): void {
            $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'paid' WHERE id = $id");
        };
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame('paid', $this->row($id)['status']);
    }

    public function test_finalize_refused_by_steam_but_paid_meanwhile_returns_paid(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->finalizeOk = false;
        $this->duringSteamCall = function () use ($id): void {
            $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'paid', tries_left = 3, paid_at = NOW() WHERE id = $id");
        };
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
    }

    public function test_decline_does_not_undo_a_payment_that_landed_first(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->pdo->exec("UPDATE pixeltwin_orders SET status = 'paid', tries_left = 3 WHERE id = $id");
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame('paid', $this->row($id)['status']);
    }

    public function test_non_object_steam_answer_is_a_clean_failure(): void
    {
        foreach (['42', '"text"', 'null', '[]'] as $raw) {
            $this->rawBody = $raw;
            $id = $this->makeOrder();
            $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
            $this->assertSame(502, $r['status'], $raw);
            $this->assertSame('checked', $this->row($id)['status']);
        }
    }

    public function test_finalize_that_times_out_after_steam_took_the_money_marks_the_order_paid(): void
    {
        $id = $this->makeOrder();
        $steamOrderId = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english')['body']['steamOrderId'];
        $this->finalizeFailures = 1;
        $this->queryStatus = 'Succeeded';
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $query = $this->callsTo('/QueryTxn/v3/');
        $this->assertCount(1, $query);
        $this->assertSame('GET', $query[0]['method']);
        $this->assertStringContainsString('orderid=' . $steamOrderId, $query[0]['url']);
        $this->assertCount(1, $this->callsTo('/FinalizeTxn/'));
    }

    public function test_finalize_that_fails_on_an_approved_purchase_finalizes_once_more(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->finalizeFailures = 1;
        $this->queryStatus = 'Approved';
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, true);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame('paid', $this->row($id)['status']);
        $this->assertCount(2, $this->callsTo('/FinalizeTxn/'));
    }

    public function test_decline_after_a_landed_payment_marks_the_order_paid(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->queryStatus = 'Succeeded';
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame(200, $r['status']);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame('paid', $this->row($id)['status']);
        $this->assertSame(3, (int) $this->row($id)['tries_left']);
        $again = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame(409, $again['status']);
        $this->assertCount(1, $this->callsTo('/InitTxn/'));
    }

    public function test_decline_of_an_approved_purchase_finalizes_it(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->queryStatus = 'Approved';
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame('paid', $r['body']['status']);
        $this->assertSame('paid', $this->row($id)['status']);
        $this->assertCount(1, $this->callsTo('/FinalizeTxn/'));
    }

    public function test_decline_when_steam_cannot_be_asked_keeps_the_order_paying(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->queryStatus = null;
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame(502, $r['status']);
        $this->assertSame('STEAM_ERROR', $r['body']['errorCode']);
        $this->assertSame('paying', $this->row($id)['status']);
    }

    public function test_decline_reverts_when_steam_took_nothing(): void
    {
        $id = $this->makeOrder();
        pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->queryStatus = 'Failed';
        $r = pixeltwin_finalize($this->pdo, self::STEAM_ID, $id, false);
        $this->assertSame('checked', $r['body']['status']);
        $this->assertSame('checked', $this->row($id)['status']);
        $this->assertCount(1, $this->callsTo('/QueryTxn/'));
    }

    public function test_dev_bypass_buy_pays_immediately(): void
    {
        $_ENV['PIXELTWIN_DEV_BYPASS'] = '1';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $id = $this->makeOrder();
        $r = pixeltwin_buy($this->pdo, self::STEAM_ID, $id, 'english');
        $this->assertSame('paid', $r['body']['status']);
        $row = $this->row($id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3, (int) $row['tries_left']);
        $this->assertCount(0, $this->calls);
    }
}
