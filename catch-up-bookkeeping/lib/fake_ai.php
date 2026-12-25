<?php
// A stand-in for Gemini on a sandbox server with CATCHUP_FAKE_AI=1: it invents a year of a small coffee roaster's banking from each file's name.
// The sample books on the page are built from it too, so the sample is what the real steps produce.

/** Answers one call the way cu_ai_fake() expects: the model's text, or null for a question it has no answer to. */
function cu_fake_ai_answer(string $op, array $request): ?string
{
    if ($op === 'document') {
        // Reading takes the real model a while, and a short wait in the browser lets the page's waiting states be seen.
        if (PHP_SAPI !== 'cli') {
            usleep(1200000);
        }
        return json_encode(cu_fake_document((string) $request['name']));
    }
    if (str_contains($request['user'], 'Sort each transaction below')) {
        return json_encode(['items' => cu_fake_sort($request['user'])]);
    }
    return null;
}

/** A number that is always the same for the same words, so a file reads the same every time. */
function cu_fake_pick(string $seed, float $min, float $max, bool $whole = false): float
{
    $unit = (crc32($seed) % 100000) / 100000;
    $value = $min + ($max - $min) * $unit;
    return $whole ? round($value) : round($value, 2);
}

/** What the model would return for a file with this name: a receipt, a card statement or a bank statement for the month in the name. */
function cu_fake_document(string $name): array
{
    $lower = strtolower($name);
    preg_match('/(20\d{2})[-_ ]?(0[1-9]|1[0-2])/', $lower, $m);
    $year = (int) ($m[1] ?? 2026);
    $month = (int) ($m[2] ?? 1);
    if (preg_match('/receipt|invoice|bill|\.(jpe?g|png|webp|heic)$/', $lower)) {
        return cu_fake_receipt($lower, $year, $month);
    }
    if (preg_match('/contract|resume|letter|notes/', $lower)) {
        return ['kind' => 'other', 'what' => 'a letter'];
    }
    $card = (bool) preg_match('/visa|card|amex|mastercard/', $lower);
    $lines = $card ? cu_fake_card_lines($year, $month) : cu_fake_bank_lines($year, $month);
    usort($lines, fn($a, $b) => $a['date'] <=> $b['date']);
    $sum = array_sum(array_column($lines, 'amount'));
    $opening = $card ? cu_fake_card_spend($year, $month === 1 ? 12 : $month - 1) : cu_fake_pick("open$year$month", 6200, 9800);
    return [
        'kind' => 'statement',
        'accountName' => $card ? 'Visa Business 4417' : 'Business Checking 2093',
        'currency' => 'USD',
        'openingBalance' => round($opening, 2),
        'closingBalance' => round($card ? $opening - $sum : $opening + $sum, 2),
        'creditCard' => $card,
        'accountCount' => 1,
        'lines' => $lines,
    ];
}

function cu_fake_day(int $year, int $month, int $day): string
{
    return sprintf('%04d-%02d-%02d', $year, $month, min($day, (int) date('t', mktime(0, 0, 0, $month, 1, $year))));
}

/** The card purchases every receipt in the sample is for, so a receipt and its card line always agree. */
function cu_fake_receipt_purchases(int $year, int $month): array
{
    return [
        'uline' => ['ULINE *SHIP SUPPLIES', 'Uline', cu_fake_day($year, $month, 8), cu_fake_pick("uline$year$month", 168, 264), 'Coffee bags and shipping boxes'],
        'roaster' => ['ROASTER SERVICE CO', 'Roaster Service Co', cu_fake_day($year, $month, 19), 480.00, 'Roaster drum service'],
        'staples' => ['STAPLES 00114', 'Staples', cu_fake_day($year, $month, 11), cu_fake_pick("staples$year$month", 22, 68), 'Labels and printer ink'],
    ];
}

