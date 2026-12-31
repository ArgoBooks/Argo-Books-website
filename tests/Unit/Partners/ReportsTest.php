<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/partners/lib/reports.php';

/** What a partner sees in its reports: each claim's key state, the month CSV and PDF, the all months file and the monthly email. */
final class ReportsTest extends TestCase
{
    private function partner(array $overrides = []): array
    {
        return $overrides + [
            'id' => 4,
            'slug' => 'pba',
            'name' => 'Prairie Bookkeepers & Accountants',
            'report_name' => 'Dana Smith',
            'launched_at' => '2027-01-15 09:00:00',
            'created_at' => '2027-01-02 09:00:00',
        ];
    }

    private function claim(array $overrides = []): array
    {
        return $overrides + [
            'created_at' => '2027-05-04 13:00:00',
            'email' => 'member@example.com',
            'free_year_status' => 'key_sent',
            'free_year_ends_at' => null,
            'redeemed_at' => null,
            'key_ends_at' => null,
            'number_enc' => null,
        ];
    }

    private function monthRow(array $overrides = []): array
    {
        return $overrides + ['month' => '2027-05', 'label' => 'May 2027', 'finished' => true, 'visits' => 1312, 'claimed' => 41, 'installed' => 30, 'paying' => 2];
    }

    public function testAKeyNotEnteredYetHasNoEndDate(): void
    {
        $row = partner_claim_display($this->claim(), 'A100');

        $this->assertSame('Key sent', $row['label']);
        $this->assertSame('A100', $row['number']);
        $this->assertNull($row['ends']);
        $this->assertSame('Starts when the key is entered', $row['ends_text']);
    }

    public function testAnEnteredKeyEndsWithItsYear(): void
    {
        $row = partner_claim_display($this->claim(['redeemed_at' => '2027-05-05 10:00:00', 'key_ends_at' => '2028-05-05 10:00:00']), 'A100');

        $this->assertSame('In use', $row['label']);
        $this->assertSame('green', $row['pill']);
        $this->assertSame('5 May 2028', $row['ends_text']);
    }

    public function testAMemberWhoAlreadyPaysReadsTheSameAsAKeyInUse(): void
    {
        $credit = partner_claim_display($this->claim(['free_year_status' => 'credit_applied', 'free_year_ends_at' => '2028-06-01 00:00:00']), 'A100');
        $pending = partner_claim_display($this->claim(['free_year_status' => 'credit_pending']), 'A100');

        $this->assertSame('In use', $credit['label']);
        $this->assertSame('1 June 2028', $credit['ends_text']);
        $this->assertSame('Being set up', $pending['label']);
        $this->assertNull($pending['ends']);
    }

    public function testAClaimRowNeverCarriesTheMembersEmail(): void
    {
        $row = partner_claim_display($this->claim(), 'A100');

        $this->assertStringNotContainsString('member@example.com', implode('|', array_map('strval', $row)));
    }

    public function testOnlyFinishedMonthsSinceLaunchHaveAReport(): void
    {
        $partner = $this->partner(['launched_at' => date('Y-m-15 09:00:00', strtotime('first day of -3 months'))]);

        $this->assertTrue(partner_report_month_valid($partner, date('Y-m', strtotime('first day of last month'))));
        $this->assertTrue(partner_report_month_valid($partner, date('Y-m', strtotime('first day of -3 months'))));
        $this->assertFalse(partner_report_month_valid($partner, date('Y-m')));
        $this->assertFalse(partner_report_month_valid($partner, date('Y-m', strtotime('first day of -4 months'))));
        $this->assertFalse(partner_report_month_valid($partner, '2027-13'));
        $this->assertFalse(partner_report_month_valid($partner, 'all'));
    }

    public function testAReportIsNamedByThePartnerAndTheMonth(): void
    {
        $this->assertSame('pba-argo-books-2027-05.csv', partner_report_filename($this->partner(), '2027-05', 'csv'));
        $this->assertSame('pba-argo-books-all-months.pdf', partner_report_filename($this->partner(), 'all', 'pdf'));
    }

    public function testTheClaimedShareIsShownOnlyWithAList(): void
    {
        $this->assertSame('64 of 1,240 (5.2%)', partner_claimed_text(64, 1240));
        $this->assertSame('1,064', partner_claimed_text(1064, 0));
    }

