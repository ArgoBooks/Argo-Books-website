<?php
session_start();
require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../community_functions.php';
require_once __DIR__ . '/../users/user_functions.php';
require_once __DIR__ . '/affiliate_functions.php';
require_once __DIR__ . '/affiliate_emails.php';
require_once __DIR__ . '/../../partials/fonts.php';

// Affiliates are community members, so reuse community auth.
require_login();

$env = current_environment();
$user_id = (int) $_SESSION['user_id'];
$user = get_user($user_id);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error_message = '';
$success_message = '';
if (isset($_SESSION['affiliate_success'])) {
    $success_message = $_SESSION['affiliate_success'];
    unset($_SESSION['affiliate_success']);
}

$affiliate = get_affiliate_for_user($user_id, $env);
if ($affiliate !== null && ($affiliate['kind'] ?? 'creator') === 'accountant') {
    require __DIR__ . '/accountant_dashboard.php';
    exit;
}

// Handle the application submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($posted_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $posted_token)) {
        $error_message = 'Invalid request. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'payout' && $affiliate) {
        [$payout_choice, $payout_error] = payout_validate($_POST, $affiliate);
        if ($payout_error !== null) {
            $error_message = $payout_error;
        } else {
            payout_save($affiliate, $payout_choice);
            $_SESSION['affiliate_success'] = 'Saved. Your next payout goes by ' . ($payout_choice['payout_method'] === 'wise' ? 'Wise' : 'PayPal') . '.';
            header('Location: index.php');
            exit;
        }
    } elseif (($_POST['action'] ?? '') === 'apply') {
        if ($affiliate) {
            $error_message = 'You have already applied.';
        } else {
            [$payout_choice, $payout_error] = payout_validate($_POST, ['payout_email' => $user['email']]);
            $reason = trim($_POST['application_reason'] ?? '');
            $promo_url = trim($_POST['promo_url'] ?? '');

            // Applicant may request the tail of their link: ?source=aff-<tail>.
            $desired_tail = affiliate_normalize_code($_POST['desired_code'] ?? '');
            $source_code = null;

            if ($payout_error !== null) {
                $error_message = $payout_error;
            } elseif ($reason === '') {
                $error_message = 'Tell us a little about how you plan to promote Argo Books.';
            } elseif ($promo_url !== '' && !filter_var($promo_url, FILTER_VALIDATE_URL)) {
                $error_message = 'The promotion link does not look like a valid URL.';
            } elseif (empty($_POST['agree_terms'])) {
                $error_message = 'Please agree to the Affiliate Program Terms to apply.';
            } elseif ($desired_tail !== '' && (strlen($desired_tail) < 2 || strlen($desired_tail) > 46)) {
                $error_message = 'Your referral link must be 2 to 46 characters (letters, numbers, hyphens).';
            } elseif ($desired_tail !== '' && affiliate_source_code_taken('aff-' . $desired_tail)) {
                $error_message = 'That referral link is already taken. Please choose another.';
            } else {
                // Reserve the source_code now; the referral_links row is created on approval so the link stays dead until then.
                $source_code = $desired_tail !== '' ? 'aff-' . $desired_tail : generate_affiliate_source_code($user['username']);
                try {
                    $stmt = $pdo->prepare('INSERT INTO affiliates (user_id, source_code, status, payout_method, payout_email, payout_currency, payout_details, payout_details_last4, application_reason, promo_url, commission_rate, commission_window_months, environment) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$user_id, $source_code, 'pending', ...payout_columns($payout_choice), $reason, $promo_url, affiliate_commission_rate(), affiliate_commission_months(), $env]);
                    send_affiliate_application_received_email($user['email'], $user['username']);
                    // Let the admin know there's an application to review.
                    send_affiliate_admin_notification_email($user['username'], $user['email'], $promo_url, $reason);
                    $_SESSION['affiliate_success'] = 'Application submitted. We\'ll email you once it\'s reviewed.';
                    header('Location: index.php');
                    exit;
                } catch (PDOException $e) {
                    // UNIQUE(user_id, environment) race, or a code collision.
                    $error_message = 'You have already applied, or that link is taken. Please reload.';
                }
            }
        }
    }
}

