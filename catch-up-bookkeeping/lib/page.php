<?php
// The catch-up bookkeeping landing page. The owner page and the accountant page are the same page with different words, so both render through here.

require_once __DIR__ . '/jobs.php';
require_once __DIR__ . '/books.php';
require_once __DIR__ . '/../../shared/_base.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../partials/faq.php';
require_once __DIR__ . '/../../partials/schema.php';
require_once __DIR__ . '/../../partials/bot-trap.php';

/** Money for the sample shown on the page, such as $138,478. */
function cu_page_money(float $amount): string
{
    return ($amount < 0 ? '-' : '') . '$' . number_format(abs($amount));
}

/** The sample books' real totals, so the picture on the page is what the sample link opens. */
function cu_page_sample(): array
{
    $books = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/sample-books.json'), true);
    // One line of each kind shows the range of what gets sorted.
    $wanted = ['income|Sales', 'expense|Cost of goods', 'expense|Shipping', 'transfer|', 'owner|', 'review|'];
    $picks = array_fill_keys($wanted, null);
    foreach ($books['lines'] as $line) {
        $kind = $line['type'] . '|' . (in_array($line['type'], ['income', 'expense'], true) ? $line['category'] : '');
        if (array_key_exists($kind, $picks) && $picks[$kind] === null && $line['date'] >= '2026-06-10') {
            $picks[$kind] = $line;
        }
    }
    $picks = array_filter($picks);
    return ['summary' => cu_summary($books), 'lines' => array_values($picks)];
}

/**
 * @param array $copy the words that differ between the owner page and the accountant page
 * @param string $root the path from the page back to the site root, such as "../"
 */
function cu_render_landing(array $copy, string $root): void
{
    // A visitor back to add files has the key to their books in the address, so no page they go on to is told it.
    if (isset($_GET['job']) && !headers_sent()) {
        header('Referrer-Policy: no-referrer');
    }
    $price = cu_price_label();
    $sample = cu_page_sample();
    $summary = $sample['summary'];
    $counts = $summary['counts'];
    // The shared header sets $base for its own links, so this page's address prefix has a name of its own.
    $here = INVGEN_BASE . '/catch-up-bookkeeping/';
    $maxMb = (int) (CU_MAX_FILE_BYTES / 1048576);
    $faqs = $copy['faqs']($price);
    $e = fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $topCategory = max(1.0, (float) ($summary['categories'][0]['total'] ?? 1));
    $labels = cu_type_labels();

    $schema = json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Service',
        'name' => 'Argo Books catch-up bookkeeping',
        'serviceType' => 'Catch-up bookkeeping',
        'description' => $copy['description'],
        'url' => $copy['canonical'],
        'provider' => ['@type' => 'Organization', 'name' => 'Argo Books', 'url' => 'https://argorobots.com/'],
        'offers' => ['@type' => 'Offer', 'price' => number_format(cu_price()['amount'], 2, '.', ''), 'priceCurrency' => cu_price()['currency']],
    ], JSON_UNESCAPED_SLASHES);
    ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <meta name="description" content="<?= $e($copy['description']) ?>">

    <meta property="og:title" content="<?= $e($copy['title']) ?>">
    <meta property="og:description" content="<?= $e($copy['description']) ?>">
    <meta property="og:url" content="<?= $e($copy['canonical']) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $e($copy['title']) ?>">
    <meta name="twitter:description" content="<?= $e($copy['description']) ?>">

    <link rel="canonical" href="<?= $e($copy['canonical']) ?>">

    <link rel="shortcut icon" type="image/x-icon" href="<?= $root ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= $e($copy['title']) ?></title>

    <script type="application/ld+json"><?= $schema ?></script>
    <script type="application/ld+json"><?= argo_faq_schema($faqs) ?></script>
    <script type="application/ld+json"><?= argo_breadcrumb_schema($copy['crumbs']) ?></script>

    <?= argo_font_links('dashboard', '    ') ?>

    <script src="<?= $root ?>resources/scripts/main.js"></script>

    <link rel="stylesheet" href="<?= $root ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $root ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $root ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $root ?>resources/styles/faq.css">
    <link rel="stylesheet" href="<?= $root ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $root ?>resources/footer/style.css">
    <link rel="stylesheet" href="<?= $here ?>assets/catchup.css">
</head>

