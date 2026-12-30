<?php
// Five emails over two weeks to an address typed into the app's Create Company wizard, sent by cron/onboarding_emails.php.
// Each sent step is logged in email_marketing_log as onboarding_<step>, and a series ended by a Premium purchase as onboarding_stopped.

require_once __DIR__ . '/../../email_marketing.php'; // pulls in db_connect, email_sender, env_helper
require_once __DIR__ . '/../../country_names.php';

const ONBOARDING_STOPPED_CONTEXT = 'onboarding_stopped';

/** A subscriber older than this is no longer read, so a long outage cannot send a two-week email months late. */
const ONBOARDING_WINDOW_DAYS = 30;

/** Step => the day after subscribing it is due on. */
function onboarding_steps(): array
{
    return ['day0' => 0, 'day2' => 2, 'day5' => 5, 'day9' => 9, 'day14' => 14];
}

function onboarding_log_context(string $step): string
{
    return 'onboarding_' . $step;
}

/**
 * The latest step reached, unless it already went out; earlier unsent steps are passed over so a missed run never sends a late welcome.
 *
 * @param list<string> $sentSteps
 * @return array{step: ?string, passed_over: list<string>}
 */
function onboarding_due_step(int $daysSince, array $sentSteps): array
{
    $due = null;
    foreach (onboarding_steps() as $step => $day) {
        if ($day <= $daysSince) {
            $due = $step;
        }
    }
    if ($due === null || in_array($due, $sentSteps, true)) {
        return ['step' => null, 'passed_over' => []];
    }

    $passedOver = [];
    foreach (array_keys(onboarding_steps()) as $step) {
        if ($step === $due) {
            break;
        }
        if (!in_array($step, $sentSteps, true)) {
            $passedOver[] = $step;
        }
    }
    return ['step' => $due, 'passed_over' => $passedOver];
}

/** Confirmed onboarding subscribers in this environment, still inside the series window, not suppressed and not stopped. */
function onboarding_candidates(PDO $pdo, string $environment): array
{
    $stmt = $pdo->prepare(
        "SELECT s.id, s.email, s.country, s.language, s.unsubscribe_token,
                TIMESTAMPDIFF(DAY, s.confirmed_at, NOW()) AS days_since
           FROM marketing_subscribers s
          WHERE s.context = 'onboarding'
            AND s.status = 'confirmed'
            AND s.environment = ?
            AND s.confirmed_at >= NOW() - INTERVAL " . ONBOARDING_WINDOW_DAYS . " DAY
            AND NOT EXISTS (SELECT 1 FROM email_suppressions x
                             WHERE x.email = s.email AND x.context IN ('onboarding', 'all_marketing'))
            AND NOT EXISTS (SELECT 1 FROM email_marketing_log l
                             WHERE l.email = s.email AND l.context = ?)
          ORDER BY s.confirmed_at ASC, s.id ASC"
    );
    $stmt->execute([$environment, ONBOARDING_STOPPED_CONTEXT]);
    return $stmt->fetchAll();
}

/** @return list<string> The steps already sent to this address. */
function onboarding_sent_steps(PDO $pdo, string $email): array
{
    $byContext = [];
    foreach (array_keys(onboarding_steps()) as $step) {
        $byContext[onboarding_log_context($step)] = $step;
    }
    $in = implode(',', array_fill(0, count($byContext), '?'));
    $stmt = $pdo->prepare("SELECT DISTINCT context FROM email_marketing_log WHERE email = ? AND context IN ($in)");
    $stmt->execute(array_merge([strtolower(trim($email))], array_keys($byContext)));

    $sent = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $context) {
        $sent[] = $byContext[$context];
    }
    return $sent;
}

/** Whether the address has ever had Premium in this environment, active or not. */
function onboarding_has_premium(PDO $pdo, string $email, string $environment): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM premium_subscriptions WHERE email = ? AND environment = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email)), $environment]);
    return $stmt->fetchColumn() !== false;
}

