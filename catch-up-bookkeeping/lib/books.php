<?php
// Builds one set of books from every file: removes overlaps, attaches receipts, pairs transfers, sorts each line into a category and totals it.

require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/../../profit-analyzer/lib/import/categorize.php';

const CU_SORT_BATCH = 50;
const CU_SORT_BATCHES_PER_STEP = 4;
const CU_SORT_TRIES = 4;
const CU_TYPES = ['income', 'expense', 'transfer', 'owner', 'tax', 'loan', 'review'];
const CU_INCOME_CATEGORIES = ['Sales', 'Interest', 'Other income'];
const CU_GUESS_CURRENCY = 'USD';
const CU_DOLLAR_CURRENCIES = ['USD', 'CAD', 'AUD', 'NZD', 'SGD', 'HKD', 'MXN'];

/** What each kind of line is called on the page and in the workbook. */
function cu_type_labels(): array
{
    return [
        'income' => 'Income',
        'expense' => 'Expense',
        'transfer' => 'Transfer',
        'owner' => 'Owner money',
        'tax' => 'Tax payment',
        'loan' => 'Loan',
        'review' => 'Needs a look',
    ];
}

/** The category a line of a type falls under when it has none of its own, which is every type but income and expense. */
function cu_default_category(string $type): string
{
    return match ($type) {
        'income' => 'Sales',
        'expense' => 'Other',
        'transfer' => 'Between your accounts',
        'owner' => 'Owner money',
        'tax' => 'Tax payments',
        'loan' => 'Loans',
        default => 'Needs a look',
    };
}

const CU_OTHER_ACCOUNT_MESSAGE = 'This file is for a different account from the books you paid for, so it was not added. Start a new set of books for it, or email contact@argorobots.com if it is the same account.';

/** Words of a label that name a period or the file rather than the account, as in a download called chequing-march-2026 or export (1). */
const CU_LABEL_PERIOD_WORDS = '/^(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec|january|february|march|april|june|july|august|september|october|november|december'
    . '|statement|statements|estatement|export|exported|transactions|activity|history|download|csv|\d{1,2}|199\d|20[0-3]\d|(19|20)\d{4}|(19|20)\d{6})$/';

/** Wording a bank prints on money moved between two accounts. An e-transfer is left out, since it usually goes to someone else. */
const CU_TRANSFER_WORDS = '/(?<!\be[- ])\b(transfer|tfr|xfer|trf)\b|\b(to|from) (savings|chequing|checking)\b/i';

/** What identifies an account in its label: the label itself in plain lowercase words, and the last digits of its number when the label shows them. */
function cu_account_marks(string $label): array
{
    $words = preg_split('/[^a-z0-9]+/', strtolower($label), -1, PREG_SPLIT_NO_EMPTY);
    $plain = implode(' ', array_filter($words, fn(string $word): bool => !preg_match(CU_LABEL_PERIOD_WORDS, $word)));
    $marks = $plain === '' ? [] : ['label:' . $plain];
    preg_match_all('/(?<!\d)\d{3,5}(?!\d)/', $label, $m);
    // A year in a label, as in a file named for March 2026, is not the end of an account number.
    foreach (array_reverse($m[0]) as $digits) {
        if (!preg_match('/^(199\d|20[0-3]\d)$/', $digits)) {
            $marks[] = 'digits:' . $digits;
            break;
        }
    }
    return $marks;
}

/** Whether an account label names one of the paid accounts, by the same label or the same last digits. */
function cu_same_account(string $label, array $paidLabels): bool
{
    $mine = cu_account_marks($label);
    foreach ($paidLabels as $paid) {
        if (array_intersect($mine, cu_account_marks((string) $paid)) !== []) {
            return true;
        }
    }
    return false;
}

/** @return list<string> the accounts a payment covered, from the job's paid files */
function cu_paid_accounts(array $files): array
{
    $accounts = [];
    foreach ($files as $file) {
        if ((int) ($file['paid_for'] ?? 0) === 1 && $file['status'] === 'done' && $file['kind'] !== 'receipt') {
            $accounts[] = (string) ($file['detail']['account'] ?? '');
        }
    }
    return $accounts;
}

/** Whether a file read into paid books would add an account the payment did not cover. Receipts have no account and are always welcome. */
function cu_is_other_account(array $result, array $paidAccounts): bool
{
    return $result['status'] === 'done' && $result['kind'] !== 'receipt' && !cu_same_account((string) ($result['account'] ?? ''), $paidAccounts);
}