<body class="cu-page">
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main>
        <section class="cu-hero" id="start">
            <div class="cu-hero-grid" aria-hidden="true"></div>
            <div class="cu-hero-inner">
                <div class="cu-hero-copy">
                    <p class="cu-eyebrow"><?= svg_icon('circle-check', 15) ?> <?= $e($copy['eyebrow']) ?></p>
                    <h1 class="cu-headline"><?= $e($copy['headline']) ?></h1>
                    <p class="cu-lede"><?= $copy['lede'] ?></p>
                    <ul class="cu-trust">
                        <li><?= svg_icon('circle-check', 16) ?> Free preview before you pay</li>
                        <li><?= svg_icon('circle-check', 16) ?> No account and no bank login</li>
                        <li><?= svg_icon('circle-check', 16) ?> <?= $e($price) ?>, once<?= $copy['audience'] === 'accountant' ? ' per client' : '' ?></li>
                        <li><?= svg_icon('circle-check', 16) ?> Files deleted once they are read</li>
                    </ul>
                    <p class="cu-hero-sample">Want to look first? <a href="<?= $here ?>books/?sample=1">Open a finished sample</a></p>
                </div>

                <div class="cu-up" id="cuUp"
                     data-api="<?= $here ?>api/"
                     data-books="<?= $here ?>books/"
                     data-audience="<?= $e($copy['audience']) ?>"
                     data-max-files="<?= CU_MAX_FILES ?>"
                     data-max-bytes="<?= CU_MAX_FILE_BYTES ?>">
                    <h2 class="cu-up-title"><?= $e($copy['up_title']) ?></h2>

                    <input type="file" id="cuPick" multiple hidden
                           accept=".pdf,.csv,.xlsx,.txt,.jpg,.jpeg,.png,.webp,.heic,application/pdf,image/*,text/csv">
                    <label class="cu-drop" id="cuDrop" for="cuPick" tabindex="0">
                        <span class="cu-drop-icon"><?= svg_icon('document-upload', 24) ?></span>
                        <span class="cu-drop-title">Drop your files here</span>
                        <span class="cu-drop-sub">Up to <?= CU_MAX_FILES ?> files, <?= $maxMb ?> MB each. Any order.</span>
                        <span class="cu-drop-pick">or choose files</span>
                    </label>

                    <ul class="cu-kinds" id="cuKinds">
                        <li><?= svg_icon('bank', 18) ?> Bank and card statements (PDF)</li>
                        <li><?= svg_icon('camera', 18) ?> Photos of receipts</li>
                        <li><?= svg_icon('table', 18) ?> CSV and Excel exports</li>
                    </ul>

                    <ul class="cu-files" id="cuFiles" hidden aria-live="polite"></ul>

                    <label class="cu-note-label" for="cuNote"><?= $e($copy['note_label']) ?> <span>(optional, helps sort things right)</span></label>
                    <input class="cu-input" type="text" id="cuNote" maxlength="300" placeholder="<?= $e($copy['note_hint']) ?>" autocomplete="off">
                    <?php bot_trap_field(); ?>

                    <div class="cu-up-error" id="cuError" role="alert" hidden></div>

                    <button type="button" class="cu-btn cu-btn-primary cu-btn-lg cu-btn-block cu-up-go" id="cuGo" disabled>
                        <span id="cuGoText"><?= $e($copy['go']) ?></span>
                        <?= svg_icon('arrow-right', 18) ?>
                    </button>
                    <p class="cu-up-tally" id="cuTally">Add at least one bank statement or bank export to start.</p>

                    <p class="cu-up-foot">
                        <?= svg_icon('lock', 15) ?>
                        <span>Your files are read once and deleted straight away. What is read from them is stored encrypted and removed after <?= CU_PREVIEW_DAYS ?> days, unless you unlock the books.</span>
                    </p>
                </div>
            </div>
        </section>

        <section class="cu-section">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2><?= $e($copy['sample_title']) ?></h2>
                    <p>This is a sample: one year of a small coffee roaster, built from <?= $counts['statements'] ?> statements and <?= $counts['receipt_files'] ?> receipts. <?= $e($copy['sample_yours']) ?></p>
                </div>

                <div class="cu-frame">
                    <div class="cu-frame-bar"><span class="cu-frame-dots"><i></i><i></i><i></i></span> Your books, January to December 2026</div>
                    <div class="cu-frame-body">
                        <div class="cu-stats">
                            <div class="cu-stat is-in">
                                <div class="cu-stat-label"><i class="cu-stat-dot"></i> Money in</div>
                                <div class="cu-stat-value"><?= cu_page_money($summary['income']) ?></div>
                                <div class="cu-stat-sub">Sales and other income</div>
                            </div>
                            <div class="cu-stat is-out">
                                <div class="cu-stat-label"><i class="cu-stat-dot"></i> Money out</div>
                                <div class="cu-stat-value"><?= cu_page_money($summary['expenses']) ?></div>
                                <div class="cu-stat-sub">Business expenses</div>
                            </div>
                            <div class="cu-stat is-profit">
                                <div class="cu-stat-label"><i class="cu-stat-dot"></i> Profit</div>
                                <div class="cu-stat-value"><?= cu_page_money($summary['profit']) ?></div>
                                <div class="cu-stat-sub">What the business kept</div>
                            </div>
                        </div>

                        <ul class="cu-checks">
                            <li class="cu-check"><?= svg_icon('circle-check', 18) ?><div><b><?= $counts['balanced'] ?> of <?= $counts['statements'] ?> statements add up</b><span>Checked against their printed balances</span></div></li>
                            <li class="cu-check"><?= svg_icon('circle-check', 18) ?><div><b><?= $counts['receipts_matched'] ?> of <?= $counts['receipt_files'] ?> receipts matched</b><span>The other <?= $counts['receipts_unmatched'] ?> are kept as cash purchases</span></div></li>
                            <li class="cu-check"><?= svg_icon('circle-check', 18) ?><div><b><?= $summary['other_count']['transfer'] ?> transfers set aside</b><span>Not counted as income or spending</span></div></li>
                            <li class="cu-check is-warn"><?= svg_icon('alert-circle', 18) ?><div><b><?= $counts['review'] + $counts['unsure'] ?> lines need a look</b><span>Flagged for you, never hidden</span></div></li>
                        </ul>

                        <div class="cu-grid-2">
                            <div class="cu-panel">
                                <div class="cu-panel-head">
                                    <h3 class="cu-panel-title">Where the money went</h3>
                                    <span class="cu-panel-meta"><?= count($summary['categories']) ?> categories</span>
                                </div>
                                <div class="cu-bars">
                                    <?php foreach (array_slice($summary['categories'], 0, 9) as $category): ?>
                                    <div class="cu-bar-row">
                                        <span class="cu-bar-name"><?= $e($category['name']) ?></span>
                                        <span class="cu-bar-track"><i class="cu-bar" style="width: <?= max(2, round($category['total'] / $topCategory * 100)) ?>%"></i></span>
                                        <span class="cu-bar-val"><?= cu_page_money($category['total']) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="cu-panel">
                                <div class="cu-panel-head">
                                    <h3 class="cu-panel-title">Every line, sorted</h3>
                                    <span class="cu-panel-meta"><?= number_format($counts['lines']) ?> transactions</span>
                                </div>
                                <div class="cu-table-wrap">
                                    <table class="cu-table cu-table-compact">
                                        <tbody>
                                            <?php foreach ($sample['lines'] as $line):
                                                $chip = $line['type'] === 'income' ? 'is-income' : ($line['type'] === 'expense' ? '' : ($line['type'] === 'review' ? 'is-review' : 'is-neutral'));
                                                $name = in_array($line['type'], ['income', 'expense'], true) ? $line['category'] : $labels[$line['type']]; ?>
                                            <tr>
                                                <td class="cu-desc"><b><?= $e($line['payee'] !== '' ? $line['payee'] : $labels[$line['type']]) ?></b><span><?= $e($line['desc']) ?></span></td>
                                                <td><span class="cu-chip <?= $chip ?>"><?= $e($name) ?></span></td>
                                                <td class="cu-num <?= $line['amount'] > 0 ? 'is-in' : '' ?>"><?= ($line['amount'] > 0 ? '+' : '-') . '$' . number_format(abs($line['amount']), 2) ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <p class="cu-frame-foot"><a class="cu-link" href="<?= $here ?>books/?sample=1">Open the full sample</a>, with every transaction and the files you can download.</p>
            </div>
        </section>

        <section class="cu-section cu-section-white">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2>How it works</h2>
                </div>
                <ol class="cu-steps">
                    <?php foreach ($copy['steps']($price) as [$title, $text]): ?>
                    <li class="cu-step"><h3><?= $e($title) ?></h3><p><?= $e($text) ?></p></li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </section>

        <section class="cu-section">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2>Checked, not guessed</h2>
                    <p><?= $e($copy['checks_lede']) ?></p>
                </div>
                <div class="cu-cards">
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('bank', 26) ?></span>
                        <h3>Every statement is added up</h3>
                        <p>The lines read from a statement are added together and compared with the closing balance printed on it. You see which statements add up, and which are off and by how much.</p>
                    </div>
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('refresh', 26) ?></span>
                        <h3>Transfers are not income</h3>
                        <p>Money moved between your own accounts, and payments to a credit card, are matched up and kept out of the profit, so nothing is counted twice.</p>
                    </div>
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('receipt', 26) ?></span>
                        <h3>Receipts go with their payment</h3>
                        <p>A receipt is matched to the bank or card line that paid for it. A cash receipt with no bank line is kept as an expense of its own.</p>
                    </div>
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('alert-circle', 26) ?></span>
                        <h3>Unsure lines are flagged</h3>
                        <p>A cheque or a cash withdrawal with no name on it cannot be sorted from a statement alone. Those are listed under Needs a look for you to sort, never guessed and hidden.</p>
                    </div>
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('shield-check', 26) ?></span>
                        <h3>Private by default</h3>
                        <p>Files are deleted as soon as they are read. What is read from them is stored encrypted and deleted after <?= CU_PREVIEW_DAYS ?> days, or <?= CU_PAID_DAYS ?> days once the books are unlocked.</p>
                    </div>
                    <div class="cu-card">
                        <span class="cu-card-icon"><?= svg_icon('key', 26) ?></span>
                        <h3>No bank login</h3>
                        <p>You never connect a bank account or hand over a password. You upload the files you choose, and those are all we see.</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="cu-section cu-section-white" id="price">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2>One flat price</h2>
                    <p><?= $e($copy['price_lede']) ?></p>
                </div>
                <div class="cu-price-grid">
                    <div class="cu-price-card">
                        <div class="cu-price"><?= $e(strtok($price, ' ')) ?><small><?= $e(cu_price()['currency']) ?>, once</small></div>
                        <p><?= $e($copy['price_note']) ?></p>
                        <a href="#start" class="cu-btn cu-btn-primary cu-btn-lg">
                            <span>Start with a free preview</span>
                            <?= svg_icon('arrow-right', 18) ?>
                        </a>
                    </div>
                    <div class="cu-card">
                        <ul class="cu-ticks">
                            <li><?= svg_icon('circle-check', 18) ?><span><b>Free first.</b> Income, expenses, profit, the month by month chart and the first transactions cost nothing.</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><b>Every transaction, sorted.</b> Search them, filter them and change any category yourself.</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><b>An Excel workbook.</b> A summary, month by month, by category, every transaction, and the lines that need a look.</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><b>A file that opens in Argo Books.</b> Carry on from there in the free desktop app, if you want to keep the books up to date.</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><b>Add files later.</b> Forgot a statement? Add it and the books are rebuilt at no extra cost.</span></li>
                            <li><?= svg_icon('circle-check', 18) ?><span><b>Money back.</b> If the books are no use to you, email us within <?= CU_REFUND_DAYS ?> days for a refund.</span></li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="cu-section">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2>What this is, and what it is not</h2>
                </div>
                <div class="cu-limits">
                    <div class="cu-card">
                        <h3><?= svg_icon('circle-check', 22) ?> What it is</h3>
                        <ul>
                            <li>A sorted, checked record of the money that moved through the accounts.</li>
                            <li>Income, expenses and profit, by month and by category.</li>
                            <li><?= $e($copy['is_third']) ?></li>
                        </ul>
                    </div>
                    <div class="cu-card">
                        <h3><?= svg_icon('x-circle', 22) ?> What it is not</h3>
                        <ul>
                            <li>Tax advice or a tax return. An accountant still decides what is deductible and files it.</li>
                            <li>Adjustments such as depreciation, inventory counts or mileage. Those are not on a bank statement.</li>
                            <li>Right about everything. It reads what is printed, and a line like "Cheque 104" does not say what it was for. Those lines are flagged.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="cu-section cu-section-white cu-faq faq">
            <div class="cu-container">
                <div class="cu-section-head">
                    <h2>Questions</h2>
                </div>
                <?= argo_faq_grid($faqs) ?>
            </div>
        </section>

        <section class="cu-close">
            <div class="cu-container">
                <h2><?= $e($copy['close_title']) ?></h2>
                <p><?= $e($copy['close_text']) ?></p>
                <div class="cu-close-actions">
                    <a href="#start" class="cu-btn cu-btn-primary cu-btn-lg"><span><?= $e($copy['go']) ?></span><?= svg_icon('arrow-right', 18) ?></a>
                    <a href="<?= $here ?>books/?sample=1" class="cu-btn cu-btn-ghost cu-btn-lg">Open a finished sample</a>
                </div>
                <?php if (!empty($copy['other_link'])): ?>
                <p class="cu-close-fine"><?= $copy['other_link'] ?></p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script src="<?= $here ?>assets/upload.js" defer></script>
