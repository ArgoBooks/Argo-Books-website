<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

/** A phone's send or reminder carries its op id as the email key, so a desktop that retries after a lost answer never emails the customer twice. */
final class InvoiceEmailOnceTest extends DatabaseTestCase
{
    private int $companyId;
    private int $sends = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->companyId = $this->seedPortalCompany();
        $this->sends = 0;
    }

    public function test_without_a_key_every_request_sends(): void
    {
        $this->assertSame(['emailSent' => true, 'repeat' => false], $this->send(null));
        $this->assertSame(['emailSent' => true, 'repeat' => false], $this->send(null));
        $this->assertSame(2, $this->sends);
    }

    public function test_a_repeated_key_returns_the_first_result_and_sends_nothing(): void
    {
        $this->assertSame(['emailSent' => true, 'repeat' => false], $this->send('op-1'));
        $this->assertSame(['emailSent' => true, 'repeat' => true], $this->send('op-1'));
        $this->assertSame(1, $this->sends);

        $this->assertSame(['emailSent' => false, 'repeat' => false], $this->send('op-2', false));
        $this->assertSame(['emailSent' => false, 'repeat' => true], $this->send('op-2', true));
        $this->assertSame(2, $this->sends);
    }

    public function test_a_send_that_throws_is_recorded_as_not_sent(): void
    {
        $result = portal_send_invoice_email_once($this->pdo, $this->companyId, 'INV-1', 'op-1', function (): bool {
            throw new \RuntimeException('smtp down');
        });
        $this->assertSame(['emailSent' => false, 'repeat' => false], $result);
        $this->assertSame(['emailSent' => false, 'repeat' => true], $this->send('op-1'));
        $this->assertSame(0, $this->sends);
    }

    public function test_a_send_still_in_progress_asks_for_a_retry(): void
    {
        $this->seedSend('op-1', null, 'NOW()');
        $this->assertSame(['emailSent' => null, 'repeat' => true], $this->send('op-1'));
        $this->assertSame(0, $this->sends);
    }

    public function test_a_send_that_never_finished_counts_as_sent(): void
    {
        $this->seedSend('op-1', null, 'NOW() - INTERVAL 11 MINUTE');
        $this->assertSame(['emailSent' => true, 'repeat' => true], $this->send('op-1'));
        $this->assertSame(0, $this->sends);
    }

    public function test_a_key_older_than_30_days_sends_again(): void
    {
        $this->seedSend('op-1', 1, 'NOW() - INTERVAL 31 DAY');
        $this->assertSame(['emailSent' => true, 'repeat' => false], $this->send('op-1'));
        $this->assertSame(1, $this->sends);
    }

    public function test_keys_belong_to_one_company(): void
    {
        $this->send('op-1');
        $other = $this->seedPortalCompany('Other Co');
        $result = portal_send_invoice_email_once($this->pdo, $other, 'INV-1', 'op-1', fn (): bool => ++$this->sends > 0);
        $this->assertSame(['emailSent' => true, 'repeat' => false], $result);
        $this->assertSame(2, $this->sends);
    }

    /** @return array{emailSent: ?bool, repeat: bool} */
    private function send(?string $key, bool $succeeds = true): array
    {
        return portal_send_invoice_email_once($this->pdo, $this->companyId, 'INV-1', $key, function () use ($succeeds): bool {
            $this->sends++;
            return $succeeds;
        });
    }

    private function seedSend(string $key, ?int $sent, string $createdAt): void
    {
        $this->pdo->prepare(
            "INSERT INTO portal_email_sends (environment, company_id, send_key, invoice_id, email_sent, created_at) VALUES ('sandbox', ?, ?, 'INV-1', ?, $createdAt)"
        )->execute([$this->companyId, $key, $sent]);
    }
}
