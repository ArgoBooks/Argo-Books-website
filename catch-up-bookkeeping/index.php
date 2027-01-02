<?php
// Catch-up bookkeeping for a business owner: upload a pile of statements and receipts, get finished books back.

require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/lib/page.php';

if (PHP_SAPI !== 'cli') {
    track_page_view('catchup');
}

cu_render_landing([
    'audience' => 'owner',
    'canonical' => 'https://argorobots.com/catch-up-bookkeeping/',
    'title' => 'Catch-Up Bookkeeping: Finished Books From Your Statements | Argo Books',
    'description' => 'Behind on your books? Upload your bank statements, receipts and spreadsheets and get back finished books: every transaction sorted, with income, expenses and profit added up. Free preview, one flat price.',
    'crumbs' => ['Home' => '/', 'Catch-up bookkeeping' => '/catch-up-bookkeeping/'],
    'eyebrow' => 'Catch-up bookkeeping',
    'headline' => 'Behind on your books? Get the whole year done in minutes.',
    'lede' => 'Drop in your bank statements, receipts and spreadsheets. You get back <strong>finished books</strong>: every transaction sorted into categories, with your income, expenses and profit added up. See your numbers free, and pay only if you want the full books.',
    'up_title' => 'Drop in everything you have',
    'go' => 'Build my books',
    'note_label' => 'What does your business do?',
    'note_hint' => 'Online candle shop, plus a few wholesale orders',
    'sample_title' => 'This is what comes back',
    'sample_yours' => 'Yours is built from your own files.',
    'steps' => fn(string $price): array => [
        ['Drop in the pile', 'Bank and card statements as PDFs, photos of receipts, and any CSV or Excel exports. There is no need to sort them or put them in order.'],
        ['Everything is read and sorted', 'Each line is read, checked against the balance printed on its statement and sorted into a category. Files that overlap are merged, and receipts are attached to the payments they belong to.'],
        ['Check it, then unlock', "You see your income, expenses and profit for free. If the numbers look right, unlock the full books for {$price} and download them for your accountant."],
    ],
    'checks_lede' => 'A wrong number in your books is worse than a missing one. So every file is checked against itself, and anything that could not be worked out is shown to you.',
    'price_lede' => 'Catch-up bookkeeping is usually charged by the month of backlog. This is one price for the whole pile.',
    'price_note' => 'One set of books, up to ' . CU_MAX_FILES . ' files. Not a subscription, and nothing to cancel.',
    'is_third' => 'A starting point your accountant can review, instead of a shoebox they have to type up.',
    'close_title' => 'The pile is not getting smaller',
    'close_text' => 'Drop it in, see your numbers for free, and decide after that.',
    'other_link' => 'Bookkeeper or accountant? <a href="for-accountants/">See the page for client work</a>',
    'faqs' => fn(string $price): array => cu_page_faqs($price, false),
], '../');