/** @return array{files: list<array>, refused: list<int>} the files, with any the payment did not cover that add a new account marked skipped, since one payment is one set of books */
function cu_refuse_other_accounts(array $files): array
{
    $paid = cu_paid_accounts($files);
    $refused = [];
    foreach ($files as &$file) {
        if ((int) ($file['paid_for'] ?? 0) === 0 && cu_is_other_account(['status' => $file['status'], 'kind' => $file['kind']] + $file['detail'], $paid)) {
            $file['status'] = 'skipped';
            $file['message'] = CU_OTHER_ACCOUNT_MESSAGE;
            $file['detail'] = ['status' => 'skipped', 'message' => CU_OTHER_ACCOUNT_MESSAGE, 'lines' => []] + $file['detail'];
            $refused[] = (int) $file['id'];
        }
    }
    unset($file);
    return ['files' => $files, 'refused' => $refused];
}

/**
 * Puts every file's transactions into one list and does the checks that need no model.
 *
 * @param list<array> $files rows of catchup_files with their detail unpacked
 */
function cu_merge_files(array $files, string $business, array $earlier = [], ?string $chosenCurrency = null): array
{
    $lines = [];
    $receipts = [];
    $summaries = [];
    $currencies = [];
    foreach ($files as $index => $file) {
        $detail = $file['detail'];
        $summaries[$index] = [
            'name' => $file['name'],
            'kind' => $file['kind'],
            'status' => $file['status'],
            'account' => $detail['account'] ?? '',
            'check' => $detail['check']['status'] ?? 'unchecked',
            'gap' => $detail['check']['gap'] ?? null,
            'message' => $detail['message'] ?? '',
            'lines' => 0,
            'duplicates' => 0,
        ];
        if ($file['status'] !== 'done') {
            continue;
        }
        $currency = !empty($detail['currency']) ? (string) $detail['currency'] : null;
        if ($file['kind'] === 'receipt' && is_array($detail['receipt'] ?? null)) {
            // A receipt that shows only a $ could be in any dollar, so a dollar currency named for it is not taken as a second currency.
            $receipts[] = $detail['receipt'] + ['file' => $index, 'cur' => in_array($currency, CU_DOLLAR_CURRENCIES, true) ? null : $currency];
            continue;
        }
        // A receipt's currency is often the model's guess from a bare $, so only statements and sheets decide the currency of the books.
        if ($currency !== null) {
            $currencies[$currency] = ($currencies[$currency] ?? 0) + count($detail['lines'] ?? []);
        }
        foreach ($detail['lines'] ?? [] as $line) {
            $preset = $file['kind'] === 'sheet' && ($line['amount'] > 0 || ($line['category'] ?? '') !== '');
            // A sheet can name its own categories, and one outside the list is swapped for the nearest listed one and left for a check.
            $listed = !$preset || $line['amount'] > 0 || in_array($line['category'] ?? '', pa_expense_categories(), true);
            $lines[] = [
                'date' => $line['date'],
                'desc' => $line['desc'],
                'amount' => (float) $line['amount'],
                'file' => $index,
                'account' => $detail['account'] ?? '',
                'kind' => $file['kind'] === 'sheet' ? 'sheet' : 'bank',
                'card' => (bool) ($detail['credit_card'] ?? false),
                'type' => $preset ? ($line['amount'] > 0 ? 'income' : 'expense') : '',
                'category' => $preset ? ($line['amount'] > 0 ? 'Sales' : ($listed ? $line['category'] : pa_categorize_heuristic($line['desc']))) : '',
                'payee' => (string) ($line['payee'] ?? ''),
                'sure' => $preset && $listed,
                'flags' => [],
                'cur' => $currency,
            ];
        }
    }

    $lines = cu_drop_overlaps($lines, $summaries);
    $receipts = cu_dedupe_receipts($receipts);
    foreach ($receipts['repeats'] as $index) {
        $summaries[$index]['repeat'] = true;
        $summaries[$index]['message'] = 'This receipt is also in another file, so it was counted once.';
    }
    $lines = cu_match_receipts($lines, $receipts['kept']);
    $lines = cu_keep_hand_edits($lines, $earlier);
    $lines = cu_pair_transfers($lines);
    $lines = cu_keep_earlier_sorting($lines, $earlier);
    usort($lines, fn($a, $b) => [$a['date'], $a['file']] <=> [$b['date'], $b['file']]);
    foreach ($lines as $id => &$line) {
        $line['id'] = $id + 1;
        $summaries[$line['file']]['lines']++;
    }
    unset($line);

    $currency = cu_pick_currency($currencies, $chosenCurrency);
    $books = [
        'version' => 1,
        'currency' => $currency['currency'],
        'currency_source' => $currency['source'],
        'business' => $business,
        'files' => array_values($summaries),
        'lines' => $lines,
        'rules' => [],
        'todo' => [],
        'sorted' => false,
    ];
    $books['todo'] = cu_unsorted_groups($books['lines']);
    return $books;
}

/** @return array{currency: string, source: string} the books' currency: the owner's pick, else the one most lines in $found (currency => lines) are in, else a guess the page offers to change */
function cu_pick_currency(array $found, ?string $chosen): array
{
    if ($chosen !== null && $chosen !== '') {
        return ['currency' => $chosen, 'source' => 'chosen'];
    }
    if ($found === []) {
        return ['currency' => CU_GUESS_CURRENCY, 'source' => 'guess'];
    }
    arsort($found);
    return ['currency' => (string) array_key_first($found), 'source' => 'found'];
}

