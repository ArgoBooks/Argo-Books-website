<?php
declare(strict_types=1);

namespace Tests\Unit\Email;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/referral_categories.php';

/**
 * Emails about a free-plan business's documents end with a small grey "Made with Argo Books" link to the
 * home page once MADE_WITH_LINE_ENABLED is on. Until then, and for Premium or an app that names no plan,
 * they end the way they always have.
 */
final class MadeWithLineTest extends TestCase
{
    private const HOME_PAGE_LINK = 'https://argorobots.com/?source=made-with-argo';

    private ?string $previousSetting = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Each test starts switched off whatever the local .env says, since the bootstrap loads it too.
        $this->previousSetting = $_ENV['MADE_WITH_LINE_ENABLED'] ?? null;
        $_ENV['MADE_WITH_LINE_ENABLED'] = 'false';
    }

    protected function tearDown(): void
    {
        if ($this->previousSetting === null) {
            unset($_ENV['MADE_WITH_LINE_ENABLED']);
        } else {
            $_ENV['MADE_WITH_LINE_ENABLED'] = $this->previousSetting;
        }
        parent::tearDown();
    }

    private static function switchOn(bool $on): void
    {
        $_ENV['MADE_WITH_LINE_ENABLED'] = $on ? 'true' : 'false';
    }

    private static function email(bool $madeWithLine): string
    {
        return build_portal_email_html([
            'headerTitle' => 'Wren & Finch Print Studio',
            'greetingName' => 'Priya Raman',
            'introHtml' => 'You have a new invoice.',
            'detailRows' => [['Invoice', 'INV-2026-00142']],
            'closingHtml' => 'Questions go to the studio.',
            'madeWithLine' => $madeWithLine,
        ]);
    }

    public function test_the_line_is_off_unless_switched_on(): void
    {
        $this->assertFalse(made_with_line_enabled());
        $this->assertFalse(made_with_line_for(true));
    }

    public function test_only_a_free_plan_gets_the_line_once_switched_on(): void
    {
        self::switchOn(true);

        $this->assertTrue(made_with_line_for(true));
        $this->assertFalse(made_with_line_for(false));
        $this->assertFalse(made_with_line_for(null));
    }

    public function test_the_plan_is_read_from_the_request_only_when_named(): void
    {
        $this->assertNull(made_with_line_plan_from([]));
        $this->assertNull(made_with_line_plan_from(['freePlan' => null]));
        $this->assertTrue(made_with_line_plan_from(['freePlan' => true]));
        $this->assertFalse(made_with_line_plan_from(['freePlan' => false]));
        $this->assertNull(made_with_line_stored_plan(['free_plan' => null]));
        $this->assertTrue(made_with_line_stored_plan(['free_plan' => 1]));
        $this->assertFalse(made_with_line_stored_plan(['free_plan' => 0]));
    }

    public function test_a_free_plan_email_ends_with_the_line_in_place_of_powered_by(): void
    {
        $html = self::email(madeWithLine: true);

        $this->assertStringContainsString(
            '<a href="' . self::HOME_PAGE_LINK . '" style="color: #9ca3af; text-decoration: none;">Made with Argo Books</a>',
            $html
        );
        $this->assertStringNotContainsString('Powered by', $html);
        $this->assertGreaterThan(strpos($html, 'Questions go to the studio.'), strpos($html, self::HOME_PAGE_LINK));
    }

    public function test_any_other_email_keeps_powered_by(): void
    {
        $html = self::email(madeWithLine: false);

        $this->assertStringContainsString('Powered by <a href="', $html);
        $this->assertStringContainsString('loop-portal-email', $html);
        $this->assertStringNotContainsString('made-with-argo', $html);
    }

    public function test_a_plain_text_email_writes_the_link_out(): void
    {
        $this->assertSame('Made with Argo Books: ' . self::HOME_PAGE_LINK, made_with_line_text());
    }

    public function test_premium_lists_the_benefit_only_once_switched_on(): void
    {
        $features = [
            ['label' => 'Sign in with your fingerprint or face'],
            ['label' => 'No “Made with Argo Books” line', 'setting' => 'MADE_WITH_LINE_ENABLED'],
            ['label' => 'Priority support when you need it'],
        ];

        $this->assertSame(
            ['Sign in with your fingerprint or face', 'Priority support when you need it'],
            array_column(plan_features_switched_on($features), 'label')
        );

        self::switchOn(true);
        $shown = plan_features_switched_on($features);
        $this->assertSame('No “Made with Argo Books” line', $shown[1]['label']);
        $this->assertArrayNotHasKey('setting', $shown[1]);
    }

    public function test_the_benefit_sits_just_above_priority_support(): void
    {
        $labels = array_column(json_decode(file_get_contents(PROJECT_ROOT . '/config/plans.json'), true)['premium']['features'], 'label');

        $this->assertSame(['No “Made with Argo Books” line', 'Priority support when you need it'], array_slice($labels, -2));
    }

    public function test_the_link_counts_as_a_growth_loop_referral(): void
    {
        $this->assertSame('loop', referral_default_category(MADE_WITH_ARGO_SOURCE));
    }
}