</body>

</html>
    <?php
}

/** The questions both pages answer, with the few words that change between them. */
function cu_page_faqs(string $price, bool $accountant): array
{
    $who = $accountant ? "your client's" : 'your';
    $days = CU_REFUND_DAYS;
    $faqs = [
        ['q' => 'What files can I upload?', 'a' => 'Bank and credit card statements as PDFs, including scanned ones. Photos or PDFs of receipts and bills. CSV and Excel files exported from a bank, or a spreadsheet of sales or expenses. One set of books takes up to ' . CU_MAX_FILES . ' files of ' . (int) (CU_MAX_FILE_BYTES / 1048576) . ' MB each.'],
        ['q' => 'What do I see before I pay?', 'a' => 'The total income, expenses and profit, a month by month chart, the three biggest expense categories, the checks run on every statement, and the first ' . CU_PREVIEW_ROWS . ' transactions. The full list, the rest of the categories and the downloads unlock when you pay.'],
        ['q' => 'How accurate is it?', 'a' => 'Amounts and dates are read from the documents, and each statement is added up and compared with the closing balance printed on it, so a misread line shows up as a statement that does not add up. Categories are a judgment call, which is why you can change any of them, and why lines that could not be told apart are listed under Needs a look. Have an accountant look the books over before anything is filed.'],
        ['q' => 'Is ' . $who . ' financial data safe?', 'a' => 'Files are deleted from our server as soon as they are read. They are read by a paid AI service that does not train on your data. What is read from them is stored encrypted. A preview is deleted after ' . CU_PREVIEW_DAYS . ' days, and unlocked books after ' . CU_PAID_DAYS . ' days. We never ask for a bank login.'],
        ['q' => 'Which banks does it work with?', 'a' => 'Any bank. A statement is read the way a person would read it, so there is no list of supported banks. The books are kept in the currency of the statements. It has been built and tested with statements in English.'],
        ['q' => 'Do I need Argo Books to use this?', 'a' => 'No. The books download as an ordinary Excel file and a CSV file that open anywhere. If you want to keep the books up to date from here on, there is also a file that opens in Argo Books, our free desktop accounting app.'],
        ['q' => 'How long does it take?', 'a' => 'Most files are read in under a minute, a few at a time. A year of statements for two accounts usually takes a few minutes.'],
        ['q' => 'What if I forgot a file?', 'a' => 'Add it. Open your books link, choose Add files, and the books are rebuilt with the new file. Lines that were already sorted keep their sorting, and there is no extra charge.'],
        ['q' => 'Can I get a refund?', 'a' => "Yes. If the finished books are no use to you, email contact@argorobots.com within {$days} days of paying and we will refund you."],
        ['q' => 'Is this tax advice?', 'a' => 'No. This organises the records. It does not decide what is deductible or prepare a tax return.' . ($accountant ? '' : ' Take the finished books to your accountant or tax preparer.')],
    ];
    if ($accountant) {
        array_splice($faqs, 2, 0, [[
            'q' => 'How does the price work for a practice?',
            'a' => "It is {$price} for each set of books, which is one client and up to " . CU_MAX_FILES . ' files. There is no subscription and no seat licence. You see the preview for every client before you decide to pay for any of them.',
        ]]);
    }
    return $faqs;
}