/** Whether a line was printed in a currency other than the books', which is never added to their totals as if it were the same money. */
function cu_is_foreign(array $line, string $currency): bool
{
    return ($line['cur'] ?? null) !== null && $line['cur'] !== $currency;
}

/** Whether two lines can be the same money, which they cannot when both currencies are known and differ. */
function cu_could_be_same_money(array $a, array $b): bool
{
    return ($a['cur'] ?? null) === null || ($b['cur'] ?? null) === null || $a['cur'] === $b['cur'];
}

/** What identifies one line across rebuilds of the same books. */
function cu_line_key(array $line): string
{
    return $line['date'] . '|' . $line['amount'] . '|' . $line['account'] . '|' . $line['desc'];
}

/** A line the owner changed by hand keeps that change through a rebuild, over a sheet's own category and before transfers are paired. */
function cu_keep_hand_edits(array $lines, array $earlier): array
{
    $edited = [];
    foreach ($earlier as $line) {
        if (!empty($line['edited'])) {
            $edited[cu_line_key($line)] = $line;
        }
    }
    if ($edited === []) {
        return $lines;
    }
    foreach ($lines as &$line) {
        $old = $edited[cu_line_key($line)] ?? null;
        if ($old !== null) {
            $line['type'] = $old['type'];
            $line['category'] = $old['category'];
            $line['payee'] = $line['payee'] !== '' ? $line['payee'] : $old['payee'];
            $line['sure'] = $old['sure'];
            $line['edited'] = true;
        }
    }
    unset($line);
    return $lines;
}

/** When files are added to finished books, lines that were already sorted keep their sorting. */
function cu_keep_earlier_sorting(array $lines, array $earlier): array
{
    $known = [];
    foreach ($earlier as $line) {
        // Lines sorted by keywords while the model was out of reach, and lines whose sorting came from a transfer pairing, are decided again on a rebuild.
        if ($line['type'] !== '' && array_intersect($line['flags'] ?? [], ['guessed', 'paired', 'maybe_transfer']) === []) {
            $known[cu_line_key($line)] = $line;
        }
    }
    foreach ($lines as &$line) {
        $old = $known[cu_line_key($line)] ?? null;
        if ($line['type'] === '' && $old !== null) {
            $line['type'] = $old['type'];
            $line['category'] = $old['category'];
            $line['payee'] = $line['payee'] !== '' ? $line['payee'] : $old['payee'];
            $line['sure'] = $old['sure'] && !in_array('maybe_transfer', $line['flags'], true);
        }
    }
    unset($line);
    return $lines;
}

/** Two files that list the same account over the same days share almost every date and amount, so the later file's copies are dropped. */
function cu_drop_overlaps(array $lines, array &$summaries): array
{
    $byFile = [];
    foreach ($lines as $i => $line) {
        $byFile[$line['file']][] = $i;
    }
    $drop = [];
    $files = array_keys($byFile);
    foreach ($files as $a) {
        foreach ($files as $b) {
            if ($b <= $a) {
                continue;
            }
            $datesA = array_map(fn($i) => $lines[$i]['date'], $byFile[$a]);
            $datesB = array_map(fn($i) => $lines[$i]['date'], $byFile[$b]);
            $from = max(min($datesA), min($datesB));
            $to = min(max($datesA), max($datesB));
            if ($from > $to) {
                continue;
            }
            $pool = [];
            $inA = 0;
            foreach ($byFile[$a] as $i) {
                if (!isset($drop[$i]) && $lines[$i]['date'] >= $from && $lines[$i]['date'] <= $to) {
                    $pool[$lines[$i]['date'] . '|' . number_format($lines[$i]['amount'], 2, '.', '')][] = $i;
                    $inA++;
                }
            }
            $matched = [];
            $inB = 0;
            foreach ($byFile[$b] as $i) {
                if ($lines[$i]['date'] < $from || $lines[$i]['date'] > $to) {
                    continue;
                }
                $inB++;
                $key = $lines[$i]['date'] . '|' . number_format($lines[$i]['amount'], 2, '.', '');
                if (!empty($pool[$key])) {
                    array_pop($pool[$key]);
                    $matched[] = $i;
                }
            }
            // A handful of shared amounts is coincidence, while nearly all of them means one account listed twice.
            if (count($matched) >= 3 && count($matched) >= 0.8 * min($inA, $inB)) {
                foreach ($matched as $i) {
                    $drop[$i] = true;
                }
                $summaries[$b]['duplicates'] += count($matched);
            }
        }
    }
    return array_values(array_filter($lines, fn($i) => !isset($drop[$i]), ARRAY_FILTER_USE_KEY));
}

