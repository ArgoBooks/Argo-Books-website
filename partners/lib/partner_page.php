<?php
// The words on a partner's page, built from its offer and its member checks, and the page frame shared by the partner page and the claim pages.

require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/../../config/pricing.php';

function pk_e(mixed $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** The headline of a partner's offer, such as "A free year of Argo Books Premium for your practice" or "3 months of Argo Books Premium free, then 30% off your first year". */
function partner_offer_headline(array $partner, ?array $discount): string
{
    $plan = premium_plan_name((string) $partner['plan_tier']);
    if ($discount === null) {
        $months = max(1, (int) $partner['offer_months']);
        return ($months === 12 ? 'A free year' : checkout_months_text($months) . ' free') . " of Argo Books $plan for your practice";
    }
    $free = (int) $discount['free_months'];
    $percent = rtrim(rtrim(number_format((float) $discount['percent_off'], 2), '0'), '.');
    $lasts = $discount['percent_off_months'] === null ? null : (int) $discount['percent_off_months'];
    $span = $lasts === null ? '' : ($lasts === 12 ? ' your first year' : ' for ' . checkout_months_text(max(1, $lasts - $free)));
    if ($free > 0 && (float) $discount['percent_off'] > 0) {
        return checkout_months_text($free) . " of Argo Books $plan free, then {$percent}% off" . $span;
    }
    if ($free > 0) {
        return checkout_months_text($free) . " of Argo Books $plan free";
    }
    return "{$percent}% off Argo Books $plan" . $span;
}

/** A partner's name as it reads inside a sentence: "the Prairie Bookkeepers Association", but "CPA Saskatchewan" as it is. */
function partner_name_ref(array $partner, bool $capital = false): string
{
    $name = trim((string) $partner['name']);
    $takesThe = !preg_match('/^the\s/i', $name)
        && preg_match('/\b(association|chamber|centre|center|society|institute|council|network|federation|alliance|board|club|guild|union|college|programme|program|foundation|group|order|league|collective|hub)\b/i', $name);
    return $takesThe ? ($capital ? 'The ' : 'the ') . $name : $name;
}

/** The sentence that says how members are checked, or null when no check is on. */
function partner_check_sentence(array $partner): ?string
{
    $name = partner_name_ref($partner);
    $numberLabel = strtolower($partner['number_label'] ?: 'Membership number');
    if ((int) $partner['check_list'] === 1) {
        return (int) $partner['check_number'] === 1
            ? "We check your practice email or $numberLabel against the member list from $name."
            : "We check your practice email against the member list from $name.";
    }
    if ((int) $partner['check_domain'] === 1 && partner_email_domains($partner) !== []) {
        return 'Your email address ends in ' . implode(' or ', array_map(fn($d) => '@' . $d, partner_email_domains($partner))) . '.';
    }
    if ((int) $partner['check_number'] === 1) {
        return "You give your $numberLabel when you claim.";
    }
    return null;
}

/** Whether the claim form asks for a membership number, and whether it must be given. */
function partner_number_field(array $partner): array
{
    $asked = (int) $partner['check_number'] === 1;
    $required = $asked && (int) $partner['check_list'] === 0 && (int) $partner['check_domain'] === 0;
    return ['asked' => $asked, 'required' => $required, 'label' => $partner['number_label'] ?: 'Membership number'];
}

/** The six Premium features the partner page shows, with the limits from config/pricing.php. */
function partner_page_features(): array
{
    $cfg = get_pricing_config();
    return [
        ['document', 'Unlimited invoices', 'Send as many invoices as you like, and take card payments on any of them.'],
        ['receipt-scan', $cfg['receipt_scan_monthly_limit'] . ' receipt scans a month', 'A photo or PDF of a receipt is read for the vendor, date, tax and total. You check it before saving.'],
        ['bank', $cfg['premium_bank_import_monthly_limit'] . ' bank statement imports', 'Import statements from CSV, Excel, PDF or OFX each month, and ' . $cfg['premium_ai_import_monthly_limit'] . ' spreadsheets too.'],
        ['trending-up', 'Forecasts', 'See where revenue is heading and spot trends early.'],
        ['code-window', 'Connect your store and apps', 'Send sales and expenses in from other tools through the Argo Books API.'],
        ['monitor', 'Books on your own computer', 'Your company file stays on your computer. Sign in with your fingerprint or face, and get priority support.'],
    ];
}

/** Everything the partner page shows for a partner and, for a code offer, its discount. */
function partner_page_vars(array $partner, ?array $discount): array
{
    $name = $partner['name'];
    $the = partner_name_ref($partner);
    $The = partner_name_ref($partner, true);
    $tier = (string) $partner['plan_tier'];
    $planName = premium_plan_name($tier);
    $monthly = premium_plan_price($tier, 'monthly');
    $yearly = premium_plan_price($tier, 'yearly');
    $money = fn(float $amount): string => checkout_discount_money($amount, 'CAD', false);
    $base = site_base_path();
    $vars = [
        'partner' => $partner,
        'isCode' => $discount !== null,
        'title' => partner_offer_headline($partner, $discount),
        'features' => partner_page_features(),
        'pageTitle' => $name . ' member offer',
    ];

    if ($discount === null) {
        $months = max(1, (int) $partner['offer_months']);
        $period = checkout_months_text($months);
        $yearWord = $months === 12 ? 'year' : $period;
        $vars += [
            'metaDescription' => "Members of $the get $period of Argo Books $planName free for their own practice.",
            'sub' => 'Members of ' . pk_e($the) . ' get <strong>' . pk_e($period) . ' of ' . pk_e($planName) . ' free</strong> for their own practice. After the ' . pk_e($yearWord) . ', you can stay on the free plan or keep ' . pk_e($planName) . ' at ' . pk_e($money($monthly)) . ' a month.',
            'ctaLabel' => $months === 12 ? 'Claim your free year' : 'Claim your free months',
            'ctaUrl' => $base . 'partners/' . $partner['slug'] . '/claim/',
            'ticks' => ['No card needed', 'Nothing to cancel', 'Windows, macOS and Linux'],
            'offerBig' => (string) $months,
            'offerUnit' => $months === 1 ? 'month free' : 'months free',
            'offerUsual' => "Argo Books $planName, usually " . $money($monthly) . ' a month',
            'offerRows' => [
                ['Who', 'Members of ' . $the],
                ['For', 'Your own practice. One key per member.'],
                ['Cost', 'CA$0 for the ' . $yearWord],
                ['Starts', 'The day you enter your key in Argo Books'],
                ['After ' . $period, 'The free plan, unless you choose to subscribe'],
            ],
            'qualifies' => array_values(array_filter([
                'Current members of ' . $the . '.',
                'One key for each member, for the member\'s own practice.',
                partner_check_sentence($partner),
            ])),
            'needs' => array_values(array_filter([
                partner_number_field($partner)['asked'] ? 'Your practice email, or your ' . strtolower(partner_number_field($partner)['label']) . ' from your card or renewal email.' : 'Your practice email.',
                'A computer running Windows, macOS or Linux.',
            ])),
            'needsDownload' => true,
            'steps' => [
                ['Confirm you\'re a member', 'Enter your practice email' . (partner_number_field($partner)['asked'] ? ' or your ' . strtolower(partner_number_field($partner)['label']) : '') . ' on the claim page.'],
                ['Get your key', "We email a $months-month $planName key to your practice email, usually within a minute."],
                ['Enter it in Argo Books', "Click the upgrade button at the top right, then Enter a Key. $planName starts straight away."],
            ],
            'faqs' => [
                ["What happens when the $period end?", "$planName stops and Argo Books carries on with the free plan. Your books stay exactly as they are. If you want to keep $planName, you can subscribe at " . $money($monthly) . ' a month or ' . $money($yearly) . ' a year, plus any sales tax.'],
                ["I already pay for $planName. Can I still claim?", "Yes. Claim with the email on your subscription and your next $period are free. Billing picks up again after that, and you can cancel before then."],
                ["Does $the see my books?", "No. Your books are a file on your own computer, and nobody else can open them, Argo Books included. $The sees that you claimed the offer, your " . strtolower($partner['number_label'] ?: 'membership number') . ' if you gave one, and whether your key is in use. Nothing else.'],
                ["Can I use the key for a client's business?", "No. The key is for your own practice. Your clients can use Argo Books on the free plan, or with $planName of their own."],
            ],
            'bandTitle' => $months === 12 ? 'Claim your free year' : 'Claim your free months',
            'bandText' => 'It takes about a minute. Have your practice email' . (partner_number_field($partner)['asked'] ? ' or ' . strtolower(partner_number_field($partner)['label']) : '') . ' ready.',
        ];
        return $vars;
    }

    $schedules = [];
    foreach (['monthly', 'yearly'] as $cycle) {
        $schedules[$cycle] = checkout_discount_schedule($discount, premium_plan_price($tier, $cycle), $cycle, 'CAD', time());
    }
    $free = (int) $discount['free_months'];
    $percent = rtrim(rtrim(number_format((float) $discount['percent_off'], 2), '0'), '.');
    $plan = $tier === 'premium_payroll' ? 'premium_payroll' : 'premium';
    $vars += [
        'metaDescription' => "The offer from $the for Argo Books $planName: " . checkout_discount_summary($schedules['monthly']),
        'sub' => 'Through ' . pk_e($the) . ', you get ' . pk_e(lcfirst(checkout_discount_summary($schedules['monthly']))) . ' Cancel any time from your account page.',
        'ctaLabel' => 'Start with the offer',
        'ctaUrl' => $base . 'pricing/premium/review/?' . http_build_query(['plan' => $plan, 'billing' => 'monthly', 'code' => $discount['code']]),
        'ticks' => $free > 0 ? ['Nothing to pay today', 'An email before your first payment', 'Windows, macOS and Linux'] : ['Cancel any time', 'Windows, macOS and Linux'],
        'offerBig' => $free > 0 ? (string) $free : $percent . '%',
        'offerUnit' => $free > 0 ? ($free === 1 ? 'month free' : 'months free') : 'off',
        'offerUsual' => "Argo Books $planName, usually " . $money($monthly) . ' a month',
        'offerRows' => [
            ['Who', ((int) $discount['new_customers_only'] === 1 ? 'New subscribers who come' : 'Anyone who comes') . ' through ' . $the],
            ['Monthly', checkout_discount_summary($schedules['monthly'])],
            ['Yearly', checkout_discount_summary($schedules['yearly'])],
            ['Code', $discount['code']],
            ['Cancel', $free > 0 ? 'Any time. Cancel in the free months and you pay nothing.' : 'Any time, from your account page'],
        ],
        'qualifies' => array_values(array_filter([
            'Anyone ' . $the . ' shares this page or the code with.',
            (int) $discount['new_customers_only'] === 1 ? "People who haven't had Argo Books $planName before." : null,
            'One subscription for your own business.',
        ])),
        'needs' => array_values(array_filter([
            'An Argo Books account, which you can make on the next page.',
            $free > 0 ? 'A card for when the free months end. Nothing is charged today.' : 'A card.',
            'A computer running Windows, macOS or Linux.',
        ])),
        'needsDownload' => true,
        'steps' => [
            ['Review your plan', 'Choose monthly or yearly. The ' . $discount['code'] . ' code is already filled in.'],
            [$free > 0 ? 'Pay nothing today' : 'Pay on Stripe', 'You enter your card on Stripe\'s page.' . ($free > 0 ? ' We email you a week before your first payment.' : '')],
            ['Enter your key in Argo Books', 'Your key is on the page after checkout and in your email. Click the upgrade button, then Enter a Key.'],
        ],
        'faqs' => array_values(array_filter([
            $free > 0 ? ['What happens when the free months end?', 'Your card is charged ' . $money($schedules['monthly']['first_payment_amount']) . ' a month, or ' . $money($schedules['yearly']['first_payment_amount']) . ' for the year if you pay yearly. We email you a week before the first payment.'] : null,
            ['Can I cancel?', 'Yes, any time, from your account page.' . ($free > 0 ? ' If you cancel during the free months, you pay nothing.' : '') . ' Argo Books carries on with the free plan and your books stay as they are.'],
            ["Does $the see my books?", "No. Your books are a file on your own computer, and nobody else can open them, Argo Books included. $The only sees how many people used its offer."],
            ['Can I add the offer to a subscription I already have?', "No. The code is for a new subscription. If you already pay for $planName, nothing changes."],
        ])),
        'bandTitle' => 'Start with the offer',
        'bandText' => 'It takes a couple of minutes, and you can change between monthly and yearly before you pay.',
    ];
    return $vars;
}

/** Prints the partner page. */
function partner_page_render(array $vars): void
{
    extract($vars);
    include __DIR__ . '/views/partner-page.php';
}

/** Prints the claim form, or the page after a claim when $vars['state'] is 'sent'. */
function partner_claim_render(array $vars): void
{
    $vars += ['state' => 'form', 'status' => null, 'claim' => null, 'error' => null, 'notice' => null];
    $vars['numberField'] = partner_number_field($vars['partner']);
    extract($vars);
    include __DIR__ . '/views/claim.php';
}

/** Prints the plan review before Stripe. */
function partner_review_render(array $vars): void
{
    extract($vars);
    include __DIR__ . '/views/review.php';
}