/** The name of a country whose sales tax rules ship with the app, or null. Blocs such as the European Union are not countries. */
function onboarding_sales_tax_country(?string $code): ?string
{
    static $countries = null;
    if ($countries === null) {
        $countries = [];
        $raw = @file_get_contents(__DIR__ . '/../../resources/downloads/sales-tax/index.json');
        $index = $raw === false ? null : json_decode($raw, true);
        foreach ((is_array($index) ? $index['countries'] ?? [] : []) as $entry) {
            if (!is_array($entry) || !is_string($entry['code'] ?? null) || !is_string($entry['name'] ?? null)) {
                continue;
            }
            if (empty($entry['parts']) && empty($entry['frequencies'])) {
                continue;
            }
            $countries[strtoupper($entry['code'])] = $entry['name'];
        }
    }
    return $code !== null && $code !== '' ? ($countries[strtoupper($code)] ?? null) : null;
}

/** A country's name as it reads in a sentence, such as "the United States", or null when the code is not a known country. */
function onboarding_country_phrase(?string $code, ?string $name = null): ?string
{
    if ($code === null || $code === '') {
        return null;
    }
    $name ??= country_name($code);
    if ($name === '' || strcasecmp($name, $code) === 0) {
        return null;
    }
    $takesThe = ['US', 'GB', 'AE', 'NL', 'PH', 'BS', 'DO', 'CF', 'CD', 'CG', 'GM', 'KY', 'MH', 'SB', 'VG', 'VI', 'FM'];
    return in_array(strtoupper($code), $takesThe, true) ? 'the ' . $name : $name;
}

function onboarding_link(string $path, string $source): string
{
    return site_url($path) . '?source=' . rawurlencode($source);
}

/** One plan's price for a billing cycle as the email writes it, e.g. "$12 USD a month", or "about HK$88 HKD a month" when Stripe converts it at the day's rate. */
function onboarding_plan_price(array $plan, string $cycle): string
{
    return ($plan['exact'] ? '' : 'about ') . premium_money_with_code($plan[$cycle], $plan['currency']) . ($cycle === 'yearly' ? ' a year' : ' a month');
}

/** One plan's monthly and yearly prices with its tax note, e.g. "€7 EUR a month or €70 EUR a year, VAT included". */
function onboarding_plan_prices(array $plan): string
{
    return onboarding_plan_price($plan, 'monthly') . ' or ' . onboarding_plan_price($plan, 'yearly')
        . ($plan['tax_note'] === null ? '' : ', ' . premium_tax_note_in_sentence($plan['tax_note']));
}

/**
 * The subject, preview line and body blocks of one step for one subscriber.
 *
 * @return array{subject: string, preheader: string, source: string, blocks: list<array>}
 */
