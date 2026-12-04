<?php
declare(strict_types=1);

namespace Tests\Integration\Portal;

use Tests\Helpers\DatabaseTestCase;

/**
 * Argo Books sends each published invoice's total and what was paid outside the portal,
 * and the portal has to land on what the customer still owes even after a payment is undone.
 */
final class InvoiceBalanceTest extends DatabaseTestCase
{
    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->companyId = $this->seedPortalCompany();
    }

    public function test_an_undone_payment_puts_the_balance_back_and_reopens_the_invoice(): void
    {
        $this->seedPortalInvoice($this->companyId, 'INV-BAL-1', 100.00);

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-1', 100.00, 100.00, null);
        $this->assertSame([0.00, 'paid'], $this->invoice('INV-BAL-1'));

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-1', 100.00, 0.00, null);
        $this->assertSame([100.00, 'sent'], $this->invoice('INV-BAL-1'));
    }

    public function test_a_corrected_overpayment_leaves_the_invoice_paid(): void
    {
        $this->seedPortalInvoice($this->companyId, 'INV-BAL-2', 100.00);

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-2', 100.00, 150.00, null);
        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-2', 100.00, 100.00, null);

        $this->assertSame([0.00, 'paid'], $this->invoice('INV-BAL-2'));
    }

    public function test_payments_taken_through_the_portal_still_count(): void
    {
        $this->seedPortalInvoice($this->companyId, 'INV-BAL-3', 100.00, balanceDue: 60.00, status: 'partial');
        $this->seedPortalPayment('INV-BAL-3', 40.00, 'completed');

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-3', 100.00, 30.00, null);
        $this->assertSame([30.00, 'partial'], $this->invoice('INV-BAL-3'));

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-3', 100.00, 0.00, null);
        $this->assertSame([60.00, 'partial'], $this->invoice('INV-BAL-3'));
    }

    public function test_a_refunded_portal_payment_still_counts_as_paid(): void
    {
        $this->seedPortalInvoice($this->companyId, 'INV-BAL-4', 100.00, balanceDue: 0.00, status: 'paid');
        $this->seedPortalPayment('INV-BAL-4', 100.00, 'refunded');

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-4', 100.00, 0.00, null);

        $this->assertSame([0.00, 'paid'], $this->invoice('INV-BAL-4'));
    }

    public function test_a_cancelled_invoice_stays_cancelled(): void
    {
        $this->seedPortalInvoice($this->companyId, 'INV-BAL-5', 100.00, status: 'cancelled');

        portal_reconcile_invoice_balance($this->pdo, $this->companyId, 'INV-BAL-5', 100.00, 100.00, null);

        $this->assertSame([0.00, 'cancelled'], $this->invoice('INV-BAL-5'));
    }

    private function seedPortalPayment(string $invoiceId, float $amount, string $status): void
    {
        $this->pdo->prepare(
            "INSERT INTO portal_payments
             (company_id, invoice_id, customer_name, amount, processing_fee,
              currency, payment_method, provider_payment_id, provider_transaction_id,
              reference_number, status, payment_environment, created_at)
             VALUES (?, ?, 'Test Customer', ?, 0.00, 'USD', 'stripe', ?, 'ch_bal', ?, ?, 'sandbox', NOW())"
        )->execute([
            $this->companyId, $invoiceId, $amount,
            'pi_bal_' . bin2hex(random_bytes(4)), 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))), $status,
        ]);
    }

    /** @return array{0: float, 1: string} The balance due and status */
    private function invoice(string $invoiceId): array
    {
        $stmt = $this->pdo->prepare('SELECT balance_due, status FROM portal_invoices WHERE company_id = ? AND invoice_id = ?');
        $stmt->execute([$this->companyId, $invoiceId]);
        $row = $stmt->fetch();
        return [(float) $row['balance_due'], $row['status']];
    }
}
