<?php
declare(strict_types=1);

namespace Tests\Integration\Shopify;

use PDO;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private const TABLES = [
        'shopify_shops',
        'shopify_connections',
        'shopify_pairing_codes',
        'shopify_orders',
        'shopify_order_taxes',
        'shopify_refunds',
        'shopify_payouts',
        'shopify_import_batches',
        'shopify_refresh_queue',
        'shopify_webhook_seen',
        'shopify_books_summaries',
        'shopify_redacted_orders',
        'shopify_data_access_log',
    ];

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = $GLOBALS['pdo'];
    }

    public function testEveryShopifyTableHasEnvironment(): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'environment'"
        );
        foreach (self::TABLES as $table) {
            $stmt->execute([$table]);
            $column = $stmt->fetch();
            $this->assertNotFalse($column, "$table has no environment column");
            $this->assertSame("enum('production','sandbox')", $column['COLUMN_TYPE'], $table);
            $this->assertSame('NO', $column['IS_NULLABLE'], $table);
        }
    }

    public function testPremiumSubscriptionsHasPlanTier(): void
    {
        $stmt = $this->pdo->query(
            "SELECT column_name AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS dflt
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'premium_subscriptions'
               AND column_name IN ('plan_tier', 'shopify_shop_id')"
        );
        $columns = [];
        foreach ($stmt->fetchAll() as $row) {
            $columns[$row['name']] = $row;
        }

        $this->assertArrayHasKey('plan_tier', $columns);
        $this->assertSame("enum('premium','premium_payroll','premium_payroll_ca')", $columns['plan_tier']['type']);
        $this->assertSame('NO', $columns['plan_tier']['nullable']);
        $this->assertSame('premium', $columns['plan_tier']['dflt']);

        $this->assertArrayHasKey('shopify_shop_id', $columns);
        $this->assertSame('YES', $columns['shopify_shop_id']['nullable']);

        $unique = $this->pdo->query(
            "SELECT NON_UNIQUE FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'premium_subscriptions'
               AND index_name = 'uq_shopify_shop' AND column_name = 'shopify_shop_id'"
        )->fetchColumn();
        $this->assertNotFalse($unique, 'uq_shopify_shop is missing');
        $this->assertSame(0, (int) $unique);
    }

    public function testKeysHavePlanTier(): void
    {
        $column = $this->pdo->query(
            "SELECT COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS dflt
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'premium_subscription_keys' AND column_name = 'plan_tier'"
        )->fetch();

        $this->assertNotFalse($column, 'premium_subscription_keys has no plan_tier column');
        $this->assertSame("enum('premium','premium_payroll','premium_payroll_ca')", $column['type']);
        $this->assertSame('NO', $column['nullable']);
        $this->assertSame('premium', $column['dflt']);
    }
}
