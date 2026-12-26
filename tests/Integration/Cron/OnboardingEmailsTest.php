<?php
declare(strict_types=1);

namespace Tests\Integration\Cron;

use Tests\Helpers\DatabaseTestCase;

/** The onboarding series must never send a step twice, mail someone who unsubscribed or bought Premium, or mail from the other environment's rows. */
final class OnboardingEmailsTest extends DatabaseTestCase
{
    private const DETAILS = ['country' => 'CA', 'language' => 'en', 'app_version' => '2.0.28', 'platform' => 'windows'];

    private function otherEnvironment(): string
    {
        return current_environment() === 'production' ? 'sandbox' : 'production';
    }

    /** A confirmed onboarding subscriber who signed up the given number of days ago. Returns its row id. */
    private function subscriber(string $email, int $daysAgo, array $overrides = []): int
    {
        $columns = array_merge([
            'email'             => $email,
            'context'           => 'onboarding',
            'environment'       => current_environment(),
            'status'            => 'confirmed',
            'source'            => 'app',
            'unsubscribe_token' => bin2hex(random_bytes(24)),
            'country'           => 'CA',
            'created_at'        => date('Y-m-d H:i:s', strtotime("-$daysAgo days")),
            'confirmed_at'      => date('Y-m-d H:i:s', strtotime("-$daysAgo days")),
        ], $overrides);

        $names = implode(', ', array_keys($columns));
        $marks = implode(', ', array_fill(0, count($columns), '?'));
        $this->pdo->prepare("INSERT INTO marketing_subscribers ($names) VALUES ($marks)")->execute(array_values($columns));
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<string> */
    private function candidateEmails(): array
    {
        $emails = array_column(onboarding_candidates($this->pdo, current_environment()), 'email');
        $emails = array_values(array_filter($emails, static fn(string $e) => str_ends_with($e, '@onboarding.test')));
        sort($emails);
        return $emails;
    }

    public function test_a_new_address_joins_confirmed_with_its_details(): void
    {
        $this->assertSame('subscribed', subscribe_onboarding('  New@Onboarding.test ', self::DETAILS));

        $row = $this->pdo->query("SELECT * FROM marketing_subscribers WHERE email = 'new@onboarding.test' AND context = 'onboarding'")->fetch();
        $this->assertSame('confirmed', $row['status']);
        $this->assertSame('app', $row['source']);
        $this->assertSame(current_environment(), $row['environment']);
        $this->assertSame('CA', $row['country']);
        $this->assertSame('windows', $row['platform']);
        $this->assertNotNull($row['confirmed_at']);
        $this->assertSame(48, strlen($row['unsubscribe_token']));
    }

    public function test_a_repeat_is_already_subscribed_and_changes_nothing(): void
    {
        $this->subscriber('repeat@onboarding.test', 3, ['status' => 'unsubscribed']);

        $this->assertSame('already_subscribed', subscribe_onboarding('repeat@onboarding.test', ['country' => 'FR'] + self::DETAILS));

        $row = $this->pdo->query("SELECT status, country FROM marketing_subscribers WHERE email = 'repeat@onboarding.test' AND context = 'onboarding'")->fetch();
        $this->assertSame(['status' => 'unsubscribed', 'country' => 'CA'], $row);
    }

    public function test_the_same_address_on_another_list_still_joins(): void
    {
        $this->subscriber('both@onboarding.test', 0, ['context' => 'newsletter']);

        $this->assertSame('subscribed', subscribe_onboarding('both@onboarding.test', self::DETAILS));
    }

    public function test_an_invalid_address_is_refused(): void
    {
        $this->assertSame('invalid', subscribe_onboarding('not-an-email', self::DETAILS));
        $this->assertSame('invalid', subscribe_onboarding('', self::DETAILS));
        $this->assertSame('invalid', subscribe_onboarding(str_repeat('a', 250) . '@example.com', self::DETAILS));
    }

    public function test_details_keep_only_values_of_the_expected_shape(): void
    {
        $this->assertSame(
            ['country' => 'CA', 'language' => 'fr-ca', 'app_version' => '2.0.28', 'platform' => 'macos'],
            onboarding_subscriber_details(['country' => 'ca', 'language' => 'fr_CA', 'appVersion' => '2.0.28', 'platform' => 'macOS'])
        );
        $this->assertSame(
            ['country' => null, 'language' => null, 'app_version' => null, 'platform' => null],
            onboarding_subscriber_details(['country' => '', 'language' => '<b>', 'appVersion' => str_repeat('9', 40), 'platform' => 'android'])
        );
        $this->assertSame(
            ['country' => null, 'language' => null, 'app_version' => null, 'platform' => null],
            onboarding_subscriber_details(['country' => ['CA'], 'platform' => 7])
        );
    }

    public function test_the_latest_step_reached_is_due_once(): void
    {
        $this->assertSame(['step' => 'day0', 'passed_over' => []], onboarding_due_step(0, []));
        $this->assertSame(['step' => null, 'passed_over' => []], onboarding_due_step(1, ['day0']));
        $this->assertSame(['step' => 'day2', 'passed_over' => []], onboarding_due_step(3, ['day0']));
        $this->assertSame(['step' => null, 'passed_over' => []], onboarding_due_step(13, ['day0', 'day2', 'day5', 'day9']));
        $this->assertSame(['step' => 'day14', 'passed_over' => []], onboarding_due_step(20, ['day0', 'day2', 'day5', 'day9']));
        $this->assertSame(['step' => null, 'passed_over' => []], onboarding_due_step(25, ['day14']));
    }

    public function test_a_missed_run_passes_over_earlier_steps_rather_than_sending_them_late(): void
    {
        $this->assertSame(['step' => 'day5', 'passed_over' => ['day0', 'day2']], onboarding_due_step(6, []));
        $this->assertSame(['step' => 'day9', 'passed_over' => ['day5']], onboarding_due_step(9, ['day0', 'day2']));
    }

    public function test_only_confirmed_unsuppressed_rows_in_this_environment_and_window_are_read(): void
    {
        $this->subscriber('due@onboarding.test', 2);
        $this->subscriber('other-env@onboarding.test', 2, ['environment' => $this->otherEnvironment()]);
        $this->subscriber('unsubscribed@onboarding.test', 2, ['status' => 'unsubscribed']);
        $this->subscriber('newsletter@onboarding.test', 2, ['context' => 'newsletter']);
        $this->subscriber('too-old@onboarding.test', ONBOARDING_WINDOW_DAYS + 1);
        $this->subscriber('suppressed@onboarding.test', 2);
        $this->subscriber('suppressed-all@onboarding.test', 2);
        $this->subscriber('stopped@onboarding.test', 2);

        $this->pdo->exec("INSERT INTO email_suppressions (email, context) VALUES ('suppressed@onboarding.test', 'onboarding'), ('suppressed-all@onboarding.test', 'all_marketing')");
        mark_marketing_sent('stopped@onboarding.test', ONBOARDING_STOPPED_CONTEXT);

        $this->assertSame(['due@onboarding.test'], $this->candidateEmails());
    }

    public function test_a_sent_step_is_remembered(): void
    {
        $this->subscriber('sent@onboarding.test', 3);
        mark_marketing_sent('sent@onboarding.test', onboarding_log_context('day0'));
        mark_marketing_sent('sent@onboarding.test', 'newsletter');

        $this->assertSame(['day0'], onboarding_sent_steps($this->pdo, 'Sent@Onboarding.test'));
    }

    public function test_premium_counts_only_in_this_environment_whatever_its_status(): void
    {
        $insert = $this->pdo->prepare(
            "INSERT INTO premium_subscriptions (subscription_id, email, amount, start_date, end_date, status, environment)
             VALUES (?, ?, 15, NOW() - INTERVAL 60 DAY, NOW() - INTERVAL 30 DAY, ?, ?)"
        );
        $insert->execute(['ONB-T-1', 'lapsed@onboarding.test', 'expired', current_environment()]);
        $insert->execute(['ONB-T-2', 'elsewhere@onboarding.test', 'active', $this->otherEnvironment()]);

        $this->assertTrue(onboarding_has_premium($this->pdo, 'lapsed@onboarding.test', current_environment()));
        $this->assertFalse(onboarding_has_premium($this->pdo, 'elsewhere@onboarding.test', current_environment()));
        $this->assertFalse(onboarding_has_premium($this->pdo, 'never@onboarding.test', current_environment()));
    }

    public function test_day_5_is_payroll_only_in_canada_and_the_us(): void
    {
        $this->assertSame('onboarding-day5-payroll', onboarding_email_content('day5', ['country' => 'CA'])['source']);
        $this->assertSame('onboarding-day5-payroll', onboarding_email_content('day5', ['country' => 'us'])['source']);
        $this->assertSame('onboarding-day5-reports', onboarding_email_content('day5', ['country' => 'GB'])['source']);
        $this->assertSame('onboarding-day5-reports', onboarding_email_content('day5', ['country' => null])['source']);
    }

    public function test_day_9_names_a_country_whose_rules_ship_and_explains_own_codes_otherwise(): void
    {
        $this->assertSame('Sales tax in the United States', onboarding_email_content('day9', ['country' => 'US'])['subject']);
        $this->assertSame('Sales tax in Germany', onboarding_email_content('day9', ['country' => 'DE'])['subject']);
        $this->assertSame('Setting up your sales tax', onboarding_email_content('day9', ['country' => 'BR'])['subject']);
        $this->assertSame('Setting up your sales tax', onboarding_email_content('day9', ['country' => 'EU'])['subject']);
        $this->assertSame('Setting up your sales tax', onboarding_email_content('day9', ['country' => ''])['subject']);
    }

    public function test_day_14_lists_the_premium_features_from_plans_json(): void
    {
        $mail = onboarding_build_email('day14', ['id' => 1, 'email' => 'a@onboarding.test', 'country' => 'FR', 'unsubscribe_token' => str_repeat('a', 48)]);
        foreach (get_plan_features()['premium']['features'] as $feature) {
            $this->assertStringContainsString($feature['label'], $mail['text']);
        }
        $this->assertStringNotContainsString('Premium with payroll', $mail['text']);
    }

    public function test_every_email_has_an_unsubscribe_link_and_calm_wording(): void
    {
        $token = str_repeat('b', 48);
        $unsubscribe = subscriber_unsubscribe_url($token);
        foreach (['CA', 'US', 'FR', 'BR', ''] as $country) {
            foreach (array_keys(onboarding_steps()) as $step) {
                $mail = onboarding_build_email($step, ['id' => 1, 'email' => 'a@onboarding.test', 'country' => $country, 'unsubscribe_token' => $token]);
                $this->assertStringContainsString(htmlspecialchars($unsubscribe, ENT_QUOTES, 'UTF-8'), $mail['html'], "$step $country html");
                $this->assertStringContainsString($unsubscribe, $mail['text'], "$step $country text");
                $this->assertStringContainsString('?source=onboarding-' . $step, $mail['text'], "$step $country link");
                $this->assertDoesNotMatchRegularExpression('/\b(bug|crash|error|lost|broken|corrupt)/i', $mail['subject'] . $mail['text'], "$step $country wording");
            }
        }
    }
}