/** Whether a bank description names the supplier on a receipt, going by any longer word they share. */
function cu_names_supplier(string $desc, string $supplier): bool
{
    foreach (preg_split('/[^a-z0-9]+/', strtolower($supplier)) as $word) {
        if (strlen($word) >= 4 && str_contains(strtolower($desc), $word)) {
            return true;
        }
    }
    return false;
}

/** @return array{kept: list<array>, repeats: list<int>} the receipts with a second photo of the same one left out, going by supplier, date and total, and the files of those left out */
function cu_dedupe_receipts(array $receipts): array
{
    $kept = [];
    $repeats = [];
    foreach ($receipts as $receipt) {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $receipt['supplier']))) . '|' . $receipt['date'] . '|' . number_format((float) $receipt['total'], 2, '.', '');
        if (isset($kept[$key])) {
            $repeats[] = $receipt['file'];
            continue;
        }
        $kept[$key] = $receipt;
    }
    return ['kept' => array_values($kept), 'repeats' => $repeats];
}

/** Attaches each receipt to the bank line that paid it. A cash receipt with no bank line is a purchase of its own, and any other is set aside for a look. */
function cu_match_receipts(array $lines, array $receipts): array
{
    foreach ($receipts as $receipt) {
        $best = null;
        $bestScore = PHP_INT_MAX;
        // Cash leaves no line on a statement, so a cash receipt is never paired with one that happens to be for the same amount.
        $candidates = ($receipt['method'] ?? '') === 'Cash' ? [] : $lines;
        foreach ($candidates as $i => $line) {
            if (isset($line['receipt']) || abs($line['amount'] + $receipt['total']) > 0.011) {
                continue;
            }
            $days = (int) round((strtotime($line['date']) - strtotime($receipt['date'])) / 86400);
            // A card charge posts on the day of the purchase or within the few days after it, and a line naming the supplier beats a nearer one that does not.
            $score = abs($days) + (cu_names_supplier($line['desc'], $receipt['supplier']) ? 0 : 10);
            if ($days >= -1 && $days <= 5 && $score < $bestScore) {
                $best = $i;
                $bestScore = $score;
            }
        }
        $info = ['supplier' => $receipt['supplier'], 'tax' => $receipt['tax'], 'summary' => $receipt['summary'], 'method' => $receipt['method'] ?? ''];
        if ($best !== null) {
            $lines[$best]['receipt'] = $info;
            $lines[$best]['payee'] = $lines[$best]['payee'] !== '' ? $lines[$best]['payee'] : $receipt['supplier'];
            continue;
        }
        // A card receipt or a bill with no bank line may be paid later or from an account that was not uploaded, so counting it could count the cost twice.
        $cash = ($receipt['method'] ?? '') === 'Cash';
        $lines[] = [
            'date' => $receipt['date'],
            'desc' => trim($receipt['supplier'] . ($receipt['summary'] !== '' ? ': ' . $receipt['summary'] : '')),
            'amount' => -$receipt['total'],
            'file' => $receipt['file'],
            'account' => 'Receipts',
            'kind' => 'receipt',
            'card' => false,
            'type' => $cash ? '' : 'review',
            'category' => $cash ? '' : cu_default_category('review'),
            'payee' => $receipt['supplier'],
            'sure' => false,
            'flags' => $cash ? ['no_bank_line'] : ['no_bank_line', 'not_cash'],
            'receipt' => $info,
            'cur' => $receipt['cur'] ?? null,
        ];
    }
    return $lines;
}

/** Whether two lines are in one account: the same file, labels naming the same account, or files of the same kind of account where one ends before the other starts, as monthly downloads do. $spans holds each file's first and last date. */
function cu_one_account(array $a, array $b, array $spans): bool
{
    $marksA = cu_account_marks($a['account']);
    $marksB = cu_account_marks($b['account']);
    if ($a['file'] === $b['file'] || array_intersect($marksA, $marksB) !== []) {
        return true;
    }
    // Different last digits of an account number are two accounts, whatever their dates.
    $digits = fn(array $marks): bool => preg_grep('/^digits:/', $marks) !== [];
    if ($digits($marksA) && $digits($marksB)) {
        return false;
    }
    [$fromA, $toA] = $spans[$a['file']];
    [$fromB, $toB] = $spans[$b['file']];
    return $a['card'] === $b['card'] && ($toA < $fromB || $toB < $fromA);
}

/** Whether both sides of a possible transfer say money moved between accounts, as a transfer or as a payment that lands on a card. */
function cu_says_transfer(array $out, array $in): bool
{
    $paid = preg_match('/\bpayment\b/i', $in['desc']) === 1 && ($in['card'] || preg_match('/payment.{0,14}(thank|received)/i', $in['desc']) === 1);
    return (preg_match(CU_TRANSFER_WORDS, $out['desc']) === 1 || preg_match('/\bpayment\b/i', $out['desc']) === 1)
        && (preg_match(CU_TRANSFER_WORDS, $in['desc']) === 1 || $paid);
}

