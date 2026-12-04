<?php
/**
 * Brings a published invoice's balance in step with the totals Argo Books sends.
 */

/** Works the balance out from scratch, so a payment that is undone or corrected in Argo Books moves it back. */
function portal_reconcile_invoice_balance(PDO $pdo, int $companyId, string $invoiceId, float $totalAmount, float $externalPaid, ?string $dueDate): void
{
    // Refunded payments still count, since returning a customer's money doesn't make them owe it again.
    $pdo->prepare(
        'UPDATE portal_invoices
         SET balance_due = GREATEST(0, ? - ? - (
                 SELECT COALESCE(SUM(GREATEST(0, amount - processing_fee)), 0)
                 FROM portal_payments
                 WHERE company_id = ? AND invoice_id = ? AND amount > 0 AND status IN ("completed", "refunded")
             )),
             status = CASE
                 WHEN status = "cancelled" THEN status
                 WHEN balance_due <= 0 THEN "paid"
                 WHEN balance_due < ? THEN "partial"
                 WHEN status IN ("paid", "partial") THEN "sent"
                 ELSE status
             END,
             external_paid = ?,
             total_amount = ?,
             due_date = COALESCE(?, due_date),
             updated_at = NOW()
         WHERE company_id = ? AND invoice_id = ?'
    )->execute([
        $totalAmount, $externalPaid, $companyId, $invoiceId,
        $totalAmount,
        $externalPaid,
        $totalAmount,
        $dueDate,
        $companyId, $invoiceId,
    ]);
}