function onboarding_email_content(string $step, array $subscriber): array
{
    $country = strtoupper((string) ($subscriber['country'] ?? ''));
    $pricing = get_pricing_config();
    $local = premium_display_prices($country === '' ? null : $country);
    $docs = '/documentation/pages/';

    switch ($step) {
        case 'day0':
            $source = 'onboarding-day0';
            return [
                'subject'   => 'Welcome to Argo Books',
                'preheader' => 'Three quick ways to get your records in.',
                'source'    => $source,
                'blocks'    => [
                    ['h2', 'Welcome to Argo Books'],
                    ['p', 'Hi,'],
                    ['p', "Thanks for setting up Argo Books. I'm Evan, and I make it. Over the next two weeks I'll send you four more short emails to help you get set up."],
                    ['p', 'The quickest start is to bring in the records you already have. Pick whichever fits:'],
                    ['items', [
                        [
                            'title' => 'Coming from QuickBooks?',
                            'body'  => 'Export your lists, open invoices and transactions from QuickBooks as Excel files, then open File, Import, QuickBooks and drop them in. Nothing is saved until you have checked it.',
                            'link'  => 'What to export from QuickBooks',
                            'url'   => onboarding_link($docs . 'features/quickbooks-import.php', $source),
                        ],
                        [
                            'title' => 'Have a bank statement?',
                            'body'  => 'Click Import on the Expenses or Revenue page and choose Import bank statement. Each line becomes an expense or revenue, sorted into categories for you.',
                            'link'  => 'Importing a bank statement',
                            'url'   => onboarding_link($docs . 'features/bank-statement-import.php', $source),
                        ],
                        [
                            'title' => 'Got a pile of receipts?',
                            'body'  => 'Go to Receipts and click Scan Receipt. Argo Books reads the vendor, date, items and tax from a photo, a screenshot or a PDF.',
                            'link'  => 'Scanning receipts',
                            'url'   => onboarding_link($docs . 'features/receipt-scanning.php', $source),
                        ],
                    ]],
                    ['p', 'If you get stuck on anything, reply to this email. It comes straight to me.'],
                    ['sign'],
                ],
            ];

        case 'day2':
            $source = 'onboarding-day2';
            return [
                'subject'   => 'Send your first invoice',
                'preheader' => 'And let your customers pay it online.',
                'source'    => $source,
                'blocks'    => [
                    ['h2', 'Send your first invoice'],
                    ['p', 'Hi,'],
                    ['p', 'Getting paid is the part that matters most, so here is how invoicing works. Go to Invoices under Revenue, click Create Invoice, pick a customer, add your items and send it.'],
                    ['p', 'To let customers pay online, connect Stripe or Square under Settings, Payment Portal. Each invoice then comes with a link where your customer can pay by card, Apple Pay or Google Pay, and the payment comes back into your books on its own. You can also have Argo Books remind customers 3, 7 and 14 days after an invoice is overdue.'],
                    ['p', 'The free plan includes ' . (int) $pricing['free_invoice_monthly_limit'] . ' invoices a month, and online payments work on either plan.'],
                    ['button', 'How to send an invoice', onboarding_link($docs . 'features/invoicing.php', $source)],
                    ['more', 'Connecting Stripe or Square is a one-time step:', 'see the payment portal guide', onboarding_link($docs . 'features/payment-portal.php', $source)],
                    ['sign'],
                ],
            ];

        case 'day5':
            if ($country === 'CA' || $country === 'US') {
                $source = 'onboarding-day5-payroll';
                $what = $country === 'CA'
                    ? 'If you have employees, Argo Books can run payroll for you. Add each person on the Employees page, run a pay period, and Argo Books works out CPP, EI and income tax, makes the pay stubs and records the wages in your books. At year end it prepares T4 slips, and RL-1 slips in Quebec.'
                    : 'If you have employees, Argo Books can run payroll for you. Add each person on the Employees page, run a pay period, and Argo Books works out federal income tax, Social Security and Medicare, plus state and local taxes, makes the pay stubs and records the wages in your books. It also prepares W-2s and the quarterly Form 941.';
                return [
                    'subject'   => 'Run payroll right in your books',
                    'preheader' => 'Withholdings, pay stubs and year-end forms worked out for you.',
                    'source'    => $source,
                    'blocks'    => [
                        ['h2', 'Run payroll right in your books'],
                        ['p', 'Hi,'],
                        ['p', $what],
                        ['p', 'Payroll is part of Premium with payroll, which is ' . onboarding_plan_price($local['plans']['premium_payroll'], 'monthly') . ' for any number of employees. If your free 14-day Premium trial is still running, payroll is included, so you can try a pay run before you decide.'],
                        ['button', 'How payroll works', onboarding_link($docs . 'features/payroll.php', $source)],
                        ['p', 'No employees yet? Then this one can wait until you hire.'],
                        ['sign'],
                    ],
                ];
            }
            $source = 'onboarding-day5-reports';
            return [
                'subject'   => 'Your numbers at a glance',
                'preheader' => 'Make the dashboard yours, and print reports when you need them.',
                'source'    => $source,
                'blocks'    => [
                    ['h2', 'Your numbers at a glance'],
                    ['p', 'Hi,'],
                    ['p', 'The Dashboard is the first thing you see when you open your company, and it is built from widgets you choose. Click Edit Dashboard to add cards such as Revenue, Net Profit and Overdue Invoices, pick the charts you want, and drag everything into place. The date range in the top corner sets the period for all of them.'],
                    ['p', 'When you need numbers on paper, for your accountant or your bank, open Reports. The Income Statement, Balance Sheet and Cash Flow are ready to go, along with reports such as AR Aging for who owes you. Pick one, choose the dates and export it as a PDF.'],
                    ['button', 'Setting up your dashboard', onboarding_link($docs . 'features/dashboard.php', $source)],
                    ['more', 'For every report you can make,', 'see the reports guide', onboarding_link($docs . 'features/report-generator.php', $source)],
                    ['sign'],
                ],
            ];

        case 'day9':
            $source = 'onboarding-day9';
            $known = onboarding_sales_tax_country($country);
            if ($known !== null) {
                $place = onboarding_country_phrase($country, $known);
                $check = 'One thing to check: open Edit Company and make sure your sales tax registrations, and how often you file with each, match what your tax authority has on record.';
                if ($country === 'US') {
                    $check .= ' Check that your state is set there too, so Argo Books can work out what is due.';
                }
                return [
                    'subject'   => 'Sales tax in ' . $place,
                    'preheader' => 'Argo Books already knows the rates and due dates.',
                    'source'    => $source,
                    'blocks'    => [
                        ['h2', 'Sales tax in ' . $place],
                        ['p', 'Hi,'],
                        ['p', 'Good news on sales tax: Argo Books already knows the rates and filing due dates for ' . $place . '. Each sale and purchase gets the right tax code filled in, the Sales Tax page works out what you owe for each period, and the Dashboard reminds you two weeks before each return is due. When a rate changes, the new rules download on their own.'],
                        ['p', $check],
                        ['p', 'Argo Books does not file the return for you. File it as usual, then record it on the Sales Tax page so your books show it as paid.'],
                        ['button', 'See what Argo Books covers', onboarding_link($docs . 'reference/supported-countries.php', $source)],
                        ['sign'],
                    ],
                ];
            }
            $place = onboarding_country_phrase($country);
            $intro = $place !== null
                ? 'Argo Books has not checked the sales tax rules for ' . $place . ' yet, so the tax codes are yours to set. Here is how to add the rates you charge:'
                : 'If Argo Books has not checked the sales tax rules for your country yet, the tax codes are yours to set. Here is how to add the rates you charge:';
            return [
                'subject'   => 'Setting up your sales tax',
                'preheader' => 'Add the rates you charge as your own tax codes.',
                'source'    => $source,
                'blocks'    => [
                    ['h2', 'Setting up your sales tax'],
                    ['p', 'Hi,'],
                    ['p', $intro],
                    ['bullets', [
                        'At the bottom of any tax code list, click Add a code.',
                        'Give it a name, choose who each tax is owed to, and enter the rate and how much of it a purchase can claim back.',
                        'Save. The code is then ready to use on your sales, invoices and purchases.',
                    ]],
                    ['p', 'The Sales Tax page totals what you collected and what you can claim back for each period. Check the amounts with your tax authority before you file.'],
                    ['button', 'Adding your own tax codes', onboarding_link($docs . 'features/tax-codes.php', $source)],
                    ['sign'],
                ],
            ];

        case 'day14':
            $source = 'onboarding-day14';
            $features = [];
            foreach (get_plan_features()['premium']['features'] as $feature) {
                $features[] = is_array($feature) ? $feature['label'] : (string) $feature;
            }
            $prices = null;
            if ($local['sellable']) {
                $prices = 'Premium is ' . onboarding_plan_prices($local['plans']['premium']) . '.';
                if (in_array($country, PREMIUM_PAYROLL_COUNTRIES, true)) {
                    $payrollPlace = $country === 'CA' || $country === 'US' ? 'Canada and the US' : onboarding_country_phrase($country);
                    $prices .= ' Premium with payroll adds payroll for ' . $payrollPlace . ', with any number of employees, for '
                        . onboarding_plan_prices($local['plans']['premium_payroll']) . '.';
                }
            }
            $afterTrial = 'Once it ends, the free plan keeps working for as long as you like' . ($local['sellable'] ? ', and you can move to Premium whenever it suits you.' : '.');
            return [
                'subject'   => 'What Premium adds',
                'preheader' => 'A plain look at the paid plan, and what stays free.',
                'source'    => $source,
                'blocks'    => [
                    ['h2', 'What Premium adds'],
                    ['p', 'Hi,'],
                    ['p', "You've had Argo Books for two weeks now, so here is a plain look at what Premium adds to the free plan:"],
                    ['bullets', $features],
                    ...($prices === null ? [] : [['p', $prices]]),
                    ['p', 'Your copy of Argo Books came with a free 14-day Premium trial, with no card needed, which started the first time you opened it, so you may have tried some of these already. ' . $afterTrial],
                    ['button', 'Compare the plans', onboarding_link('/pricing/', $source)],
                    ['p', "This is the last email in this series. If there's something you wish Argo Books did, reply and tell me. I read every one."],
                    ['sign'],
                ],
            ];
    }

    throw new InvalidArgumentException('Unknown onboarding step: ' . $step);
}