/** Money that leaves one uploaded account and lands in another within a few days is a transfer when both sides say so, and a pair that only shares an amount stays in the books, marked for the owner to confirm. */
function cu_pair_transfers(array $lines): array
{
    $ins = [];
    $spans = [];
    foreach ($lines as $i => $line) {
        if ($line['kind'] !== 'bank') {
            continue;
        }
        $span = $spans[$line['file']] ?? [$line['date'], $line['date']];
        $spans[$line['file']] = [min($span[0], $line['date']), max($span[1], $line['date'])];
        if ($line['amount'] >= 10) {
            $ins[number_format($line['amount'], 2, '.', '')][] = $i;
        }
    }
    $taken = [];
    // Pairs the wording vouches for are made first, so a match on amount alone never takes a line that has a real other side.
    foreach ([true, false] as $vouched) {
        foreach ($lines as $i => $line) {
            if ($line['kind'] !== 'bank' || $line['amount'] > -10 || $line['type'] !== '' || isset($taken[$i])) {
                continue;
            }
            $best = null;
            $bestGap = PHP_INT_MAX;
            foreach ($ins[number_format(-$line['amount'], 2, '.', '')] ?? [] as $j) {
                $other = $lines[$j];
                if (isset($taken[$j]) || $other['type'] !== '' || cu_one_account($line, $other, $spans) || !cu_could_be_same_money($other, $line)
                    || ($vouched && !cu_says_transfer($line, $other))) {
                    continue;
                }
                $days = abs((int) round((strtotime($other['date']) - strtotime($line['date'])) / 86400));
                if ($days <= 3 && $days < $bestGap) {
                    $best = $j;
                    $bestGap = $days;
                }
            }
            if ($best === null) {
                continue;
            }
            $taken[$i] = $taken[$best] = true;
            foreach ([$i, $best] as $k) {
                if ($vouched) {
                    $lines[$k]['type'] = 'transfer';
                    $lines[$k]['category'] = cu_default_category('transfer');
                    $lines[$k]['sure'] = true;
                    $lines[$k]['flags'][] = 'paired';
                } else {
                    $lines[$k]['flags'][] = 'maybe_transfer';
                }
            }
        }
    }
    return $lines;
}

/** Bank descriptions repeat with different store numbers and dates, so lines are sorted once per distinct wording. */
function cu_group_key(array $line): string
{
    $text = isset($line['receipt']) && $line['kind'] === 'receipt' ? 'RECEIPT ' . $line['desc'] : $line['desc'];
    $text = strtoupper($text);
    $text = preg_replace('/\b\d{4}[\/-]\d{2}[\/-]\d{2}\b|\d{2}[\/-]\d{2}([\/-]\d{2,4})?/', ' ', $text);
    // Letters and digits that keep swapping are an order code, as in AMZN MKTP US*2K4RT1AB0, and differ on every line.
    $text = preg_replace_callback('/[#*]?\b[A-Z0-9]{6,}\b/', fn(array $m): string => preg_match_all('/(?<=\d)(?=[A-Z])|(?<=[A-Z])(?=\d)/', $m[0]) >= 3 ? ' ' : $m[0], $text);
    $text = preg_replace('/[#*]?\d{3,}/', ' ', $text);
    $text = trim(preg_replace('/\s+/', ' ', $text));
    return ($line['amount'] > 0 ? 'in' : 'out') . '|' . ($text === '' ? '(NO DESCRIPTION)' : $text);
}

/** @return list<array{key: string, desc: string, dir: string, amount: float, count: int}> one entry per wording still to be sorted */
function cu_unsorted_groups(array $lines): array
{
    $groups = [];
    foreach ($lines as $line) {
        if ($line['type'] !== '') {
            continue;
        }
        $key = cu_group_key($line);
        $groups[$key] ??= ['key' => $key, 'desc' => $line['desc'], 'dir' => $line['amount'] > 0 ? 'in' : 'out', 'amounts' => [], 'count' => 0,
            'receipt' => $line['receipt']['summary'] ?? ''];
        $groups[$key]['amounts'][] = abs($line['amount']);
        $groups[$key]['count']++;
    }
    $out = [];
    foreach ($groups as $group) {
        sort($group['amounts']);
        $group['amount'] = $group['amounts'][intdiv(count($group['amounts']), 2)];
        unset($group['amounts']);
        $out[] = $group;
    }
    // The wordings seen most often are sorted first, so a job cut short still has most of its lines done.
    usort($out, fn($a, $b) => $b['count'] <=> $a['count']);
    return $out;
}

