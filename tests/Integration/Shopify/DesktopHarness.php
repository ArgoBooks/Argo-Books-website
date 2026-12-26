<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PDO;
use Tests\Helpers\LocalApiServer;

require_once PROJECT_ROOT . '/shopify/lib/desktop_api.php';
require_once PROJECT_ROOT . '/shopify/lib/webhooks.php';

/**
 * A committed shop and the desktop endpoints on a local server, for tests that reach them over HTTP and call the library in-process.
 */
trait DesktopHarness
{
    use LocalApiServer;

    private static string $baseUrl = '';

    private PDO $pdo;
    private int $shopId;
    private string $domain;

    public static function setUpBeforeClass(): void
    {
        self::$baseUrl = self::startApiServer(PROJECT_ROOT . '/tests/Integration/Shopify/shopify-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $GLOBALS['pdo'];
        $this->domain = 'a7-desk-' . bin2hex(random_bytes(4)) . '.myshopify.com';
        $this->shopId = (int) shopify_shop_upsert($this->pdo, $this->domain)['id'];
        $this->pdo->prepare(
            "UPDATE shopify_shops
             SET shop_name = 'Maple Goods', currency = 'CAD', iana_timezone = 'America/Toronto', indexed_from = '2026-01-01',
                 scopes = 'read_orders,read_all_orders,read_shopify_payments_payouts,read_shopify_payments_accounts',
                 access_token_enc = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
             WHERE id = ? AND environment = ?"
        )->execute([portal_encrypt('shpat_a7'), $this->shopId, current_environment()]);
        rate_limit_clear('shopify_pair_claim', '127.0.0.1');
    }

    protected function tearDown(): void
    {
        shopify_http_fake(null);
        $env = current_environment();
        $tables = [
            'shopify_order_taxes', 'shopify_refunds', 'shopify_orders', 'shopify_payouts', 'shopify_import_batches',
            'shopify_pairing_codes', 'shopify_connections', 'shopify_refresh_queue', 'shopify_books_summaries', 'shopify_redacted_orders',
        ];
        foreach ($tables as $table) {
            $this->pdo->prepare("DELETE FROM {$table} WHERE shop_id = ? AND environment = ?")->execute([$this->shopId, $env]);
        }
        $this->pdo->prepare(
            'DELETE k FROM premium_subscription_keys k JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id
             WHERE s.shopify_shop_id = ? AND s.environment = ?'
        )->execute([$this->shopId, $env]);
        $this->pdo->prepare('DELETE FROM premium_subscriptions WHERE shopify_shop_id = ? AND environment = ?')->execute([$this->shopId, $env]);
        $this->pdo->prepare('DELETE FROM shopify_shops WHERE id = ? AND environment = ?')->execute([$this->shopId, $env]);
        rate_limit_clear('shopify_pair_claim', '127.0.0.1');
        parent::tearDown();
    }

    /**
     * @return array{status: int, json: ?array, body: string}
     */
    private function call(string $method, string $path, array|string|null $body = null, array $headers = []): array
    {
        $ch = curl_init(self::$baseUrl . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = is_string($body) ? $body : json_encode($body);
        }
        curl_setopt_array($ch, $options);
        $response = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $json = json_decode($response, true);
        return ['status' => $status, 'json' => is_array($json) ? $json : null, 'body' => $response];
    }

    /**
     * Call an endpoint as the desktop holding $token.
     *
     * @return array{status: int, json: ?array, body: string}
     */
    private function desktop(string $token, string $method, string $path, array|string|null $body = null): array
    {
        return $this->call($method, $path, $body, ['Authorization: Bearer ' . $token]);
    }

    /**
     * @return array{status: int, json: ?array, body: string}
     */
    private function claimCode(string $code, string $deviceId, string $companyUid = 'company-a7'): array
    {
        return $this->call('POST', '/api/shopify/pair-claim.php', [
            'code' => $code,
            'company_uid' => $companyUid,
            'company_label' => 'Maple Goods Ltd',
            'app_version' => '2.0.28',
        ], ['X-Device-Id: ' . $deviceId]);
    }

    /**
     * Pair a desktop in-process and return its connection token and id.
     *
     * @return array{token: string, connection_id: int}
     */
    private function pairInProcess(string $deviceId = 'a7-device'): array
    {
        $code = shopify_pairing_code_create($this->pdo, $this->shopId);
        $claim = shopify_pairing_claim($this->pdo, $code['code'], [
            'owner_identity_hash' => hash('sha256', $deviceId),
            'company_uid' => 'company-a7',
            'company_label' => 'Maple Goods Ltd',
            'device_id' => $deviceId,
            'app_version' => '2.0.28',
        ]);
        $this->assertNotNull($claim);
        return ['token' => $claim['token'], 'connection_id' => (int) $claim['connection_id']];
    }

    private function shop(): array
    {
        return shopify_shop($this->pdo, $this->shopId);
    }

    private function setShop(string $column, ?string $value): void
    {
        $this->pdo->prepare("UPDATE shopify_shops SET {$column} = ? WHERE id = ? AND environment = ?")
            ->execute([$value, $this->shopId, current_environment()]);
    }

    private function connection(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shopify_connections WHERE id = ? AND environment = ?');
        $stmt->execute([$id, current_environment()]);
        return $stmt->fetch();
    }

    private static function paidPlan(string $handle = 'premium'): array
    {
        return shopify_plan_from_subscription([
            'trialEndsAt' => null,
            'cancelAtEndOfCycle' => false,
            'currentBillingCycle' => ['startTime' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400), 'endTime' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400)],
            'items' => [['handle' => $handle]],
            'pendingUpdate' => null,
        ]);
    }
}
