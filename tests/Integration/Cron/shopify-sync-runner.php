<?php
/**
 * Runs cron/shopify_sync.php for ShopifySyncTest, against the test database and with Shopify replaced by a stand-in.
 *
 * The first argument is a JSON file naming each store's behaviour: "ok" answers every query, "fail" answers
 * every GraphQL call with a server error, and "revoked" refuses its access token and the token refresh with 401.
 * An "ok" store may also give "bulk_status", the status its running backfill reports. A "_budget" key sets the run's time budget in seconds.
 * A "_partner" key maps a shop gid to the subscription the Partner API reports for it, or to "fail" for a Partner API that refuses
 * the request with 401 as it does a bad token; a gid it leaves out has none.
 *
 * Usage: php shopify-sync-runner.php <scenario.json>
 */
declare(strict_types=1);

$root = dirname(__DIR__, 3);

require_once $root . '/vendor/autoload.php';
require_once $root . '/tests/Integration/Shopify/shopify-test-env.php';
Dotenv\Dotenv::createMutable($root, '.env.testing')->load();

if (($_ENV['DB_NAME'] ?? '') !== 'argo_books_test') {
    fwrite(STDERR, "shopify-sync-runner refused to start: DB_NAME is not argo_books_test\n");
    exit(2);
}
foreach (shopify_test_server_env($root) as $key => $value) {
    $_ENV[$key] = $value;
}
$_ENV['SHOPIFY_PARTNER_ID'] = '123';
$_ENV['SHOPIFY_PARTNER_TOKEN'] = 'prtapi_test';
$_ENV['SHOPIFY_APP_GID'] = 'gid://shopify/App/42';

$scenario = json_decode((string) file_get_contents((string) ($argv[1] ?? '')), true);
if (!is_array($scenario)) {
    fwrite(STDERR, "shopify-sync-runner needs a scenario file\n");
    exit(2);
}
$argv = [$argv[0]];
if (isset($scenario['_budget'])) {
    define('SHOPIFY_SYNC_BUDGET_SECONDS', (int) $scenario['_budget']);
}
$partner = is_array($scenario['_partner'] ?? null) ? $scenario['_partner'] : [];
unset($scenario['_budget'], $scenario['_partner']);

require_once $root . '/shopify/lib/http.php';

shopify_sleep_fake(static function (int $seconds): void {
});
shopify_http_fake(static function (string $method, string $url, array $headers, ?string $body) use ($scenario, $partner): array {
    $reply = static fn (int $status, array $json): array => ['status' => $status, 'headers' => [], 'body' => json_encode($json)];
    $domain = (string) parse_url($url, PHP_URL_HOST);
    if ($domain === 'partners.shopify.com') {
        $shopGid = (string) (json_decode((string) $body, true)['variables']['shopId'] ?? '');
        if (($partner[$shopGid] ?? null) === 'fail') {
            return $reply(401, ['errors' => '[API] Invalid API key or access token (unrecognized login or wrong password)']);
        }
        return $reply(200, ['data' => ['activeSubscription' => $partner[$shopGid] ?? null]]);
    }
    $shop = $scenario[$domain] ?? null;
    if (!is_array($shop)) {
        return $reply(404, ['errors' => 'Not a store in this scenario: ' . $domain]);
    }
    $mode = (string) ($shop['mode'] ?? 'ok');

    if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/admin/oauth/access_token')) {
        if ($mode === 'revoked') {
            return $reply(401, ['error' => 'invalid_grant', 'error_description' => 'This request requires an active refresh_token']);
        }
        return $reply(200, ['access_token' => 'shpat_new', 'expires_in' => 3600, 'refresh_token' => 'shprt_new', 'refresh_token_expires_in' => 7776000]);
    }
    if ($mode === 'revoked') {
        return $reply(401, ['errors' => '[API] Invalid API key or access token (unrecognized login or wrong password)']);
    }
    if ($mode === 'fail') {
        return $reply(500, ['errors' => 'Internal error']);
    }

    $query = (string) (json_decode((string) $body, true)['query'] ?? '');
    $page = ['hasNextPage' => false, 'endCursor' => null];
    if (str_contains($query, 'payouts(')) {
        return $reply(200, ['data' => ['shopifyPaymentsAccount' => ['payouts' => ['pageInfo' => $page, 'nodes' => $shop['payouts'] ?? []]]]]);
    }
    if (str_contains($query, 'balanceTransactions(')) {
        return $reply(200, ['data' => ['shopifyPaymentsAccount' => ['balanceTransactions' => ['pageInfo' => $page, 'nodes' => [['type' => 'CHARGE']]]]]]);
    }
    if (str_contains($query, 'bulkOperation(id:')) {
        return $reply(200, ['data' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/1', 'status' => $shop['bulk_status'] ?? 'RUNNING', 'errorCode' => 'INTERNAL_SERVER_ERROR', 'objectCount' => '0', 'url' => null]]]);
    }
    if (str_contains($query, 'bulkOperationRunQuery')) {
        return $reply(200, ['data' => ['bulkOperationRunQuery' => ['bulkOperation' => ['id' => 'gid://shopify/BulkOperation/2', 'status' => 'CREATED'], 'userErrors' => []]]]);
    }
    if (str_contains($query, 'order(id:')) {
        return $reply(200, ['data' => ['order' => null]]);
    }
    return $reply(200, ['errors' => [['message' => 'Unexpected query: ' . $query]]]);
});

require $root . '/cron/shopify_sync.php';