function cu_sort_prompt(array $groups, string $business, string $currency): array
{
    $expense = '"' . implode('", "', pa_expense_categories()) . '"';
    $income = '"' . implode('", "', CU_INCOME_CATEGORIES) . '"';
    $about = $business === '' ? 'not described' : str_replace(["\n", "\r"], ' ', $business);
    $rows = '';
    foreach ($groups as $n => $group) {
        $note = $group['receipt'] !== '' ? ' (receipt: ' . $group['receipt'] . ')' : '';
        $rows .= ($n + 1) . ' | ' . $group['dir'] . ' | ' . number_format($group['amount'], 2, '.', '') . ' | ' . $group['count'] . ' | '
            . str_replace(["\n", "\r", '|'], ' ', $group['desc']) . $note . "\n";
    }

    $system = 'You are a careful bookkeeper sorting the bank and card transactions of a small business into its books. Respond with JSON only.';
    $user = <<<PROMPT
The business: {$about}.
Currency: {$currency}.

Sort each transaction below. For each one decide:

"type", one of:
- "income": money the business earned, such as customer payments, sales deposits, interest, and payouts from Stripe, Square, PayPal, Shopify, Etsy or Amazon.
- "expense": something the business paid for.
- "transfer": money moved between the owner's own accounts, and payments made to a credit card. Not a cost.
- "owner": money the owner put in or took out, and spending that is clearly personal.
- "tax": payments to or refunds from a tax authority, such as income tax, sales tax and payroll remittances.
- "loan": loan money received and loan repayments.
- "review": the description does not say enough to tell.

"category":
- for "expense", exactly one of: {$expense}
- for "income", one of: {$income}
- for every other type, an empty string

"payee": the plain name of the other party, with bank codes, store numbers and cities removed, such as "Amazon" for "AMZN Mktp CA*2K4RT1". Empty when the description names nobody.

"sure": false when this is your best guess and a person should check it, otherwise true.

Rules:
- "dir" says which way the money moved: "out" left the account and "in" came into it.
- Money in that reverses a purchase, such as a refund, is type "expense" with the category of the purchase.
- An "out" is an expense unless it is clearly one of the other types. Prefer a real category over "Other".
- Cheques, e-transfers and cash withdrawals that name nobody are "review".

Transactions, as: number | dir | typical amount | times it appears | description
{$rows}
Return: { "items": [ { "n": 1, "type": "expense", "category": "Supplies", "payee": "Staples", "sure": true } ] }
PROMPT;
    return ['system' => $system, 'user' => $user];
}

/** Sorts the next few batches of wordings and returns the books, with "sorted" true once none are left and "wait" the seconds to pause before the next step. */
function cu_sort_step(array $books): array
{
    $batches = array_chunk(array_splice($books['todo'], 0, CU_SORT_BATCH * CU_SORT_BATCHES_PER_STEP), CU_SORT_BATCH);
    $books['wait'] = 0;
    if ($batches !== []) {
        $chats = array_map(fn($batch) => cu_sort_prompt($batch, $books['business'], $books['currency']), $batches);
        $answers = cu_ai_chat_many($chats);
        foreach ($batches as $b => $batch) {
            $answer = cu_ai_json($answers[$b] ?? null);
            // A call that fails is usually the model being busy for a moment, so its wordings are asked again a few times before keywords sort them.
            if ($answer === null) {
                foreach ($batch as $group) {
                    $group['tries'] = ($group['tries'] ?? 0) + 1;
                    if ($group['tries'] < CU_SORT_TRIES) {
                        $books['todo'][] = $group;
                        $books['wait'] = max($books['wait'], min(30, 5 * 3 ** ($group['tries'] - 1)));
                    } else {
                        $books['rules'][$group['key']] = ['guessed' => true, 'sure' => false] + cu_keyword_rule($group['desc'], $group['dir']);
                    }
                }
                continue;
            }
            $items = [];
            foreach ($answer['items'] ?? [] as $item) {
                if (is_array($item) && isset($item['n'])) {
                    $items[(int) $item['n']] = $item;
                }
            }
            foreach ($batch as $n => $group) {
                $books['rules'][$group['key']] = cu_clean_rule($items[$n + 1] ?? null, $group);
            }
        }
    }
    if ($books['todo'] === []) {
        $books = cu_apply_rules($books);
        $books['sorted'] = true;
    }
    return $books;
}

/** Checks one answer from the model, falling back to keywords when it gave none or gave something outside the lists. */
function cu_clean_rule(?array $item, array $group): array
{
    $type = (string) ($item['type'] ?? '');
    if ($item === null || !in_array($type, CU_TYPES, true)) {
        return cu_keyword_rule($group['desc'], $group['dir']);
    }
    $category = trim((string) ($item['category'] ?? ''));
    $sure = ($item['sure'] ?? true) !== false;
    if ($type === 'expense' && !in_array($category, pa_expense_categories(), true)) {
        $category = pa_categorize_heuristic($group['desc']);
        $sure = false;
    } elseif ($type === 'income' && !in_array($category, CU_INCOME_CATEGORIES, true)) {
        $category = 'Sales';
    } elseif ($type !== 'expense' && $type !== 'income') {
        $category = cu_default_category($type);
    }
    return ['type' => $type, 'category' => $category, 'payee' => mb_substr(trim((string) ($item['payee'] ?? '')), 0, 80), 'sure' => $sure && $type !== 'review'];
}

