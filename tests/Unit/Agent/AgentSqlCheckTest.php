<?php
declare(strict_types=1);

namespace Tests\Unit\Agent;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/api/agent/lib.php';

/** The words check is what keeps the agent's SQL to the listed tables, so nothing in a query may hide a name from it. */
final class AgentSqlCheckTest extends TestCase
{
    private const TABLES = [
        'statistics', 'referral_events', 'uninstall_feedback', 'agent_notes',
        'community_users', 'admin_users', 'license_keys', 'premium_subscriptions',
    ];

    public static function hiddenByQuotes(): array
    {
        return [
            'a quote inside backticks, from the review' => ["SELECT email, reset_token, password_hash, 1 AS `'` FROM community_users WHERE 1 = '1'"],
            'a double quote inside backticks' => ['SELECT email, password_hash, 1 AS `"` FROM community_users WHERE 1 = "1"'],
            'a backslash and a quote inside backticks' => ["SELECT 1 AS `\\'`, password_hash FROM community_users WHERE 'a' = 'a'"],
            'a backslash inside backticks' => ["SELECT 1 AS `\\`, two_factor_secret FROM admin_users"],
            'a doubled backtick' => ["SELECT 1 AS `a``'`, email FROM community_users WHERE '1' = '1'"],
            'an empty name' => ['SELECT 1 AS ``, email FROM community_users'],
            'an unclosed backtick' => ['SELECT 1 AS `x, email FROM community_users'],
            'a space inside backticks' => ['SELECT 1 AS `a b` FROM statistics'],
            'a hidden column behind a quote in backticks' => ["SELECT 1 AS `'`, ip_address FROM statistics WHERE 1 = '1'"],
        ];
    }

    #[DataProvider('hiddenByQuotes')]
    public function test_quotes_cannot_hide_a_name(string $sql): void
    {
        $this->assertNotNull(agent_sql_problem($sql, self::TABLES), 'let through: ' . $sql);
    }

    public static function namesInBackticks(): array
    {
        return [
            'a customer table' => ['SELECT * FROM `community_users`'],
            'a customer table glued to its alias' => ['SELECT u.email FROM `community_users`u'],
            'a customer table qualified by the database' => ['SELECT * FROM `argo_books`.`license_keys`'],
            'a hidden column' => ['SELECT `ip_address` FROM statistics'],
            'the catalogue' => ['SELECT * FROM `information_schema`.`tables`'],
            'the server users' => ['SELECT * FROM `mysql`.`user`'],
        ];
    }

    #[DataProvider('namesInBackticks')]
    public function test_a_name_in_backticks_is_still_checked(string $sql): void
    {
        $this->assertNotNull(agent_sql_problem($sql, self::TABLES), 'let through: ' . $sql);
    }

    public function test_plain_queries_still_run(): void
    {
        foreach ([
            'SELECT event_type, COUNT(*) FROM statistics GROUP BY event_type',
            'SELECT `event_type`, COUNT(*) AS `n` FROM `statistics` GROUP BY `event_type`',
            "SELECT * FROM referral_events WHERE event_type = 'it''s `quoted`'",
            'SELECT * FROM referral_events WHERE event_type = "say \\"hi\\""',
            'SELECT s.`event_type` FROM `statistics` AS s WHERE s.event_type = \'page_view\';',
        ] as $sql) {
            $this->assertNull(agent_sql_problem($sql, self::TABLES), 'refused: ' . $sql);
        }
    }
}