/**
 * Render body blocks as the HTML body and its plain-text twin, each with the unsubscribe footer.
 *
 * @return array{html: string, text: string}
 */
function onboarding_render(array $blocks, string $unsubscribeUrl): array
{
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $link = static fn(string $url, string $label): string => '<a href="' . $e($url) . '" style="color:#2563eb;">' . $e($label) . '</a>';

    $html = '';
    $text = [];
    foreach ($blocks as $block) {
        switch ($block[0]) {
            case 'h2':
                $html .= '<h2>' . $e($block[1]) . '</h2>';
                break;
            case 'p':
                $html .= '<p>' . $e($block[1]) . '</p>';
                $text[] = $block[1];
                break;
            case 'items':
                foreach ($block[1] as $item) {
                    $html .= '<p><strong>' . $e($item['title']) . '</strong> ' . $e($item['body']) . '<br>' . $link($item['url'], $item['link']) . '</p>';
                    $text[] = $item['title'] . ' ' . $item['body'] . "\n" . $item['link'] . ': ' . $item['url'];
                }
                break;
            case 'bullets':
                $html .= '<ul>' . implode('', array_map(static fn(string $b) => '<li>' . $e($b) . '</li>', $block[1])) . '</ul>';
                $text[] = implode("\n", array_map(static fn(string $b) => '- ' . $b, $block[1]));
                break;
            case 'button':
                $html .= '<p style="margin: 24px 0;"><a href="' . $e($block[2]) . '" class="btn-primary" style="background:#2563eb;color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block;">' . $e($block[1]) . '</a></p>';
                $text[] = $block[1] . ': ' . $block[2];
                break;
            case 'more':
                $html .= '<p>' . $e($block[1]) . ' ' . $link($block[3], $block[2]) . '.</p>';
                $text[] = $block[1] . ' ' . $block[2] . ': ' . $block[3];
                break;
            case 'sign':
                $html .= '<p>Evan<br>Founder, Argo Books</p>';
                $text[] = "Evan\nFounder, Argo Books";
                break;
        }
    }

    $why = "You're getting this because you added your email when you set up Argo Books.";
    $html .= '<hr style="border:none;border-top:1px solid #e5e7eb;margin:32px 0 16px;">'
        . '<p style="font-size:12px;color:#6b7280;">' . $e($why) . ' ' . $link($unsubscribeUrl, 'Unsubscribe') . '.</p>';
    $text[] = "--\n" . $why . "\nUnsubscribe: " . $unsubscribeUrl;

    return ['html' => $html, 'text' => implode("\n\n", $text) . "\n"];
}

/** Build one step's finished email for one subscriber. */
function onboarding_build_email(string $step, array $subscriber): array
{
    $content = onboarding_email_content($step, $subscriber);
    $unsubscribeUrl = subscriber_unsubscribe_url((string) $subscriber['unsubscribe_token']);
    return $content + onboarding_render($content['blocks'], $unsubscribeUrl) + ['unsubscribe_url' => $unsubscribeUrl];
}

/** Send one step and log it. Returns false when the send did not go through, so nothing is logged and the step is tried again next run. */
function onboarding_send(array $subscriber, string $step): bool
{
    $mail = onboarding_build_email($step, $subscriber);
    $messageId = null;
    $sent = send_styled_email(
        $subscriber['email'],
        $mail['subject'],
        $mail['html'],
        'blue',
        'noreply@argorobots.com',
        'Evan at Argo Books',
        'contact@argorobots.com',
        [
            'List-Unsubscribe'      => '<' . $mail['unsubscribe_url'] . '>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ],
        $mail['preheader'],
        $messageId,
        $mail['text']
    );

    if ($sent) {
        mark_marketing_sent($subscriber['email'], onboarding_log_context($step), (int) $subscriber['id']);
    }
    return $sent;
}