/** A rule from the words of a description alone, for when the model cannot be reached. */
function cu_keyword_rule(string $desc, string $dir): array
{
    $text = strtolower($desc);
    $rule = fn(string $type, string $category = '', bool $sure = false) => ['type' => $type, 'category' => $category ?: cu_default_category($type), 'payee' => '', 'sure' => $sure];
    if (preg_match('/\b(transfer|tfr|xfer|trf)\b|payment.{0,14}thank|credit card payment|to savings|from savings/', $text)) {
        return $rule('transfer');
    }
    if (preg_match('/revenue agency|receiver general|\bcra\b|\birs\b|hmrc|\bato\b|tax (payment|refund|remit)/', $text)) {
        return $rule('tax');
    }
    if (preg_match('/\bloan\b|mortgage|line of credit/', $text)) {
        return $rule('loan');
    }
    if (preg_match('/\batm\b|cash withdraw|e-?transfer|interac etrf|\bcheque\b|\bcheck #?\d/', $text)) {
        return $rule('review');
    }
    if ($dir === 'in') {
        if (preg_match('/interest/', $text)) {
            return $rule('income', 'Interest', true);
        }
        return preg_match('/stripe|square|paypal|shopify|etsy|amazon|payout|sales/', $text) ? $rule('income', 'Sales') : $rule('review');
    }
    // Keywords are a loose guide, so every category chosen this way is marked for a person to check.
    return $rule('expense', pa_categorize_heuristic($desc));
}

/** Gives every unsorted line the rule made for its wording. */
function cu_apply_rules(array $books): array
{
    foreach ($books['lines'] as &$line) {
        if ($line['type'] !== '') {
            continue;
        }
        $rule = $books['rules'][cu_group_key($line)] ?? cu_keyword_rule($line['desc'], $line['amount'] > 0 ? 'in' : 'out');
        $line['type'] = $rule['type'];
        $line['category'] = $rule['category'];
        $line['payee'] = $line['payee'] !== '' ? $line['payee'] : $rule['payee'];
        $line['sure'] = $rule['sure'] && !in_array('maybe_transfer', $line['flags'] ?? [], true);
        if (!empty($rule['guessed'])) {
            $line['flags'][] = 'guessed';
        }
    }
    unset($line);
    $books['rules'] = [];
    return $books;
}

/**
 * Changes how one line is sorted, or every line with the same wording.
 *
 * @return list<int> the ids of the lines that changed, empty when the change is not allowed
 */
function cu_edit_line(array &$books, int $id, string $type, string $category, bool $all): array
{
    if (!in_array($type, CU_TYPES, true) || ($type === 'expense' && !in_array($category, pa_expense_categories(), true))) {
        return [];
    }
    if ($type === 'income' && !in_array($category, CU_INCOME_CATEGORIES, true)) {
        $category = 'Sales';
    }
    if ($type !== 'expense' && $type !== 'income') {
        $category = cu_default_category($type);
    }
    $target = null;
    foreach ($books['lines'] as $line) {
        if ($line['id'] === $id) {
            $target = cu_group_key($line);
        }
    }
    if ($target === null) {
        return [];
    }
    $changed = [];
    foreach ($books['lines'] as &$line) {
        if ($line['id'] === $id || ($all && cu_group_key($line) === $target)) {
            $line['type'] = $type;
            $line['category'] = $category;
            $line['sure'] = $type !== 'review';
            $line['edited'] = true;
            $line['flags'] = array_values(array_diff($line['flags'] ?? [], ['guessed', 'maybe_transfer']));
            $changed[] = $line['id'];
        }
    }
    return $changed;
}

