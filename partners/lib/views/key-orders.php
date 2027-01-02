<?php
// The bulk keys page. pricing/keys/index.php prepares every variable used here.
/** @var ?array $partner @var string $organisation @var bool $askOrganisation @var int $quantity @var array $keys @var array $orders @var string $filter @var array $counts @var bool $showAll @var ?array $flash @var string $csrf @var string $assetBase */

$h = fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$unit = key_order_unit_price($quantity);
$badgeSource = $partner ?? ($organisation !== '' ? ['name' => $organisation, 'badge_text' => '', 'badge_color' => 'blue'] : null);
$filterLabels = ['all' => 'All', 'not_sent' => 'Not sent', 'sent' => 'Sent', 'in_use' => 'In use', 'expired' => 'Expired'];
$shownKeys = $filter === 'all' ? $keys : array_values(array_filter($keys, fn($row) => $row['state']['key'] === $filter));
$limit = 50;
$visibleKeys = $showAll ? $shownKeys : array_slice($shownKeys, 0, $limit);
$keyCount = count($keys);
$latest = $orders[0] ?? null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,follow">
    <meta name="description" content="Buy Argo Books Premium keys for your members or clients. Each key gives one person 12 months of Premium.">
    <link rel="shortcut icon" type="image/x-icon" href="<?= $assetBase ?>resources/images/argo-logo/argo-icon.ico">
    <title>Premium keys for your members or clients - Argo Books</title>

    <script src="<?= $assetBase ?>resources/scripts/main.js"></script>

    <?= argo_font_links('dashboard') ?>
    <link rel="stylesheet" href="<?= $assetBase ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $assetBase ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $assetBase ?>resources/footer/style.css">
    <link rel="stylesheet" href="<?= $assetBase ?>partners/style.css">
    <link rel="stylesheet" href="<?= $assetBase ?>pricing/keys/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../../resources/header/header.php'; ?>
    </header>

    <main class="pk-page">
        <section class="pk-hero">
            <div class="pk-hero-grid" aria-hidden="true"></div>
            <div class="pk-container">
                <div class="pk-hero-head">
                    <?php if ($badgeSource !== null): ?>
                        <?= partner_badge_html($badgeSource) ?>
                    <?php endif; ?>
                    <div>
                        <span class="pk-eyebrow"><?= $organisation !== '' ? 'Buying for ' . $h($organisation) : 'Premium keys' ?></span>
                        <h1 class="pk-hero-title">Premium keys for your members or clients</h1>
                    </div>
                </div>
            </div>
        </section>

        <div class="pk-body">
            <div class="pk-container">
                <?php if ($flash !== null): ?>
                    <div class="pk-note pk-note-<?= $h($flash['type']) ?> kk-flash" role="status">
                        <?= svg_icon($flash['type'] === 'red' ? 'alert-circle' : ($flash['type'] === 'green' ? 'circle-check' : 'info'), 18) ?>
                        <span><?= $h($flash['text']) ?></span>
                    </div>
                <?php endif; ?>

                <form method="post" class="pk-grid-main kk-order" id="kk-order" data-tiers="<?= $h(json_encode(key_order_price_tiers())) ?>" data-max="<?= KEY_ORDER_MAX_QUANTITY ?>">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="action" value="checkout">

                    <div class="pk-card">
                        <h2 class="pk-card-title">How many keys?</h2>
                        <p class="pk-card-sub">Each key gives one person 12 months of Argo Books Premium, from the day they enter it.</p>

                        <?php if ($askOrganisation): ?>
                            <div class="pk-field kk-org">
                                <label class="pk-label" for="kk-organisation">Your organisation</label>
                                <input class="pk-input" type="text" id="kk-organisation" name="organisation" maxlength="150" required value="<?= $h($organisation) ?>" autocomplete="organization">
                                <p class="pk-help">People who enter a key see Premium through this name in Argo Books.</p>
                            </div>
                        <?php endif; ?>

                        <div class="kk-stepper">
                            <button type="button" class="kk-step" data-step="-1" aria-label="One key fewer">&minus;</button>
                            <input type="number" name="quantity" id="kk-quantity" min="1" max="<?= KEY_ORDER_MAX_QUANTITY ?>" value="<?= $quantity ?>" aria-label="Number of keys" inputmode="numeric">
                            <button type="button" class="kk-step" data-step="1" aria-label="One key more">+</button>
                        </div>

                        <p class="pk-label kk-tiers-label">Price per key</p>
                        <table class="kk-tiers">
                            <?php foreach (key_order_price_tiers() as $i => [$min, $max, $price]): ?>
                                <tr data-tier="<?= $i ?>" class="<?= $price === $unit ? 'is-active' : '' ?>">
                                    <td><?= $max === null ? $min . ' keys or more' : $min . ' to ' . $max . ' keys' ?></td>
                                    <td class="pk-num"><?= $h(checkout_discount_money($price, 'CAD', false)) ?> each</td>
                                </tr>
                            <?php endforeach; ?>
                        </table>

                        <ul class="pk-ticks kk-ticks">
                            <li><?= svg_icon('check', 16) ?><span>Send each key by email from your keys list, or download them all as a spreadsheet and send them yourself.</span></li>
                            <li><?= svg_icon('check', 16) ?><span>A key you haven't sent stays valid for 2 years after you buy it.</span></li>
                            <li><?= svg_icon('check', 16) ?><span>When someone's year ends, they go back to the free plan unless they subscribe.</span></li>
                        </ul>
                    </div>

                    <div class="pk-card">
                        <h2 class="pk-card-title">Your order</h2>
                        <div class="pk-rows kk-rows">
                            <div><span id="kk-line"><?= $quantity ?> <?= $quantity === 1 ? 'key' : 'keys' ?> at <?= $h(checkout_discount_money($unit, 'CAD', false)) ?></span><span id="kk-subtotal"><?= $h(checkout_discount_money($unit * $quantity, 'CAD')) ?></span></div>
                            <div><span>Each key</span><span>12 months of Premium</span></div>
                        </div>
                        <div class="pk-total">
                            <span>Total</span>
                            <strong id="kk-total"><?= $h(checkout_discount_money($unit * $quantity, 'CAD')) ?></strong>
                        </div>
                        <p class="pk-fine-print kk-tax">Sales tax, where it applies, is added on the next page.</p>
                        <button type="submit" class="pk-btn pk-btn-primary pk-btn-block kk-pay">Continue to payment <?= svg_icon('arrow-right', 16) ?></button>
                        <p class="pk-secure-line"><?= svg_icon('lock', 14) ?> Paid by card on Stripe's page. Stripe emails the receipt.</p>
                        <div class="pk-note kk-appear">
                            <?= svg_icon('info', 16) ?>
                            <span>The keys appear in your list below as soon as the payment goes through.</span>
                        </div>
                    </div>
                </form>

                <?php if ($keyCount > 0): ?>
                    <section class="pk-card kk-keys" id="your-keys">
                        <div class="pk-card-head kk-keys-head">
                            <div>
                                <h2 class="pk-card-title">Your keys</h2>
                                <p class="pk-card-sub">
                                    <?php if (count($orders) === 1): ?>
                                        <?= $keyCount ?> <?= $keyCount === 1 ? 'key' : 'keys' ?> bought on <?= $h(date('j F Y', strtotime($latest['paid_at']))) ?>.
                                    <?php else: ?>
                                        <?= $keyCount ?> keys from <?= count($orders) ?> orders, the latest bought on <?= $h(date('j F Y', strtotime($latest['paid_at']))) ?>.
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="pk-filters">
                                <?php foreach ($filterLabels as $key => $label): ?>
                                    <?php if ($key === 'expired' && ($counts['expired'] ?? 0) === 0) continue; ?>
                                    <a class="pk-filter<?= $filter === $key ? ' is-active' : '' ?>" href="?<?= $h(http_build_query($key === 'all' ? [] : ['show' => $key])) ?>#your-keys"><?= $h($label) ?> <?= (int) ($counts[$key] ?? 0) ?></a>
                                <?php endforeach; ?>
                                <a class="pk-btn pk-btn-outline pk-btn-sm kk-csv" href="?download=csv"><?= svg_icon('download', 16) ?> Download as CSV</a>
                            </div>
                        </div>

                        <div class="pk-table-wrap">
                            <table class="pk-table kk-table">
                                <thead>
                                    <tr>
                                        <th>Key</th>
                                        <th>Sent to</th>
                                        <th>Status</th>
                                        <th>Free year ends</th>
                                        <th><span class="kk-visually-hidden">Actions</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($visibleKeys as $row): $state = $row['state']; ?>
                                        <tr>
                                            <td class="pk-mono kk-key"><?= $h(key_order_mask($row['subscription_key'])) ?></td>
                                            <td class="<?= $row['sent_to'] ? '' : 'pk-muted' ?>"><?= $row['sent_to'] ? $h($row['sent_to']) : 'Not sent yet' ?></td>
                                            <td><span class="pk-pill <?= $h($state['pill']) ?>"><?= $h($state['label']) ?></span></td>
                                            <td class="<?= $state['key'] === 'in_use' ? '' : 'pk-muted' ?>"><?= $h($state['ends']) ?></td>
                                            <td class="pk-actions">
                                                <?php if ($state['can_send'] && $row['sent_to']): ?>
                                                    <form method="post" class="kk-inline">
                                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                                        <input type="hidden" name="action" value="resend">
                                                        <input type="hidden" name="key_id" value="<?= (int) $row['id'] ?>">
                                                        <button type="submit" class="pk-text-btn">Send again</button>
                                                    </form>
                                                <?php elseif ($state['can_send']): ?>
                                                    <details class="kk-send">
                                                        <summary class="pk-text-btn">Send by email</summary>
                                                        <form method="post" class="kk-send-form">
                                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                                            <input type="hidden" name="action" value="send">
                                                            <input type="hidden" name="key_id" value="<?= (int) $row['id'] ?>">
                                                            <label class="pk-label" for="kk-email-<?= (int) $row['id'] ?>">Send this key to</label>
                                                            <input class="pk-input" type="email" id="kk-email-<?= (int) $row['id'] ?>" name="email" required maxlength="100" placeholder="name@example.com">
                                                            <button type="submit" class="pk-btn pk-btn-primary pk-btn-sm">Send key</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if ($visibleKeys === []): ?>
                                        <tr><td colspan="5" class="pk-empty">No keys here.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="kk-showing">
                            Showing <?= count($visibleKeys) ?> of <?= count($shownKeys) ?>.
                            <?php if (count($visibleKeys) < count($shownKeys)): ?>
                                <a class="pk-link" href="?<?= $h(http_build_query(array_filter(['show' => $filter === 'all' ? null : $filter, 'all' => '1']))) ?>#your-keys">Show all</a>
                            <?php endif; ?>
                        </p>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../../resources/footer/footer.php'; ?>
    </footer>

    <script>
        (function () {
            const form = document.getElementById('kk-order');
            const input = document.getElementById('kk-quantity');
            if (!form || !input) return;
            const tiers = JSON.parse(form.dataset.tiers);
            const max = Number(form.dataset.max);
            const money = (amount, cents) => 'CA$' + amount.toLocaleString('en-CA', { minimumFractionDigits: cents ? 2 : 0, maximumFractionDigits: 2 });
            const tierFor = (qty) => tiers.findIndex(([min, top]) => qty >= min && (top === null || qty <= top));

            function update() {
                const qty = Math.max(1, Math.min(max, parseInt(input.value, 10) || 1));
                const index = tierFor(qty);
                const price = tiers[index][2];
                document.querySelectorAll('.kk-tiers tr').forEach((row) => row.classList.toggle('is-active', Number(row.dataset.tier) === index));
                document.getElementById('kk-line').textContent = qty + (qty === 1 ? ' key' : ' keys') + ' at ' + money(price, false);
                document.getElementById('kk-subtotal').textContent = money(qty * price, true);
                document.getElementById('kk-total').textContent = money(qty * price, true);
            }

            form.querySelectorAll('.kk-step').forEach((button) => button.addEventListener('click', () => {
                const qty = (parseInt(input.value, 10) || 1) + Number(button.dataset.step);
                input.value = Math.max(1, Math.min(max, qty));
                update();
            }));
            input.addEventListener('input', update);
            input.addEventListener('change', () => { input.value = Math.max(1, Math.min(max, parseInt(input.value, 10) || 1)); update(); });
        })();
    </script>
</body>

</html>