function cu_fake_receipt(string $name, int $year, int $month): array
{
    $purchases = cu_fake_receipt_purchases($year, $month);
    foreach ($purchases as $key => [$printed, $supplier, $date, $total, $summary]) {
        if (str_contains($name, $key)) {
            return ['kind' => 'receipt', 'supplierName' => $supplier, 'transactionDate' => $date, 'totalAmount' => $total,
                'taxTotal' => round($total * 0.07, 2), 'currencyCode' => 'USD', 'paymentMethod' => 'Credit Card', 'summary' => $summary];
        }
    }
    // A receipt paid in cash has no line on any statement.
    return ['kind' => 'receipt', 'supplierName' => 'Saturday Market Association', 'transactionDate' => cu_fake_day($year, $month, 6),
        'totalAmount' => 45.00, 'taxTotal' => 0, 'currencyCode' => 'USD', 'paymentMethod' => 'Cash', 'summary' => 'Market stall fee'];
}

/** What the card statement for a month comes to, which is also what the bank account pays the card the month after. */
function cu_fake_card_spend(int $year, int $month): float
{
    $spend = 0.0;
    foreach (cu_fake_card_purchases($year, $month) as $line) {
        $spend -= $line['amount'];
    }
    return round($spend, 2);
}

function cu_fake_card_purchases(int $year, int $month): array
{
    $s = "$year-$month";
    $d = fn(int $day) => cu_fake_day($year, $month, $day);
    $receipts = cu_fake_receipt_purchases($year, $month);
    $lines = [
        ['date' => $d(3), 'description' => 'SHOPIFY* 114820331 SUBSCRIPTION', 'amount' => -39.00],
        ['date' => $d(4), 'description' => 'GOOGLE *WORKSPACE NORTHSIDE', 'amount' => -14.40],
        ['date' => $d(6), 'description' => 'CANVA* I04412-2281', 'amount' => -14.99],
        ['date' => $receipts['uline'][2], 'description' => $receipts['uline'][0], 'amount' => -$receipts['uline'][3]],
        ['date' => $d(9), 'description' => 'KLAVIYO INC. SOFTWARE', 'amount' => -45.00],
        ['date' => $receipts['staples'][2], 'description' => $receipts['staples'][0], 'amount' => -$receipts['staples'][3]],
        ['date' => $d(14), 'description' => 'NETFLIX.COM', 'amount' => -15.49],
        ['date' => $d(7), 'description' => 'FACEBK *ADS 7XK2Q', 'amount' => -cu_fake_pick("ads1$s", 140, 320)],
        ['date' => $d(21), 'description' => 'FACEBK *ADS 9PL4M', 'amount' => -cu_fake_pick("ads2$s", 140, 380)],
        ['date' => $d(5), 'description' => 'SHELL OIL 57442210', 'amount' => -cu_fake_pick("fuel1$s", 42, 71)],
        ['date' => $d(18), 'description' => 'SHELL OIL 57442210', 'amount' => -cu_fake_pick("fuel2$s", 42, 71)],
        ['date' => $d(16), 'description' => 'AMZN Mktp US*' . strtoupper(substr(md5($s), 0, 7)), 'amount' => -cu_fake_pick("amzn$s", 24, 118)],
    ];
    foreach ([2, 10, 17, 24] as $i => $day) {
        $lines[] = ['date' => $d($day), 'description' => 'USPS CLICKNSHIP 800-344-7779', 'amount' => -cu_fake_pick("usps$i$s", 58, $month >= 11 ? 260 : 170)];
    }
    if ($month >= 5 && $month <= 10) {
        $lines[] = ['date' => $d(1), 'description' => 'CITY FARMERS MARKET VENDOR FEE', 'amount' => -120.00];
    }
    if ($month % 2 === 0) {
        $lines[] = ['date' => $d(22), 'description' => 'CHIPOTLE 2201', 'amount' => -cu_fake_pick("meal$s", 12, 31)];
    }
    if ($month === 3 || $month === 9) {
        $lines[] = ['date' => $receipts['roaster'][2], 'description' => $receipts['roaster'][0], 'amount' => -$receipts['roaster'][3]];
    }
    if ($month === 6) {
        $lines[] = ['date' => $d(23), 'description' => 'AMZN Mktp US REFUND', 'amount' => 34.99];
    }
    return $lines;
}

function cu_fake_card_lines(int $year, int $month): array
{
    $lines = cu_fake_card_purchases($year, $month);
    $lines[] = ['date' => cu_fake_day($year, $month, 26), 'description' => 'PAYMENT RECEIVED - THANK YOU',
        'amount' => cu_fake_card_spend($year, $month === 1 ? 12 : $month - 1)];
    return $lines;
}