    public function testTheMonthCsvHasTheFiguresAndThenTheClaims(): void
    {
        $claims = [
            partner_claim_display($this->claim(['redeemed_at' => '2027-05-05 10:00:00', 'key_ends_at' => '2028-05-05 10:00:00']), 'A100'),
            partner_claim_display($this->claim(['created_at' => '2027-05-02 08:00:00']), '=SUM(A1)'),
        ];

        $lines = explode("\n", trim(partner_month_report_csv($this->monthRow(), $claims)));

        $this->assertSame('Month,Visits,Claimed,Installed,"New paying"', $lines[0]);
        $this->assertSame('"May 2027",1312,41,30,2', $lines[1]);
        $this->assertSame('', $lines[2]);
        $this->assertSame('"Claimed on","Membership number",Key,"Free year ends"', $lines[3]);
        $this->assertSame('2027-05-04,A100,"In use",2028-05-05', $lines[4]);
        $this->assertSame('2027-05-02,\'=SUM(A1),"Key sent","Starts when the key is entered"', $lines[5]);
    }

    public function testTheAllMonthsCsvRunsOldestFirstWithTheTotal(): void
    {
        $rows = [
            $this->monthRow(['month' => '2027-06', 'label' => 'June 2027', 'finished' => false, 'visits' => 10, 'claimed' => 1, 'installed' => 1, 'paying' => 0]),
            $this->monthRow(),
        ];

        $lines = explode("\n", trim(partner_all_months_csv($this->partner(), $rows)));

        $this->assertSame('"May 2027",1312,41,30,2', $lines[1]);
        $this->assertSame('"June 2027 (so far)",10,1,1,0', $lines[2]);
        $this->assertSame('"Since 15 January 2027",1322,42,31,2', $lines[3]);
    }

    public function testTotalsAddEachFigure(): void
    {
        $totals = partner_month_totals([$this->monthRow(), $this->monthRow(['visits' => '8', 'claimed' => 1, 'installed' => 0, 'paying' => 1])]);

        $this->assertSame(['visits' => 1320, 'claimed' => 42, 'installed' => 30, 'paying' => 3], $totals);
    }

    public function testTheReportsArePdfFiles(): void
    {
        $partner = $this->partner();
        $claims = [partner_claim_display($this->claim(), 'A100')];

        $month = partner_month_report_pdf($partner, $this->monthRow(), partner_month_totals([$this->monthRow()]), 1240, $claims);
        $empty = partner_month_report_pdf($partner, $this->monthRow(), partner_month_totals([$this->monthRow()]), 0, []);
        $all = partner_all_months_pdf($partner, [$this->monthRow()]);

        foreach ([$month, $empty, $all] as $pdf) {
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertStringContainsString('%%EOF', substr($pdf, -32));
        }
    }

    public function testTheMonthlyEmailGreetsTheContactAndShowsTheFigures(): void
    {
        [$subject, $html] = partner_report_email($this->partner(), $this->monthRow(), ['visits' => 4210, 'claimed' => 64, 'installed' => 51, 'paying' => 3], 1240, 'pba-argo-books-2027-05.csv');

        $this->assertSame('Your Argo Books member report for May 2027', $subject);
        $this->assertStringContainsString('Hello Dana,', $html);
        $this->assertStringContainsString('in May.', $html);
        $this->assertStringContainsString('1,312', $html);
        $this->assertStringContainsString('64 of 1,240 (5.2%)', $html);
        $this->assertStringContainsString('Attached: pba-argo-books-2027-05.csv', $html);
        $this->assertStringContainsString('Prairie Bookkeepers &amp; Accountants', $html);
        $this->assertStringContainsString('partners/dashboard/', $html);
    }

    public function testTheMonthlyEmailWorksWithoutAContactName(): void
    {
        [, $html] = partner_report_email($this->partner(['report_name' => '']), $this->monthRow(), partner_month_totals([$this->monthRow()]), 0, 'x.csv');

        $this->assertStringContainsString('<p>Hello,</p>', $html);
    }

    public function testTheLastSentLineNamesTheDayAndTheMonth(): void
    {
        $this->assertSame('Not sent yet', partner_report_send_text(null));
        $this->assertSame('1 June 2027, for May', partner_report_send_text(['sent_at' => '2027-06-01 08:20:00', 'report_month' => '2027-05-01']));
    }
}
