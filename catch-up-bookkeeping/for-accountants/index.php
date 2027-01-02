<?php
// Catch-up bookkeeping worded for a bookkeeper or accountant doing a client's backlog. Same uploader and the same price for each client.

require_once __DIR__ . '/../../track_referral.php';
require_once __DIR__ . '/../lib/page.php';

if (PHP_SAPI !== 'cli') {
    track_page_view('catchup_accountants');
}

cu_render_landing([
    'audience' => 'accountant',
    'canonical' => 'https://argorobots.com/catch-up-bookkeeping/for-accountants/',
    'title' => 'Catch-Up Bookkeeping for Accountants: Shoebox Clients Sorted | Argo Books',
    'description' => 'For bookkeepers and accountants: upload a client\'s statements and receipts and get every transaction categorized, checked against the statement balances and ready in Excel. Free preview, one flat price per client.',
    'crumbs' => ['Home' => '/', 'Catch-up bookkeeping' => '/catch-up-bookkeeping/', 'For accountants' => '/catch-up-bookkeeping/for-accountants/'],
    'eyebrow' => 'Catch-up bookkeeping for client work',
    'headline' => 'Shoebox clients, sorted before you open the file.',
    'lede' => 'A client hands you a year of statements and receipts. Drop the pile in and get <strong>every transaction categorized</strong>, checked against the statement balances and ready in Excel. You review the books instead of typing them.',
    'up_title' => 'Drop in a client\'s files',
    'go' => 'Build the books',
    'note_label' => 'What does this client\'s business do?',
    'note_hint' => 'Landscaping company, two crews, seasonal',
    'sample_title' => 'What you get back for each client',
    'sample_yours' => 'A client\'s books are built from their own files.',
    'steps' => fn(string $price): array => [
        ['Drop in the client\'s pile', 'Bank and card statements as PDFs, photos of receipts, and any CSV or Excel exports, in whatever state they arrive. There is no need to sort them first.'],
        ['Everything is read and sorted', 'Each line is read, checked against the balance printed on its statement and given a category. Overlapping files are merged, receipts are attached to their payments and transfers between accounts are paired.'],
        ['Review, then unlock', "You see the totals and the checks for free. If they hold up, unlock the client's books for {$price}, correct what you disagree with and download the workbook."],
    ],
    'checks_lede' => 'You have to be able to trust the starting point. So every file is checked against itself, and anything that could not be worked out is listed for you.',
    'price_lede' => 'A flat price for each client, however many months they are behind. You see the preview before you pay for any of them.',
    'price_note' => 'One client, up to ' . CU_MAX_FILES . ' files. No subscription and no seat licence.',
    'is_third' => 'A first pass you review and correct, instead of data entry you bill for or absorb.',
    'close_title' => 'Spend the hour on the review, not the typing',
    'close_text' => 'Try it on one client\'s pile. The preview is free, and you decide after you see it.',
    'other_link' => 'Doing your own books? <a href="../">See the page for business owners</a>',
    'faqs' => fn(string $price): array => cu_page_faqs($price, true),
], '../../');