function cu_fake_bank_lines(int $year, int $month): array
{
    $s = "$year-$month";
    $d = fn(int $day) => cu_fake_day($year, $month, $day);
    $busy = $month >= 11 ? 1.6 : ($month <= 2 ? 0.85 : 1.0);
    $lines = [
        ['date' => $d(1), 'description' => 'ACH DEBIT WESTSIDE COMMERCIAL RENT', 'amount' => -1450.00],
        ['date' => $d(1), 'description' => 'ONLINE TRANSFER TO J RIVERA PERSONAL CHK 8830', 'amount' => -1500.00],
        ['date' => $d(15), 'description' => 'ONLINE TRANSFER TO J RIVERA PERSONAL CHK 8830', 'amount' => -1500.00],
        ['date' => $d(5), 'description' => 'NEXT INSURANCE PREM 8842201', 'amount' => -74.00],
        ['date' => $d(6), 'description' => 'ACH DEBIT CAFE IMPORTS INV ' . (4100 + $month * 2), 'amount' => -round(cu_fake_pick("green1$s", 1700, 2300) * $busy, 2)],
        ['date' => $d(20), 'description' => 'ACH DEBIT CAFE IMPORTS INV ' . (4101 + $month * 2), 'amount' => -round(cu_fake_pick("green2$s", 1500, 2100) * $busy, 2)],
        ['date' => $d(12), 'description' => 'COMCAST BUSINESS 8155 60 114', 'amount' => -89.99],
        ['date' => $d(15), 'description' => 'CITY LIGHT & POWER AUTOPAY', 'amount' => -cu_fake_pick("power$s", 176, 262)],
        ['date' => $d(20), 'description' => 'LOAN PMT EQUIP FINANCE 00412', 'amount' => -386.20],
        ['date' => $d(25), 'description' => 'ONLINE PAYMENT TO VISA 4417', 'amount' => -cu_fake_card_spend($year, $month === 1 ? 12 : $month - 1)],
        ['date' => $d(27), 'description' => 'TRANSFER TO SAVINGS 2201', 'amount' => -500.00],
        ['date' => $d(28), 'description' => 'MONTHLY SERVICE FEE', 'amount' => -15.00],
        ['date' => $d(28), 'description' => 'INTEREST PAID', 'amount' => cu_fake_pick("int$s", 0.8, 2.4)],
        ['date' => $d(9), 'description' => 'ZELLE FROM DAILY GRIND CAFE', 'amount' => 640.00],
        ['date' => $d(18), 'description' => 'ACH DEPOSIT HARBOR MARKET LLC INV ' . (1040 + $month), 'amount' => cu_fake_pick("whole$s", 980, 1420)],
    ];
    foreach ([3, 10, 17, 24] as $i => $day) {
        $lines[] = ['date' => $d($day), 'description' => 'SHOPIFY PAYOUT ST-' . strtoupper(substr(md5("pay$i$s"), 0, 6)),
            'amount' => round(cu_fake_pick("shop$i$s", 1650, 2500) * $busy, 2)];
    }
    if ($month >= 5 && $month <= 10) {
        foreach ([8, 22] as $i => $day) {
            $lines[] = ['date' => $d($day), 'description' => 'SQUARE INC SQ' . sprintf('%02d%02d%02d', $year % 100, $month, $day) . ' PAYOUT',
                'amount' => cu_fake_pick("sq$i$s", 380, 910)];
        }
    }
    if (in_array($month, [1, 4, 6, 9], true)) {
        $lines[] = ['date' => $d(15), 'description' => 'IRS USATAXPYMT 220441', 'amount' => -1200.00];
    }
    if (in_array($month, [1, 4, 7, 10], true)) {
        $lines[] = ['date' => $d(20), 'description' => 'STATE DEPT OF REVENUE SALES TAX', 'amount' => -cu_fake_pick("stax$s", 360, 470)];
    }
    if ($month % 3 === 0) {
        $lines[] = ['date' => $d(13), 'description' => 'CHECK 10' . (40 + $month), 'amount' => -325.00];
    }
    if ($month % 4 === 2) {
        $lines[] = ['date' => $d(23), 'description' => 'ATM WITHDRAWAL 0412 MAIN ST', 'amount' => -200.00];
    }
    return $lines;
}

