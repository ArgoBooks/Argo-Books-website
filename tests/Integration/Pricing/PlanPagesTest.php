<?php
declare(strict_types=1);

namespace Tests\Integration\Pricing;

use PHPUnit\Framework\TestCase;
use Tests\Helpers\LocalApiServer;

final class PlanPagesTest extends TestCase
{
    use LocalApiServer;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        self::$baseUrl = self::startApiServer(__DIR__ . '/pages-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopApiServer();
    }

    private function page(string $path): string
    {
        $html = @file_get_contents(self::$baseUrl . $path);
        $this->assertIsString($html, "could not load $path");
        return $html;
    }

    private function assertThreePlans(string $html): void
    {
        $this->assertSame(3, substr_count($html, 'class="pcard '));
        $this->assertStringContainsString('Premium with payroll', strip_tags($html));
        $this->assertStringContainsString('data-plan="premium_payroll"', $html);
        $this->assertStringContainsString('Save up to $60', $html);
        $this->assertStringContainsString('data-cycle="monthly">30</span>', $html);
        $this->assertStringContainsString('id="premium-payroll"', $html);
    }

    public function test_pricing_page_shows_three_plans(): void
    {
        $this->assertThreePlans($this->page('/pricing/'));
    }

    public function test_premium_card_no_longer_lists_payroll(): void
    {
        $html = $this->page('/pricing/');
        $start = strpos($html, 'class="pcard pcard-premium"');
        $end = strpos($html, 'class="pcard pcard-payroll"');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $premiumCard = substr($html, $start, $end - $start);
        $this->assertStringContainsString('Unlimited invoices', $premiumCard);
        $this->assertStringNotContainsString('Run payroll', $premiumCard);
        $this->assertStringContainsString('Run payroll', substr($html, $end));
    }

    public function test_home_page_shows_three_plans(): void
    {
        $this->assertThreePlans($this->page('/'));
    }

    public function test_pricing_faq_explains_both_plans(): void
    {
        $html = $this->page('/pricing/');
        $this->assertStringContainsString('What is the difference between Premium and Premium with payroll?', $html);
        $this->assertStringContainsString('What does Premium include?', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        $schema = json_decode($match[1] ?? '', true);
        $this->assertIsArray($schema, 'the FAQ schema is not valid JSON');
        $byQuestion = [];
        foreach ($schema['mainEntity'] as $question) {
            $byQuestion[$question['name']] = $question['acceptedAnswer']['text'];
        }
        $this->assertStringNotContainsStringIgnoringCase('payroll', $byQuestion['What does Premium include?'] ?? '');
        $difference = $byQuestion['What is the difference between Premium and Premium with payroll?'] ?? '';
        $this->assertStringContainsString('no per-employee fees', $difference);
        $this->assertStringContainsString('$15', $difference);
        $this->assertStringContainsString('$30', $difference);
    }
}