$status = $affiliate['status'] ?? 'none';

// An affiliate's own row holds the terms they joined on; anyone not yet in sees the current program terms.
$terms_pct = affiliate_percent_label($affiliate ? (float) $affiliate['commission_rate'] : affiliate_commission_rate());
$terms_months = affiliate_months_label($affiliate ? (int) $affiliate['commission_window_months'] : affiliate_commission_months());
$trial_days = affiliate_customer_trial_days();
$customer_offer_sentence = $trial_days > 0 ? ' Customers you send get ' . affiliate_customer_offer_label($trial_days) . '.' : '';

// Compute dashboard figures only when approved.
if ($status === 'approved') {
    $money = affiliate_money_summary($affiliate, $env);
    $stats = get_affiliate_stats($affiliate['source_code'], $env);
    $referral_url = affiliate_referral_url($affiliate['source_code']);
    $hold_days = affiliate_hold_days();
    $available = max(0.0, $money['owed']); // seasoned commission not yet paid out
}
$payout_state = payout_form_state($affiliate, $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [], (string) $user['email']);

$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Affiliate Program - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="../../resources/images/argo-logo/argo-icon.ico">

    <script src="../../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="affiliate.css">
    <link rel="stylesheet" href="../../resources/styles/button.css">
    <link rel="stylesheet" href="../../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../../resources/styles/link.css">
    <link rel="stylesheet" href="../../resources/header/style.css">
    <link rel="stylesheet" href="../../resources/footer/style.css">
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../../resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../resources/header/header.php'; ?>
    </header>

    <main>
        <?php
        // State-aware hero copy (same centered dark hero as the community page).
        $hero = [
            'none'      => ['Become an Argo Books affiliate', 'Earn ' . $terms_pct . '% commission for every customer you refer, for their first ' . $terms_months . '.' . $customer_offer_sentence],
            'approved'  => ['Your affiliate dashboard', 'Your referral link, clicks, signups, and commission.'],
            'pending'   => ['Application under review', 'Your application has been received.'],
            'rejected'  => ['Affiliate application', 'An update on your application.'],
            'suspended' => ['Affiliate account paused', 'Your referral link is currently inactive.'],
        ][$status];
        ?>
        <div class="aff-hero">
            <div class="aff-hero-content">
                <h1><?php echo htmlspecialchars($hero[0]); ?></h1>
                <p><?php echo htmlspecialchars($hero[1]); ?></p>
            </div>
        </div>

        <div class="aff-wrap">
            <?php if ($success_message): ?><div class="aff-alert aff-alert-success"><?php echo htmlspecialchars($success_message); ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="aff-alert aff-alert-error"><?php echo htmlspecialchars($error_message); ?></div><?php endif; ?>

            <?php if ($status === 'none'): ?>
                <!-- ================= APPLY ================= -->
                <section class="aff-card">
                    <h2 class="aff-card-title">Apply to join</h2>
                    <p class="aff-card-note">Accountant, bookkeeper or tax preparer? <a href="../../accountants/join/" class="link">Join Argo accountants</a> instead, for a free licence and a directory listing.</p>
                    <p class="aff-card-note">You'll earn <?php echo $terms_pct; ?>% of every payment your referrals make, for the first <?php echo $terms_months; ?> of each subscription.<?php echo htmlspecialchars($customer_offer_sentence); ?> We review every application by hand, usually within a day or two, and your unique link appears right here once you're in.</p>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="action" value="apply">

                        <?php include __DIR__ . '/payout_form.php'; ?>

                        <div class="aff-field">
                            <label for="promo_url">Where will you promote? <span class="aff-optional">(optional)</span></label>
                            <input type="url" name="promo_url" id="promo_url" placeholder="https://youtube.com/@yourchannel" value="<?php echo htmlspecialchars($_POST['promo_url'] ?? ''); ?>">
                            <small>Your channel, page, or website.</small>
                        </div>

                        <div class="aff-field">
                            <label for="desired_code">Choose your referral link <span class="aff-optional">(optional)</span></label>
                            <div class="aff-code-input">
                                <span class="aff-code-prefix">argorobots.com/?source=aff-</span>
                                <input type="text" name="desired_code" id="desired_code" pattern="[A-Za-z0-9\-]{2,46}" placeholder="yourname" value="<?php echo htmlspecialchars($_POST['desired_code'] ?? ''); ?>">
                            </div>
                            <small>Letters, numbers, and hyphens. Leave blank and we'll use your username.</small>
                        </div>

                        <div class="aff-field">
                            <label for="application_reason">How do you plan to promote Argo Books?</label>
                            <textarea name="application_reason" id="application_reason" rows="4" required placeholder="Tell us about your audience and where you'll share your link."><?php echo htmlspecialchars($_POST['application_reason'] ?? ''); ?></textarea>
                        </div>

                        <label class="aff-terms-agree">
                            <input type="checkbox" name="agree_terms" value="1" required <?php echo !empty($_POST['agree_terms']) ? 'checked' : ''; ?>>
                            <span>I agree to the <a href="../../legal/affiliate-terms.php" target="_blank" rel="noopener" class="link">Affiliate Program Terms</a>.</span>
                        </label>

                        <button type="submit" class="btn btn-blue aff-form-submit">Apply to the program</button>
                    </form>
                </section>

            <?php elseif ($status === 'approved'): ?>
                <!-- ================= DASHBOARD ================= -->
                <div class="aff-linkbox">
                    <span class="aff-linkbox-label">Your referral link, share it anywhere</span>
                    <div class="aff-linkbox-row">
                        <input type="text" id="refLink" readonly value="<?php echo htmlspecialchars($referral_url); ?>">
                        <button type="button" class="btn btn-blue aff-copy" id="copyBtn" onclick="copyRefLink()">Copy link</button>
                    </div>
                </div>

                <?php if ($trial_days > 0): ?>
                <p class="aff-fineprint">Customers you send get <?php echo affiliate_customer_offer_label($trial_days); ?> when they subscribe to Premium, so mention it when you share your link. Your commission starts with their first payment.</p>
                <?php endif; ?>

                <div class="aff-stats">
                    <div class="aff-stat">
                        <div class="aff-stat-num"><?php echo number_format($stats['clicks']); ?></div>
                        <div class="aff-stat-label">Clicks</div>
                    </div>
                    <div class="aff-stat">
                        <div class="aff-stat-num"><?php echo number_format($stats['signups']); ?></div>
                        <div class="aff-stat-label">Signups</div>
                    </div>
                    <div class="aff-stat">
                        <div class="aff-stat-num"><?php echo number_format($stats['paying']); ?></div>
                        <div class="aff-stat-label">Paying customers</div>
                    </div>
                </div>

                <div class="aff-earn">
                    <div class="aff-earn-card featured">
                        <div class="aff-earn-label">Available now</div>
                        <div class="aff-earn-num">$<?php echo number_format($available, 2); ?></div>
                        <div class="aff-earn-foot">Ready to pay out</div>
                    </div>
                    <div class="aff-earn-card">
                        <div class="aff-earn-label">Pending
                            <span class="aff-info" tabindex="0" role="button" aria-label="Why is commission pending?" title="Commission is held for <?php echo (int) $hold_days; ?> days after each payment in case the customer gets a refund. After that it moves to Available.">i</span>
                        </div>
                        <div class="aff-earn-num">$<?php echo number_format($money['pending'], 2); ?></div>
                        <div class="aff-earn-foot">Clears after <?php echo (int) $hold_days; ?> days</div>
                    </div>
                    <div class="aff-earn-card">
                        <div class="aff-earn-label">Paid out</div>
                        <div class="aff-earn-num">$<?php echo number_format($money['paid'], 2); ?></div>
                        <div class="aff-earn-foot">All time</div>
                    </div>
                </div>

                <section class="aff-card aff-pay-card">
                    <h2 class="aff-card-title">How you're paid</h2>
                    <p class="aff-card-note">Payouts go by <strong><?php echo htmlspecialchars(payout_summary(['payout_email' => $affiliate['payout_email'] ?: $user['email']] + $affiliate)); ?></strong>.</p>
                    <details class="aff-pay-edit" <?php echo $error_message !== '' && ($_POST['action'] ?? '') === 'payout' ? 'open' : ''; ?>>
                        <summary>Change how you're paid</summary>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="payout">
                            <?php include __DIR__ . '/payout_form.php'; ?>
                            <button type="submit" class="btn btn-blue">Save</button>
                        </form>
                    </details>
                </section>

                <p class="aff-fineprint">You've earned <strong>$<?php echo number_format($money['earned'], 2); ?></strong> in total. Figures are in CAD: <?php echo $terms_pct; ?>% of the subscription price, before sales tax, for the first <?php echo $terms_months; ?> of each referred subscription. New commission is held for <?php echo (int) $hold_days; ?> days (the refund window) before it can be paid, and commission on a payment that's later refunded is not paid. <?php if (payout_is_wise($affiliate)): ?>Wise converts each payout from CAD to <?php echo htmlspecialchars((string) $affiliate['payout_currency']); ?>, and its conversion and transfer fees are taken out of the amount you receive.<?php else: ?>If your PayPal account receives money in a different currency or country, PayPal's currency-conversion and cross-border fees are taken out of the amount you receive. Receiving in CAD avoids these fees.<?php endif; ?> See the <a href="../../legal/affiliate-terms.php" target="_blank" rel="noopener" class="link">Affiliate Program Terms</a>. Questions? <a href="../../contact-us/" class="link">Contact us</a>.</p>

            <?php else: // pending / rejected / suspended ?>
                <section class="aff-card aff-status">
                    <?php if ($status === 'pending'): ?>
                        <div class="aff-status-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <p>Thanks for applying. We review applications manually, usually within a day or two, and we'll email <strong><?php echo htmlspecialchars($user['email']); ?></strong> when there's a decision.</p>
                    <?php elseif ($status === 'rejected'): ?>
                        <div class="aff-status-icon muted">
                            <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                        </div>
                        <p>Thanks for your interest. We weren't able to approve your application at this time.</p>
                        <?php if (!empty($affiliate['review_notes'])): ?><p class="aff-status-note"><?php echo htmlspecialchars($affiliate['review_notes']); ?></p><?php endif; ?>
                    <?php else: // suspended ?>
                        <div class="aff-status-icon muted">
                            <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="10" y1="9" x2="10" y2="15"/><line x1="14" y1="9" x2="14" y2="15"/></svg>
                        </div>
                        <p>Your referral link is currently inactive. Any commission you've already earned is safe. <a href="../../contact-us/" class="link">Contact us</a> if you think this is a mistake.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../../resources/footer/footer.php'; ?>
    </footer>

    <script>
        function copyRefLink() {
            const input = document.getElementById('refLink');
            const btn = document.getElementById('copyBtn');
            function showCopied() {
                btn.textContent = 'Copied';
                btn.classList.add('copied');
                setTimeout(function () {
                    btn.textContent = 'Copy link';
                    btn.classList.remove('copied');
                }, 1600);
            }
            // Clipboard API copies without touching the text selection. Only the
            // legacy fallback needs to select the field.
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(showCopied).catch(function () {
                    input.select();
                    document.execCommand('copy');
                    showCopied();
                });
            } else {
                input.select();
                document.execCommand('copy');
                showCopied();
            }
        }
    </script>
</body>

</html>