/** Sorts the rows of a sort prompt by keyword, in the JSON shape the real prompt asks for. */
function cu_fake_sort(string $prompt): array
{
    $rules = [
        ['/shopify payout|square inc|zelle from|ach deposit/i', 'income', 'Sales', true],
        ['/interest paid/i', 'income', 'Interest', true],
        ['/refund/i', 'expense', 'Supplies', true],
        ['/rent\b/i', 'expense', 'Rent', true],
        ['/cafe imports/i', 'expense', 'Cost of goods', true],
        ['/uline/i', 'expense', 'Shipping', true],
        ['/usps|clicknship/i', 'expense', 'Shipping', true],
        ['/shopify\*|google \*|canva|klaviyo/i', 'expense', 'Software & subscriptions', true],
        ['/facebk|ads\b/i', 'expense', 'Advertising', true],
        ['/shell oil/i', 'expense', 'Vehicle & fuel', true],
        ['/insurance/i', 'expense', 'Insurance', true],
        ['/comcast|light & power/i', 'expense', 'Utilities', true],
        ['/service fee/i', 'expense', 'Bank charges', true],
        ['/farmers market|market association/i', 'expense', 'Fees', false],
        ['/chipotle/i', 'expense', 'Travel & meals', false],
        ['/roaster service/i', 'expense', 'Repairs & maintenance', true],
        ['/staples/i', 'expense', 'Supplies', true],
        ['/amzn|amazon/i', 'expense', 'Supplies', false],
        ['/netflix/i', 'owner', '', true],
        ['/personal chk|owner draw/i', 'owner', '', true],
        ['/irs |dept of revenue/i', 'tax', '', true],
        ['/loan pmt/i', 'loan', '', true],
        ['/to savings|payment to visa|payment received/i', 'transfer', '', true],
    ];
    $payees = ['shopify payout' => 'Shopify', 'square inc' => 'Square', 'daily grind' => 'Daily Grind Cafe', 'harbor market' => 'Harbor Market LLC',
        'westside commercial' => 'Westside Commercial', 'cafe imports' => 'Cafe Imports', 'uline' => 'Uline', 'usps' => 'USPS', 'shopify*' => 'Shopify',
        'google' => 'Google Workspace', 'canva' => 'Canva', 'klaviyo' => 'Klaviyo', 'facebk' => 'Meta Ads', 'shell oil' => 'Shell', 'next insurance' => 'Next Insurance',
        'comcast' => 'Comcast Business', 'light & power' => 'City Light & Power', 'farmers market' => 'City Farmers Market', 'chipotle' => 'Chipotle',
        'roaster service' => 'Roaster Service Co', 'staples' => 'Staples', 'amzn' => 'Amazon', 'netflix' => 'Netflix', 'irs ' => 'IRS',
        'dept of revenue' => 'State Department of Revenue', 'equip finance' => 'Equip Finance', 'market association' => 'Saturday Market Association'];

    $valid = pa_expense_categories();
    $items = [];
    preg_match_all('/^(\d+) \| (in|out) \| [\d.]+ \| \d+ \| (.*)$/m', $prompt, $rows, PREG_SET_ORDER);
    foreach ($rows as [, $n, , $desc]) {
        $item = ['n' => (int) $n, 'type' => 'review', 'category' => '', 'payee' => '', 'sure' => false];
        foreach ($rules as [$pattern, $type, $category, $sure]) {
            if (preg_match($pattern, $desc)) {
                $item = ['n' => (int) $n, 'type' => $type, 'category' => $type === 'expense' && !in_array($category, $valid, true) ? 'Other' : $category,
                    'payee' => '', 'sure' => $sure];
                break;
            }
        }
        foreach ($payees as $needle => $payee) {
            if (stripos($desc, $needle) !== false) {
                $item['payee'] = $payee;
                break;
            }
        }
        $items[] = $item;
    }
    return $items;
}
