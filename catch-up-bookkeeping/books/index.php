<?php
// The page a visitor's books live on: a free preview, the unlocked books after payment, or the sample. The page is filled in by assets/books.js.

require_once __DIR__ . '/../lib/jobs.php';
require_once __DIR__ . '/../../shared/_base.php';
require_once __DIR__ . '/../../resources/icons.php';
require_once __DIR__ . '/../../partials/fonts.php';
require_once __DIR__ . '/../../partials/bot-trap.php';
require_once __DIR__ . '/../../shared/currencies.php';

if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../../statistics.php';
    track_page_view('catchup_books');
}

// The address holds the key to someone's books, so it is kept out of search engines, caches and the referrer sent to other sites.
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$here = INVGEN_BASE . '/catch-up-bookkeeping/';
$price = cu_price_label();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">

    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">
    <title>Your books | Argo Books</title>

    <?= argo_font_links('dashboard', '    ') ?>

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/link.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
    <link rel="stylesheet" href="<?= $here ?>assets/catchup.css">
</head>

<body class="cu-page">
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main id="cuApp" data-api="<?= $here ?>api/" data-home="<?= $here ?>" data-price="<?= htmlspecialchars($price) ?>" data-preview-rows="<?= CU_PREVIEW_ROWS ?>">
        <section class="cu-top">
            <div class="cu-hero-grid" aria-hidden="true"></div>
            <div class="cu-container cu-top-inner">
                <div>
                    <h1 id="cuTitle">Your books</h1>
                    <p class="cu-top-sub" id="cuSub">Opening your books...</p>
                </div>
                <div class="cu-top-actions">
                    <span class="cu-pill" id="cuPill" hidden></span>
                    <a class="cu-btn cu-btn-ghost cu-btn-sm" id="cuAdd" href="<?= $here ?>" hidden><?= svg_icon('document-plus', 16) ?> Add files</a>
                </div>
            </div>
        </section>

        <section class="cu-body">
            <div class="cu-container">
                <div class="cu-wait" id="cuWait" hidden>
                    <h2>Building your books</h2>
                    <p id="cuWaitText">Sorting every transaction into a category. This usually takes under a minute.</p>
                    <div class="cu-progress" role="progressbar" aria-label="Building your books" aria-valuemin="0" aria-valuemax="100"><i id="cuBar"></i></div>
                    <ul class="cu-wait-steps">
                        <li id="cuStep1"><?= svg_icon('circle-check', 18) ?> Files read and checked against their balances</li>
                        <li id="cuStep2"><?= svg_icon('circle-check', 18) ?> Overlaps removed, receipts and transfers matched</li>
                        <li id="cuStep3"><?= svg_icon('circle-check', 18) ?> Every transaction sorted into a category</li>
                    </ul>
                </div>

                <div class="cu-wait" id="cuMissing" hidden>
                    <h2 id="cuMissingTitle">These books could not be found</h2>
                    <p id="cuMissingText">The link may be wrong, or the books may have expired and been deleted.</p>
                    <a class="cu-btn cu-btn-primary" id="cuMissingLink" href="<?= $here ?>">Start a new set of books</a>
                </div>

                <div class="cu-stack" id="cuBooks" hidden>
                    <div class="cu-banner" id="cuBanner" hidden></div>

                    <div class="cu-currency" id="cuCurrency" hidden>
                        <label for="cuCurrencyPick" id="cuCurrencyText"></label>
                        <select class="cu-pick cu-currency-pick" id="cuCurrencyPick"><?= argo_currency_options() ?></select>
                    </div>

                    <div class="cu-stats">
                        <div class="cu-stat is-in">
                            <div class="cu-stat-label"><i class="cu-stat-dot"></i> Money in</div>
                            <div class="cu-stat-value" id="cuIn"></div>
                            <div class="cu-stat-sub">Sales and other income</div>
                        </div>
                        <div class="cu-stat is-out">
                            <div class="cu-stat-label"><i class="cu-stat-dot"></i> Money out</div>
                            <div class="cu-stat-value" id="cuOut"></div>
                            <div class="cu-stat-sub">Business expenses</div>
                        </div>
                        <div class="cu-stat is-profit">
                            <div class="cu-stat-label"><i class="cu-stat-dot"></i> <span id="cuProfitLabel">Profit</span></div>
                            <div class="cu-stat-value" id="cuProfit"></div>
                            <div class="cu-stat-sub">Money in, less money out</div>
                        </div>
                    </div>

                    <ul class="cu-checks" id="cuChecks"></ul>

                    <div class="cu-grid-2">
                        <div class="cu-panel cu-panel-chart">
                            <div class="cu-panel-head">
                                <h2>Month by month</h2>
                                <span class="cu-legend"><span class="is-in"><i></i>Money in</span><span class="is-out"><i></i>Money out</span></span>
                            </div>
                            <div id="cuChart"></div>
                        </div>
                        <div class="cu-panel">
                            <div class="cu-panel-head">
                                <h2>Where the money went</h2>
                                <span class="cu-panel-meta cu-one-line" id="cuCatsMeta"></span>
                            </div>
                            <div class="cu-bars" id="cuCats"></div>
                        </div>
                    </div>

                    <div class="cu-panel">
                        <div class="cu-panel-head">
                            <h2>Left out of profit</h2>
                            <span class="cu-panel-meta">Money that moved, but was not earned or spent by the business</span>
                        </div>
                        <div class="cu-aside" id="cuAside"></div>
                    </div>

                    <div class="cu-unlock" id="cuUnlock" hidden>
                        <div>
                            <h2>Unlock the full books</h2>
                            <ul class="cu-unlock-list">
                                <li><?= svg_icon('circle-check', 18) ?> <span>Every transaction, sorted, with search and filters. Change any category yourself.</span></li>
                                <li><?= svg_icon('circle-check', 18) ?> <span>The full breakdown of where the money went.</span></li>
                                <li><?= svg_icon('circle-check', 18) ?> <span>An Excel workbook to send to your accountant, and a file that opens in Argo Books.</span></li>
                                <li><?= svg_icon('circle-check', 18) ?> <span>Add files later at no extra cost. Kept for <?= CU_PAID_DAYS ?> days.</span></li>
                            </ul>
                        </div>
                        <div class="cu-unlock-buy">
                            <div class="cu-price"><?= htmlspecialchars(strtok($price, ' ')) ?><small><?= htmlspecialchars(cu_price()['currency']) ?></small></div>
                            <p class="cu-price-note">One time. Not a subscription.</p>
                            <button type="button" class="cu-btn cu-btn-primary cu-btn-lg cu-btn-block" data-unlock><?= svg_icon('lock', 18) ?> <span>Unlock my books</span></button>
                            <p class="cu-unlock-fine">Secure payment by Stripe, shown in your own currency. Money back within <?= CU_REFUND_DAYS ?> days if the books are no use to you.</p>
                        </div>
                    </div>

                    <div class="cu-downloads" id="cuDownloads" hidden>
                        <a class="cu-download" data-kind="books" href="#">
                            <span class="cu-download-top"><?= svg_icon('table', 24) ?><?= svg_icon('download', 18) ?></span>
                            <b>Excel workbook</b>
                            <span>For your accountant: a summary, month by month, by category, every transaction, and the lines that need a look.</span>
                        </a>
                        <a class="cu-download" data-kind="argo" href="#">
                            <span class="cu-download-top"><?= svg_icon('book-open', 24) ?><?= svg_icon('download', 18) ?></span>
                            <b>File for Argo Books</b>
                            <span>Opens in the free Argo Books app. Create a new company there, then import this file to carry on from here.</span>
                        </a>
                        <a class="cu-download" data-kind="csv" href="#">
                            <span class="cu-download-top"><?= svg_icon('document-lines', 24) ?><?= svg_icon('download', 18) ?></span>
                            <b>CSV file</b>
                            <span>Every transaction in one plain file, for any other software or spreadsheet.</span>
                        </a>
                    </div>

                    <div class="cu-panel">
                        <div class="cu-panel-head">
                            <h2>Transactions</h2>
                            <label class="cu-panel-meta" id="cuAllWrap" hidden><input type="checkbox" id="cuAll" checked> Changing a category changes every line worded the same</label>
                        </div>
                        <div class="cu-toolbar">
                            <div class="cu-tabs" id="cuTabs" role="tablist"></div>
                            <input class="cu-input cu-search" type="search" id="cuSearch" placeholder="Search transactions" aria-label="Search transactions" hidden>
                        </div>
                        <div class="cu-table-wrap">
                            <table class="cu-table cu-table-full">
                                <thead>
                                    <tr><th>Date</th><th>Description</th><th class="cu-acct">Account</th><th>Category</th><th class="cu-num">Amount</th></tr>
                                </thead>
                                <tbody id="cuRows"></tbody>
                            </table>
                        </div>
                        <div class="cu-locked" id="cuLocked" hidden>
                            <div class="cu-locked-rows" aria-hidden="true">
                                <?php for ($i = 0; $i < 7; $i++): ?><div class="cu-locked-row"><i></i><i></i><i></i><i></i></div><?php endfor; ?>
                            </div>
                            <div class="cu-locked-over">
                                <p id="cuLockedText"></p>
                                <button type="button" class="cu-btn cu-btn-primary" data-unlock><?= svg_icon('lock', 16) ?> <span>Unlock for <?= htmlspecialchars($price) ?></span></button>
                            </div>
                        </div>
                        <div class="cu-more" id="cuMore" hidden><button type="button" class="cu-btn cu-btn-light cu-btn-sm" id="cuMoreBtn">Show more</button></div>
                    </div>

                    <div class="cu-keep" id="cuKeep" hidden>
                        <p><b>Keep this link.</b> <span id="cuKeepText"></span></p>
                        <form id="cuKeepForm" novalidate>
                            <input class="cu-input" type="email" id="cuEmail" placeholder="you@example.com" aria-label="Your email address" autocomplete="email" required>
                            <?php bot_trap_field(); ?>
                            <button type="submit" class="cu-btn cu-btn-light cu-btn-sm"><?= svg_icon('mail', 16) ?> Email me the link</button>
                        </form>
                    </div>

                    <details class="cu-panel" id="cuFilesWrap">
                        <summary><span class="cu-panel-title">The files these books were built from</span><?= svg_icon('chevron-down', 18) ?></summary>
                        <ul class="cu-filelist" id="cuFilesList"></ul>
                    </details>

                    <p class="cu-fine">Prepared from the files that were uploaded. This is a record of your transactions, not tax advice. Have your accountant check it before you file.</p>
                </div>
            </div>
        </section>
    </main>

    <div class="cu-toast" id="cuToast" role="status" hidden></div>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script src="<?= $here ?>assets/books.js" defer></script>
</body>

</html>