/** The totals shown on the page and written to the workbook's first sheet. */
function cu_summary(array $books): array
{
    $lines = $books['lines'] ?? [];
    $currency = (string) ($books['currency'] ?? CU_GUESS_CURRENCY);
    $foreign = [];
    $income = $expenses = 0.0;
    $other = ['transfer' => 0.0, 'owner' => 0.0, 'tax' => 0.0, 'loan' => 0.0, 'review' => 0.0];
    $otherCount = ['transfer' => 0, 'owner' => 0, 'tax' => 0, 'loan' => 0, 'review' => 0];
    $months = [];
    $categories = [];
    $incomeCategories = [];
    $payees = [];
    $unsure = 0;
    $guessed = 0;
    $receipts = 0;
    $cashReceipts = 0;
    $receiptsToCheck = 0;
    foreach ($lines as $line) {
        $notCash = in_array('not_cash', $line['flags'] ?? [], true);
        $receipts += isset($line['receipt']) && $line['kind'] !== 'receipt' ? 1 : 0;
        $cashReceipts += $line['kind'] === 'receipt' && !$notCash ? 1 : 0;
        $receiptsToCheck += $line['kind'] === 'receipt' && $notCash ? 1 : 0;
        if (cu_is_foreign($line, $currency)) {
            $foreign[$line['cur']] = ($foreign[$line['cur']] ?? 0) + 1;
            continue;
        }
        $month = substr($line['date'], 0, 7);
        $months[$month] ??= ['month' => $month, 'income' => 0.0, 'expenses' => 0.0];
        if ($line['type'] === 'income') {
            $income += $line['amount'];
            $months[$month]['income'] += $line['amount'];
            $incomeCategories[$line['category']] = ($incomeCategories[$line['category']] ?? 0) + $line['amount'];
        } elseif ($line['type'] === 'expense') {
            $expenses -= $line['amount'];
            $months[$month]['expenses'] -= $line['amount'];
            $categories[$line['category']] ??= ['name' => $line['category'], 'total' => 0.0, 'count' => 0];
            $categories[$line['category']]['total'] -= $line['amount'];
            $categories[$line['category']]['count']++;
            if ($line['payee'] !== '') {
                $payees[$line['payee']] = ($payees[$line['payee']] ?? 0) - $line['amount'];
            }
        } elseif (isset($other[$line['type']])) {
            $other[$line['type']] += abs($line['amount']);
            $otherCount[$line['type']]++;
        }
        $unsure += $line['type'] !== 'review' && !$line['sure'] ? 1 : 0;
        $guessed += in_array('guessed', $line['flags'] ?? [], true) ? 1 : 0;
    }
    ksort($months);
    usort($categories, fn($a, $b) => $b['total'] <=> $a['total']);
    foreach ($categories as &$category) {
        $category['total'] = round($category['total'], 2);
        $category['share'] = $expenses > 0 ? round($category['total'] / $expenses, 4) : 0.0;
    }
    unset($category);
    arsort($payees);
    arsort($incomeCategories);

    $statements = $balanced = $off = $duplicates = $receiptFiles = $failed = $repeats = 0;
    foreach ($books['files'] ?? [] as $file) {
        $duplicates += $file['duplicates'];
        $repeats += !empty($file['repeat']) ? 1 : 0;
        $failed += $file['status'] !== 'done' ? 1 : 0;
        $receiptFiles += $file['kind'] === 'receipt' && $file['status'] === 'done' ? 1 : 0;
        if ($file['kind'] === 'statement' && $file['status'] === 'done') {
            $statements++;
            $balanced += $file['check'] === 'balanced' ? 1 : 0;
            $off += $file['check'] === 'off' ? 1 : 0;
        }
    }

    return [
        'currency' => $currency,
        'currency_source' => (string) ($books['currency_source'] ?? 'found'),
        'foreign_currencies' => array_keys($foreign),
        'period' => $lines === [] ? null : ['start' => $lines[0]['date'], 'end' => $lines[count($lines) - 1]['date']],
        'income' => round($income, 2),
        'expenses' => round($expenses, 2),
        'profit' => round($income - $expenses, 2),
        'months' => array_map(fn($m) => ['month' => $m['month'], 'income' => round($m['income'], 2), 'expenses' => round($m['expenses'], 2)], array_values($months)),
        'categories' => array_values($categories),
        'income_categories' => array_map(fn($name, $total) => ['name' => $name, 'total' => round($total, 2)], array_keys($incomeCategories), $incomeCategories),
        'payees' => array_map(fn($name, $total) => ['name' => $name, 'total' => round($total, 2)], array_keys(array_slice($payees, 0, 8, true)), array_slice($payees, 0, 8, true)),
        'other' => array_map(fn($total) => round($total, 2), $other),
        'other_count' => $otherCount,
        'counts' => [
            'lines' => count($lines),
            'files' => count($books['files'] ?? []),
            'failed_files' => $failed,
            'statements' => $statements,
            'balanced' => $balanced,
            'off' => $off,
            'receipt_files' => $receiptFiles,
            'receipts_matched' => $receipts,
            'receipts_unmatched' => $cashReceipts,
            'receipts_review' => $receiptsToCheck,
            'receipts_repeated' => $repeats,
            'duplicates' => $duplicates,
            'review' => $otherCount['review'],
            'unsure' => $unsure,
            'foreign' => array_sum($foreign),
            'guessed' => $guessed,
        ],
    ];
}

/** A line as the page shows it. Its currency is given only when it differs from the books' $currency. */
function cu_public_line(array $line, string $currency = ''): array
{
    return [
        'id' => $line['id'],
        'date' => $line['date'],
        'desc' => $line['desc'],
        'payee' => $line['payee'],
        'amount' => $line['amount'],
        'account' => $line['account'],
        'type' => $line['type'],
        'category' => $line['category'],
        'sure' => $line['sure'],
        'receipt' => isset($line['receipt']),
        'paired' => in_array('paired', $line['flags'], true),
        'currency' => $currency !== '' && cu_is_foreign($line, $currency) ? $line['cur'] : null,
    ];
}
