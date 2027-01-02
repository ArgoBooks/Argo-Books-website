<?php
/**
 * Rate limits, in one place, overridable from .env.
 *
 * Every abuse-facing limit on the site is named here with its ceiling, its window in seconds, and
 * the two .env variables that override them, so tightening one is an .env change rather than a
 * code change. Both variable names are written out in full so searching for RL_ACCOUNTANT_EMAIL_MAX
 * lands on the entry it belongs to. Anything missing, empty or below 1 falls back to the default
 * beside it, so a typo cannot silently remove a limit.
 *
 * Use rate_limit_exceeded() / rate_limit_record() rather than calling is_rate_limited() with
 * literals: they read the ceiling and the window from the same entry, which is what stops a check
 * and its record from disagreeing about the window. Prefer rate_limit_hit() wherever every
 * request counts, since it checks and counts in one step. A JSON endpoint answers a limit with
 * send_rate_limited_response(), which sets Retry-After and says how long the wait is.
 *
 * Not here on purpose: monthly plan quotas (config/pricing.php), HTTP timeouts, batch sizes and
 * page sizes. Those are product or performance settings, not defences against abuse.
 */

/**
 * An integer from the environment, falling back to the default when it is missing, empty,
 * not a number, or below 1.
 */
function _rl_env(string $key, int $default): int
{
    $raw = $_ENV[$key] ?? null;
    if ($raw === null || $raw === '' || !is_numeric($raw)) {
        return $default;
    }

    $value = (int) $raw;
    return $value >= 1 ? $value : $default;
}

/**
 * Every limit as [max attempts, window in seconds], with its .env overrides applied.
 * Cached for the request.
 *
 * @return array<string, array{max: int, window: int}>
 */
function rate_limits(): array
{
    static $limits = null;
    if ($limits !== null) {
        return $limits;
    }

    $table = [
        // Email the desktop app asks us to send. The sending domain's reputation is what invoice
        // delivery depends on, so the free paths are deliberately tighter than the licensed ones.
        'invoice_email' => [_rl_env('RL_INVOICE_EMAIL_MAX', 500), _rl_env('RL_INVOICE_EMAIL_WINDOW', 3600)],
        'purchase_order_email' => [_rl_env('RL_PURCHASE_ORDER_EMAIL_MAX', 500), _rl_env('RL_PURCHASE_ORDER_EMAIL_WINDOW', 3600)],
        'purchase_order_email_device' => [_rl_env('RL_PURCHASE_ORDER_EMAIL_DEVICE_MAX', 50), _rl_env('RL_PURCHASE_ORDER_EMAIL_DEVICE_WINDOW', 3600)],
        'purchase_order_email_ip' => [_rl_env('RL_PURCHASE_ORDER_EMAIL_IP_MAX', 20), _rl_env('RL_PURCHASE_ORDER_EMAIL_IP_WINDOW', 3600)],
        'accountant_email' => [_rl_env('RL_ACCOUNTANT_EMAIL_MAX', 30), _rl_env('RL_ACCOUNTANT_EMAIL_WINDOW', 3600)],
        'accountant_email_device' => [_rl_env('RL_ACCOUNTANT_EMAIL_DEVICE_MAX', 10), _rl_env('RL_ACCOUNTANT_EMAIL_DEVICE_WINDOW', 3600)],
        'accountant_email_ip' => [_rl_env('RL_ACCOUNTANT_EMAIL_IP_MAX', 20), _rl_env('RL_ACCOUNTANT_EMAIL_IP_WINDOW', 3600)],
        'quote_email' => [_rl_env('RL_QUOTE_EMAIL_MAX', 500), _rl_env('RL_QUOTE_EMAIL_WINDOW', 3600)],
        'quote_email_company' => [_rl_env('RL_QUOTE_EMAIL_COMPANY_MAX', 50), _rl_env('RL_QUOTE_EMAIL_COMPANY_WINDOW', 3600)],
        'quote_email_ip' => [_rl_env('RL_QUOTE_EMAIL_IP_MAX', 20), _rl_env('RL_QUOTE_EMAIL_IP_WINDOW', 3600)],

        // The hourly IP ceilings above still allow hundreds of messages a day from one connection, and a spammer runs around the clock, so each free path also has a daily one.
        'quote_email_ip_daily' => [_rl_env('RL_QUOTE_EMAIL_IP_DAILY_MAX', 100), _rl_env('RL_QUOTE_EMAIL_IP_DAILY_WINDOW', 86400)],
        'purchase_order_email_ip_daily' => [_rl_env('RL_PURCHASE_ORDER_EMAIL_IP_DAILY_MAX', 100), _rl_env('RL_PURCHASE_ORDER_EMAIL_IP_DAILY_WINDOW', 86400)],
        'accountant_email_ip_daily' => [_rl_env('RL_ACCOUNTANT_EMAIL_IP_DAILY_MAX', 100), _rl_env('RL_ACCOUNTANT_EMAIL_IP_DAILY_WINDOW', 86400)],

        // Argo accountants (read-me/Accountants.md). Joining, invites and the profile contact form each send email, so they are kept tight.
        'accountant_apply_ip' => [_rl_env('RL_ACCOUNTANT_APPLY_IP_MAX', 10), _rl_env('RL_ACCOUNTANT_APPLY_IP_WINDOW', 3600)],
        'accountant_invite_ip' => [_rl_env('RL_ACCOUNTANT_INVITE_IP_MAX', 10), _rl_env('RL_ACCOUNTANT_INVITE_IP_WINDOW', 3600)],
        'accountant_invite_email' => [_rl_env('RL_ACCOUNTANT_INVITE_EMAIL_MAX', 3), _rl_env('RL_ACCOUNTANT_INVITE_EMAIL_WINDOW', 86400)],
        'accountant_contact_ip' => [_rl_env('RL_ACCOUNTANT_CONTACT_IP_MAX', 5), _rl_env('RL_ACCOUNTANT_CONTACT_IP_WINDOW', 3600)],
        'accountant_contact_to' => [_rl_env('RL_ACCOUNTANT_CONTACT_TO_MAX', 20), _rl_env('RL_ACCOUNTANT_CONTACT_TO_WINDOW', 86400)],
        'accountant_remind' => [_rl_env('RL_ACCOUNTANT_REMIND_MAX', 3), _rl_env('RL_ACCOUNTANT_REMIND_WINDOW', 86400)],
        'accountant_lookup_ip' => [_rl_env('RL_ACCOUNTANT_LOOKUP_IP_MAX', 60), _rl_env('RL_ACCOUNTANT_LOOKUP_IP_WINDOW', 600)],
        'accountant_api_auth' => [_rl_env('RL_ACCOUNTANT_API_AUTH_MAX', 30), _rl_env('RL_ACCOUNTANT_API_AUTH_WINDOW', 600)],
        'accountant_transfer_start' => [_rl_env('RL_ACCOUNTANT_TRANSFER_START_MAX', 20), _rl_env('RL_ACCOUNTANT_TRANSFER_START_WINDOW', 86400)],
        'accountant_transfer_ip' => [_rl_env('RL_ACCOUNTANT_TRANSFER_IP_MAX', 400), _rl_env('RL_ACCOUNTANT_TRANSFER_IP_WINDOW', 3600)],
        'franchise_transfer_start' => [_rl_env('RL_FRANCHISE_TRANSFER_START_MAX', 150), _rl_env('RL_FRANCHISE_TRANSFER_START_WINDOW', 86400)],
        'franchise_reminder' => [_rl_env('RL_FRANCHISE_REMINDER_MAX', 100), _rl_env('RL_FRANCHISE_REMINDER_WINDOW', 86400)],
        'franchise_brand_fund' => [_rl_env('RL_FRANCHISE_BRAND_FUND_MAX', 300), _rl_env('RL_FRANCHISE_BRAND_FUND_WINDOW', 86400)],
        'franchise_email_to' => [_rl_env('RL_FRANCHISE_EMAIL_TO_MAX', 5), _rl_env('RL_FRANCHISE_EMAIL_TO_WINDOW', 86400)],
        'franchise_report_download' => [_rl_env('RL_FRANCHISE_REPORT_DOWNLOAD_MAX', 300), _rl_env('RL_FRANCHISE_REPORT_DOWNLOAD_WINDOW', 3600)],
        'accountant_download' => [_rl_env('RL_ACCOUNTANT_DOWNLOAD_MAX', 30), _rl_env('RL_ACCOUNTANT_DOWNLOAD_WINDOW', 3600)],

        // Sized for the largest honest import: a spreadsheet sends up to 100 rows a call and the rescue path can reach about 500 calls.
        'ai_completions' => [_rl_env('RL_AI_COMPLETIONS_MAX', 600), _rl_env('RL_AI_COMPLETIONS_WINDOW', 900)],
        'ai_completions_ip' => [_rl_env('RL_AI_COMPLETIONS_IP_MAX', 600), _rl_env('RL_AI_COMPLETIONS_IP_WINDOW', 900)],
        'ai_priors' => [_rl_env('RL_AI_PRIORS_MAX', 120), _rl_env('RL_AI_PRIORS_WINDOW', 900)],
        'bank_extract' => [_rl_env('RL_BANK_EXTRACT_MAX', 30), _rl_env('RL_BANK_EXTRACT_WINDOW', 900)],
        'bank_extract_ip' => [_rl_env('RL_BANK_EXTRACT_IP_MAX', 60), _rl_env('RL_BANK_EXTRACT_IP_WINDOW', 900)],
        // The free plan reads 5 statements a month per computer, so 50 a day covers several computers on one connection or a trial catching up two years at once.
        'bank_extract_ip_daily' => [_rl_env('RL_BANK_EXTRACT_IP_DAILY_MAX', 50), _rl_env('RL_BANK_EXTRACT_IP_DAILY_WINDOW', 86400)],
        // Every read without a Premium licence together, so free copies run by a script show up as refusals and not as a Gemini bill.
        'bank_extract_free_site' => [_rl_env('RL_BANK_EXTRACT_FREE_SITE_MAX', 300), _rl_env('RL_BANK_EXTRACT_FREE_SITE_WINDOW', 86400)],
        // A diagnostic file is offered only after an import fails, so a handful an hour from one device is already generous.
        'import_diagnostic' => [_rl_env('RL_IMPORT_DIAGNOSTIC_MAX', 5), _rl_env('RL_IMPORT_DIAGNOSTIC_WINDOW', 3600)],

        // Exchange rates: a wide ceiling, because the app asks for single dates while transactions
        // wait on a rate, on top of the one large batch a multi-year import sends.
        'exchange_rates' => [_rl_env('RL_EXCHANGE_RATES_MAX', 1000), _rl_env('RL_EXCHANGE_RATES_WINDOW', 900)],
        // A device id is self-asserted and can be rotated, so one address gets room for two computers at their own ceiling and no more.
        'exchange_rates_ip' => [_rl_env('RL_EXCHANGE_RATES_IP_MAX', 2000), _rl_env('RL_EXCHANGE_RATES_IP_WINDOW', 900)],

        // Licence endpoints. Guessing a key is the thing being slowed down here.
        'license_validate' => [_rl_env('RL_LICENSE_VALIDATE_MAX', 60), _rl_env('RL_LICENSE_VALIDATE_WINDOW', 600)],
        'license_redeem' => [_rl_env('RL_LICENSE_REDEEM_MAX', 20), _rl_env('RL_LICENSE_REDEEM_WINDOW', 600)],
        'license_capture_email' => [_rl_env('RL_LICENSE_CAPTURE_EMAIL_MAX', 20), _rl_env('RL_LICENSE_CAPTURE_EMAIL_WINDOW', 600)],

        'sheets_export' => [_rl_env('RL_SHEETS_EXPORT_MAX', 30), _rl_env('RL_SHEETS_EXPORT_WINDOW', 900)],
        'invoice_usage' => [_rl_env('RL_INVOICE_USAGE_MAX', 30), _rl_env('RL_INVOICE_USAGE_WINDOW', 900)],
        'ai_import_usage' => [_rl_env('RL_AI_IMPORT_USAGE_MAX', 30), _rl_env('RL_AI_IMPORT_USAGE_WINDOW', 900)],
        'receipt_usage' => [_rl_env('RL_RECEIPT_USAGE_MAX', 30), _rl_env('RL_RECEIPT_USAGE_WINDOW', 900)],
        'api_auth_failure' => [_rl_env('RL_API_AUTH_FAILURE_MAX', 20), _rl_env('RL_API_AUTH_FAILURE_WINDOW', 900)],

        // Payment portal.
        'portal_register' => [_rl_env('RL_PORTAL_REGISTER_MAX', 10), _rl_env('RL_PORTAL_REGISTER_WINDOW', 900)],
        'portal_lookup' => [_rl_env('RL_PORTAL_LOOKUP_MAX', 10), _rl_env('RL_PORTAL_LOOKUP_WINDOW', 900)],
        'portal_revert_email' => [_rl_env('RL_PORTAL_REVERT_EMAIL_MAX', 10), _rl_env('RL_PORTAL_REVERT_EMAIL_WINDOW', 900)],
        'quote_respond' => [_rl_env('RL_QUOTE_RESPOND_MAX', 20), _rl_env('RL_QUOTE_RESPOND_WINDOW', 900)],

        // Uninstall survey. One person uninstalling answers once; the ceiling is only here so the
        // open form cannot be used to fill the table.
        'uninstall_feedback' => [_rl_env('RL_UNINSTALL_FEEDBACK_MAX', 5), _rl_env('RL_UNINSTALL_FEEDBACK_WINDOW', 3600)],
        'payment' => [_rl_env('RL_PAYMENT_MAX', 20), _rl_env('RL_PAYMENT_WINDOW', 900)],

        // Pixel Twin pet photos. Each photo check costs a vision call, so the per-Steam-account ceiling is tight.
        'pixeltwin_session_ip' => [_rl_env('RL_PIXELTWIN_SESSION_IP_MAX', 30), _rl_env('RL_PIXELTWIN_SESSION_IP_WINDOW', 900)],
        'pixeltwin_check_steam' => [_rl_env('RL_PIXELTWIN_CHECK_STEAM_MAX', 12), _rl_env('RL_PIXELTWIN_CHECK_STEAM_WINDOW', 86400)],
        'pixeltwin_check_ip' => [_rl_env('RL_PIXELTWIN_CHECK_IP_MAX', 40), _rl_env('RL_PIXELTWIN_CHECK_IP_WINDOW', 86400)],
        // A ceiling on every photo check together, so free accounts run by a script show up as refusals and not as a bill.
        'pixeltwin_check_global' => [_rl_env('RL_PIXELTWIN_CHECK_GLOBAL_MAX', 3000), _rl_env('RL_PIXELTWIN_CHECK_GLOBAL_WINDOW', 86400)],
        'pixeltwin_buy_steam' => [_rl_env('RL_PIXELTWIN_BUY_STEAM_MAX', 30), _rl_env('RL_PIXELTWIN_BUY_STEAM_WINDOW', 86400)],
        'pixeltwin_buy_ip' => [_rl_env('RL_PIXELTWIN_BUY_IP_MAX', 80), _rl_env('RL_PIXELTWIN_BUY_IP_WINDOW', 86400)],
        'pixeltwin_poll_steam' => [_rl_env('RL_PIXELTWIN_POLL_STEAM_MAX', 900), _rl_env('RL_PIXELTWIN_POLL_STEAM_WINDOW', 900)],
        'pixeltwin_restore_code_ip' => [_rl_env('RL_PIXELTWIN_RESTORE_CODE_IP_MAX', 10), _rl_env('RL_PIXELTWIN_RESTORE_CODE_IP_WINDOW', 3600)],
        'pixeltwin_restore_code_email' => [_rl_env('RL_PIXELTWIN_RESTORE_CODE_EMAIL_MAX', 5), _rl_env('RL_PIXELTWIN_RESTORE_CODE_EMAIL_WINDOW', 3600)],
        'pixeltwin_restore_ip' => [_rl_env('RL_PIXELTWIN_RESTORE_IP_MAX', 30), _rl_env('RL_PIXELTWIN_RESTORE_IP_WINDOW', 3600)],
        'pixeltwin_restore_email' => [_rl_env('RL_PIXELTWIN_RESTORE_EMAIL_MAX', 15), _rl_env('RL_PIXELTWIN_RESTORE_EMAIL_WINDOW', 3600)],
        // Gift codes. Redeeming is held low per player and per address so guessing a 12-letter code is hopeless.
        'pixeltwin_gift_redeem_player' => [_rl_env('RL_PIXELTWIN_GIFT_REDEEM_PLAYER_MAX', 10), _rl_env('RL_PIXELTWIN_GIFT_REDEEM_PLAYER_WINDOW', 3600)],
        'pixeltwin_gift_redeem_ip' => [_rl_env('RL_PIXELTWIN_GIFT_REDEEM_IP_MAX', 20), _rl_env('RL_PIXELTWIN_GIFT_REDEEM_IP_WINDOW', 3600)],
        'pixeltwin_gift_checkout_ip' => [_rl_env('RL_PIXELTWIN_GIFT_CHECKOUT_IP_MAX', 20), _rl_env('RL_PIXELTWIN_GIFT_CHECKOUT_IP_WINDOW', 3600)],
        // The thanks page asks every few seconds until the payment is recorded.
        'pixeltwin_gift_code_ip' => [_rl_env('RL_PIXELTWIN_GIFT_CODE_IP_MAX', 120), _rl_env('RL_PIXELTWIN_GIFT_CODE_IP_WINDOW', 900)],

        // Slow Sunday Games store. A game waiting on a payment polls status every 3 seconds, 300 calls per 15 minutes.
        'slowsunday_price_ip' => [_rl_env('RL_SLOWSUNDAY_PRICE_IP_MAX', 300), _rl_env('RL_SLOWSUNDAY_PRICE_IP_WINDOW', 900)],
        'slowsunday_checkout_ip' => [_rl_env('RL_SLOWSUNDAY_CHECKOUT_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_CHECKOUT_IP_WINDOW', 3600)],
        'slowsunday_bundle_checkout_ip' => [_rl_env('RL_SLOWSUNDAY_BUNDLE_CHECKOUT_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_BUNDLE_CHECKOUT_IP_WINDOW', 3600)],
        // The bundle's thanks page asks every few seconds until the payment is recorded.
        'slowsunday_bundle_status_ip' => [_rl_env('RL_SLOWSUNDAY_BUNDLE_STATUS_IP_MAX', 120), _rl_env('RL_SLOWSUNDAY_BUNDLE_STATUS_IP_WINDOW', 900)],
        'slowsunday_status_install' => [_rl_env('RL_SLOWSUNDAY_STATUS_INSTALL_MAX', 600), _rl_env('RL_SLOWSUNDAY_STATUS_INSTALL_WINDOW', 900)],
        'slowsunday_status_ip' => [_rl_env('RL_SLOWSUNDAY_STATUS_IP_MAX', 1800), _rl_env('RL_SLOWSUNDAY_STATUS_IP_WINDOW', 900)],
        'slowsunday_restore_code_ip' => [_rl_env('RL_SLOWSUNDAY_RESTORE_CODE_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_RESTORE_CODE_IP_WINDOW', 3600)],
        'slowsunday_restore_code_email' => [_rl_env('RL_SLOWSUNDAY_RESTORE_CODE_EMAIL_MAX', 5), _rl_env('RL_SLOWSUNDAY_RESTORE_CODE_EMAIL_WINDOW', 3600)],
        'slowsunday_restore_ip' => [_rl_env('RL_SLOWSUNDAY_RESTORE_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_RESTORE_IP_WINDOW', 3600)],
        'slowsunday_restore_email' => [_rl_env('RL_SLOWSUNDAY_RESTORE_EMAIL_MAX', 15), _rl_env('RL_SLOWSUNDAY_RESTORE_EMAIL_WINDOW', 3600)],
        // Giveaway codes. Held low per copy and per address so guessing a 12-letter code is hopeless.
        'slowsunday_redeem_ip' => [_rl_env('RL_SLOWSUNDAY_REDEEM_IP_MAX', 20), _rl_env('RL_SLOWSUNDAY_REDEEM_IP_WINDOW', 3600)],
        'slowsunday_redeem_install' => [_rl_env('RL_SLOWSUNDAY_REDEEM_INSTALL_MAX', 10), _rl_env('RL_SLOWSUNDAY_REDEEM_INSTALL_WINDOW', 3600)],
        'slowsunday_creator_apply_ip' => [_rl_env('RL_SLOWSUNDAY_CREATOR_APPLY_IP_MAX', 5), _rl_env('RL_SLOWSUNDAY_CREATOR_APPLY_IP_WINDOW', 3600)],
        'slowsunday_creator_code_ip' => [_rl_env('RL_SLOWSUNDAY_CREATOR_CODE_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_CREATOR_CODE_IP_WINDOW', 900)],
        'slowsunday_creator_code_email' => [_rl_env('RL_SLOWSUNDAY_CREATOR_CODE_EMAIL_MAX', 3), _rl_env('RL_SLOWSUNDAY_CREATOR_CODE_EMAIL_WINDOW', 900)],
        // Wrong sign-in codes a day: past the email's limit its live code is burned and no new one is sent, so a 6-digit code cannot be guessed over months.
        'slowsunday_creator_signin_email' => [_rl_env('RL_SLOWSUNDAY_CREATOR_SIGNIN_EMAIL_MAX', 10), _rl_env('RL_SLOWSUNDAY_CREATOR_SIGNIN_EMAIL_WINDOW', 86400)],
        'slowsunday_creator_signin_ip' => [_rl_env('RL_SLOWSUNDAY_CREATOR_SIGNIN_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_CREATOR_SIGNIN_IP_WINDOW', 86400)],
        'slowsunday_links_ip' => [_rl_env('RL_SLOWSUNDAY_LINKS_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_LINKS_IP_WINDOW', 3600)],
        'slowsunday_links_email' => [_rl_env('RL_SLOWSUNDAY_LINKS_EMAIL_MAX', 3), _rl_env('RL_SLOWSUNDAY_LINKS_EMAIL_WINDOW', 3600)],
        'slowsunday_send_link_ip' => [_rl_env('RL_SLOWSUNDAY_SEND_LINK_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_SEND_LINK_IP_WINDOW', 3600)],
        'slowsunday_send_link_email' => [_rl_env('RL_SLOWSUNDAY_SEND_LINK_EMAIL_MAX', 3), _rl_env('RL_SLOWSUNDAY_SEND_LINK_EMAIL_WINDOW', 3600)],
        'slowsunday_visit_ip' => [_rl_env('RL_SLOWSUNDAY_VISIT_IP_MAX', 120), _rl_env('RL_SLOWSUNDAY_VISIT_IP_WINDOW', 900)],
        'slowsunday_unsubscribe_ip' => [_rl_env('RL_SLOWSUNDAY_UNSUBSCRIBE_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_UNSUBSCRIBE_IP_WINDOW', 3600)],
        'slowsunday_subscribe_ip' => [_rl_env('RL_SLOWSUNDAY_SUBSCRIBE_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_SUBSCRIBE_IP_WINDOW', 3600)],
        'slowsunday_subscribe_email' => [_rl_env('RL_SLOWSUNDAY_SUBSCRIBE_EMAIL_MAX', 3), _rl_env('RL_SLOWSUNDAY_SUBSCRIBE_EMAIL_WINDOW', 3600)],
        'slowsunday_free_weekend_ip' => [_rl_env('RL_SLOWSUNDAY_FREE_WEEKEND_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_FREE_WEEKEND_IP_WINDOW', 3600)],
        'slowsunday_free_weekend_email' => [_rl_env('RL_SLOWSUNDAY_FREE_WEEKEND_EMAIL_MAX', 3), _rl_env('RL_SLOWSUNDAY_FREE_WEEKEND_EMAIL_WINDOW', 3600)],
        'slowsunday_itch_redeem_ip' => [_rl_env('RL_SLOWSUNDAY_ITCH_REDEEM_IP_MAX', 10), _rl_env('RL_SLOWSUNDAY_ITCH_REDEEM_IP_WINDOW', 3600)],
        'slowsunday_itch_redeem_email' => [_rl_env('RL_SLOWSUNDAY_ITCH_REDEEM_EMAIL_MAX', 5), _rl_env('RL_SLOWSUNDAY_ITCH_REDEEM_EMAIL_WINDOW', 3600)],
        'slowsunday_confirm_ip' => [_rl_env('RL_SLOWSUNDAY_CONFIRM_IP_MAX', 30), _rl_env('RL_SLOWSUNDAY_CONFIRM_IP_WINDOW', 3600)],
        'slowsunday_download_ip' => [_rl_env('RL_SLOWSUNDAY_DOWNLOAD_IP_MAX', 20), _rl_env('RL_SLOWSUNDAY_DOWNLOAD_IP_WINDOW', 3600)],
        // A game reports every 5 minutes, 12 an hour, and the per-IP limit leaves room for a household or school sharing one address.
        'slowsunday_play_ip' => [_rl_env('RL_SLOWSUNDAY_PLAY_IP_MAX', 240), _rl_env('RL_SLOWSUNDAY_PLAY_IP_WINDOW', 3600)],
        'slowsunday_play_player' => [_rl_env('RL_SLOWSUNDAY_PLAY_PLAYER_MAX', 40), _rl_env('RL_SLOWSUNDAY_PLAY_PLAYER_WINDOW', 3600)],
        'slowsunday_scores_ip' => [_rl_env('RL_SLOWSUNDAY_SCORES_IP_MAX', 60), _rl_env('RL_SLOWSUNDAY_SCORES_IP_WINDOW', 3600)],
        'slowsunday_scores_player' => [_rl_env('RL_SLOWSUNDAY_SCORES_PLAYER_MAX', 30), _rl_env('RL_SLOWSUNDAY_SCORES_PLAYER_WINDOW', 3600)],

        // Mobile sync. Each phone has its own push allowance, so the per-address one is wide enough for several phones on one office connection.
        'sync_push' => [_rl_env('RL_SYNC_PUSH_MAX', 600), _rl_env('RL_SYNC_PUSH_WINDOW', 900)],
        'sync_push_device' => [_rl_env('RL_SYNC_PUSH_DEVICE_MAX', 120), _rl_env('RL_SYNC_PUSH_DEVICE_WINDOW', 900)],
        'sync_redeem' => [_rl_env('RL_SYNC_REDEEM_MAX', 30), _rl_env('RL_SYNC_REDEEM_WINDOW', 900)],
        'sync_pair' => [_rl_env('RL_SYNC_PAIR_MAX', 30), _rl_env('RL_SYNC_PAIR_WINDOW', 900)],
        'sync_claim' => [_rl_env('RL_SYNC_CLAIM_MAX', 10), _rl_env('RL_SYNC_CLAIM_WINDOW', 900)],
        // The sync endpoints need no license, so the daily caps on new copies of the books and on pushed items bound what one address can store.
        'sync_push_daily' => [_rl_env('RL_SYNC_PUSH_DAILY_MAX', 1000), _rl_env('RL_SYNC_PUSH_DAILY_WINDOW', 86400)],
        'sync_snapshot' => [_rl_env('RL_SYNC_SNAPSHOT_MAX', 60), _rl_env('RL_SYNC_SNAPSHOT_WINDOW', 900)],
        'sync_snapshot_new' => [_rl_env('RL_SYNC_SNAPSHOT_NEW_MAX', 20), _rl_env('RL_SYNC_SNAPSHOT_NEW_WINDOW', 86400)],
        'sync_receiver' => [_rl_env('RL_SYNC_RECEIVER_MAX', 30), _rl_env('RL_SYNC_RECEIVER_WINDOW', 900)],

        // Shopify app. Only failed pairing claims count, so guessing a 6-character code is what is slowed down.
        'shopify_pair_claim' => [_rl_env('RL_SHOPIFY_PAIR_CLAIM_MAX', 10), _rl_env('RL_SHOPIFY_PAIR_CLAIM_WINDOW', 900)],
        'shopify_desktop' => [_rl_env('RL_SHOPIFY_DESKTOP_MAX', 3000), _rl_env('RL_SHOPIFY_DESKTOP_WINDOW', 3600)],
        'shopify_session' => [_rl_env('RL_SHOPIFY_SESSION_MAX', 600), _rl_env('RL_SHOPIFY_SESSION_WINDOW', 900)],

        // Salla app (read-me/Salla-app.md). Only failed pairing claims count, as for Shopify.
        'salla_pair_claim' => [_rl_env('RL_SALLA_PAIR_CLAIM_MAX', 10), _rl_env('RL_SALLA_PAIR_CLAIM_WINDOW', 900)],
        'salla_desktop' => [_rl_env('RL_SALLA_DESKTOP_MAX', 1000), _rl_env('RL_SALLA_DESKTOP_WINDOW', 3600)],

        // Square and Qonto connections (read-me/Bank-and-sales-feeds.md). The desktop polls a sign-in every 3 seconds for up to 30 minutes, which is 600 polls.
        'feeds_connect_ip' => [_rl_env('RL_FEEDS_CONNECT_IP_MAX', 30), _rl_env('RL_FEEDS_CONNECT_IP_WINDOW', 3600)],
        'feeds_poll' => [_rl_env('RL_FEEDS_POLL_MAX', 900), _rl_env('RL_FEEDS_POLL_WINDOW', 1800)],
        'feeds_read' => [_rl_env('RL_FEEDS_READ_MAX', 3000), _rl_env('RL_FEEDS_READ_WINDOW', 3600)],

        // The free web receipt scanner. The per-visitor and site-wide daily caps stay in
        // config/pricing.php, since they are what the marketing pages quote.
        'web_receipt_ip' => [_rl_env('RL_WEB_RECEIPT_IP_MAX', 200), _rl_env('RL_WEB_RECEIPT_IP_WINDOW', 86400)],
        'web_receipt_export' => [_rl_env('RL_WEB_RECEIPT_EXPORT_MAX', 120), _rl_env('RL_WEB_RECEIPT_EXPORT_WINDOW', 900)],

        'profit_analyzer' => [_rl_env('RL_PROFIT_ANALYZER_MAX', 5), _rl_env('RL_PROFIT_ANALYZER_WINDOW', 86400)],
        'profit_analyzer_email' => [_rl_env('RL_PROFIT_ANALYZER_EMAIL_MAX', 5), _rl_env('RL_PROFIT_ANALYZER_EMAIL_WINDOW', 3600)],

        // Catch-up bookkeeping reads files with the model before anyone pays, so jobs and files are capped per visitor and files site-wide.
        'catchup_jobs' => [_rl_env('RL_CATCHUP_JOBS_MAX', 4), _rl_env('RL_CATCHUP_JOBS_WINDOW', 86400)],
        'catchup_files' => [_rl_env('RL_CATCHUP_FILES_MAX', 80), _rl_env('RL_CATCHUP_FILES_WINDOW', 86400)],
        'catchup_files_site' => [_rl_env('RL_CATCHUP_FILES_SITE_MAX', 600), _rl_env('RL_CATCHUP_FILES_SITE_WINDOW', 86400)],
        'catchup_requests' => [_rl_env('RL_CATCHUP_REQUESTS_MAX', 600), _rl_env('RL_CATCHUP_REQUESTS_WINDOW', 3600)],
        'catchup_checkout' => [_rl_env('RL_CATCHUP_CHECKOUT_MAX', 12), _rl_env('RL_CATCHUP_CHECKOUT_WINDOW', 3600)],
        'catchup_email' => [_rl_env('RL_CATCHUP_EMAIL_MAX', 5), _rl_env('RL_CATCHUP_EMAIL_WINDOW', 3600)],

        // Shared by every free tool's "email me these results" box (api/tool-email.php).
        'tool_email' => [_rl_env('RL_TOOL_EMAIL_MAX', 5), _rl_env('RL_TOOL_EMAIL_WINDOW', 3600)],

        // The app's Create Company email field, which subscribes with no confirmation email, so a script cannot fill the list from one address.
        'onboarding_subscribe_ip' => [_rl_env('RL_ONBOARDING_SUBSCRIBE_IP_MAX', 10), _rl_env('RL_ONBOARDING_SUBSCRIBE_IP_WINDOW', 3600)],
        // One company is created with one address, so 20 a day is plenty for an office, while a script running all day gets 20 strangers into the series and not 240.
        'onboarding_subscribe_ip_daily' => [_rl_env('RL_ONBOARDING_SUBSCRIBE_IP_DAILY_MAX', 20), _rl_env('RL_ONBOARDING_SUBSCRIBE_IP_DAILY_WINDOW', 86400)],

        // Sign in and anything that emails a code. Five wrong tries in fifteen minutes.
        'admin_login' => [_rl_env('RL_ADMIN_LOGIN_MAX', 5), _rl_env('RL_ADMIN_LOGIN_WINDOW', 900)],
        'admin_2fa' => [_rl_env('RL_ADMIN_2FA_MAX', 5), _rl_env('RL_ADMIN_2FA_WINDOW', 900)],
        'community_login' => [_rl_env('RL_COMMUNITY_LOGIN_MAX', 5), _rl_env('RL_COMMUNITY_LOGIN_WINDOW', 900)],
        'community_password_reset' => [_rl_env('RL_COMMUNITY_PASSWORD_RESET_MAX', 5), _rl_env('RL_COMMUNITY_PASSWORD_RESET_WINDOW', 900)],
        'community_password_reset_email' => [_rl_env('RL_COMMUNITY_PASSWORD_RESET_EMAIL_MAX', 3), _rl_env('RL_COMMUNITY_PASSWORD_RESET_EMAIL_WINDOW', 3600)],
        'community_email_change' => [_rl_env('RL_COMMUNITY_EMAIL_CHANGE_MAX', 5), _rl_env('RL_COMMUNITY_EMAIL_CHANGE_WINDOW', 3600)],
        // The sign-up code never expires, so guesses are also capped per day, which keeps a million codes out of reach.
        'community_verify_code' => [_rl_env('RL_COMMUNITY_VERIFY_CODE_MAX', 5), _rl_env('RL_COMMUNITY_VERIFY_CODE_WINDOW', 900)],
        'community_verify_code_daily' => [_rl_env('RL_COMMUNITY_VERIFY_CODE_DAILY_MAX', 20), _rl_env('RL_COMMUNITY_VERIFY_CODE_DAILY_WINDOW', 86400)],

        // Anything else a stranger can make us send email for.
        'community_register' => [_rl_env('RL_COMMUNITY_REGISTER_MAX', 5), _rl_env('RL_COMMUNITY_REGISTER_WINDOW', 3600)],
        'community_resend_verification' => [_rl_env('RL_COMMUNITY_RESEND_VERIFICATION_MAX', 3), _rl_env('RL_COMMUNITY_RESEND_VERIFICATION_WINDOW', 900)],
        'community_resend_key' => [_rl_env('RL_COMMUNITY_RESEND_KEY_MAX', 3), _rl_env('RL_COMMUNITY_RESEND_KEY_WINDOW', 3600)],
        'community_report' => [_rl_env('RL_COMMUNITY_REPORT_MAX', 10), _rl_env('RL_COMMUNITY_REPORT_WINDOW', 3600)],
        'contact_form' => [_rl_env('RL_CONTACT_FORM_MAX', 3), _rl_env('RL_CONTACT_FORM_WINDOW', 600)],

        // Telemetry and crash uploads, which keep their own counters in temp files.
        'telemetry_upload_premium' => [_rl_env('RL_TELEMETRY_UPLOAD_PREMIUM_MAX', 100), _rl_env('RL_TELEMETRY_UPLOAD_PREMIUM_WINDOW', 3600)],
        'telemetry_upload_free' => [_rl_env('RL_TELEMETRY_UPLOAD_FREE_MAX', 30), _rl_env('RL_TELEMETRY_UPLOAD_FREE_WINDOW', 3600)],
        'telemetry_upload_free_ip' => [_rl_env('RL_TELEMETRY_UPLOAD_FREE_IP_MAX', 120), _rl_env('RL_TELEMETRY_UPLOAD_FREE_IP_WINDOW', 3600)],
        'crash_upload_premium' => [_rl_env('RL_CRASH_UPLOAD_PREMIUM_MAX', 60), _rl_env('RL_CRASH_UPLOAD_PREMIUM_WINDOW', 3600)],
        'crash_upload_free' => [_rl_env('RL_CRASH_UPLOAD_FREE_MAX', 20), _rl_env('RL_CRASH_UPLOAD_FREE_WINDOW', 3600)],
        'crash_upload_free_ip' => [_rl_env('RL_CRASH_UPLOAD_FREE_IP_MAX', 120), _rl_env('RL_CRASH_UPLOAD_FREE_IP_WINDOW', 3600)],

        // Community posting, per user.
        'community_post_short' => [_rl_env('RL_COMMUNITY_POST_SHORT_MAX', 1), _rl_env('RL_COMMUNITY_POST_SHORT_WINDOW', 300)],
        'community_post_long' => [_rl_env('RL_COMMUNITY_POST_LONG_MAX', 5), _rl_env('RL_COMMUNITY_POST_LONG_WINDOW', 3600)],
        'community_comment_short' => [_rl_env('RL_COMMUNITY_COMMENT_SHORT_MAX', 3), _rl_env('RL_COMMUNITY_COMMENT_SHORT_WINDOW', 300)],
        'community_comment_long' => [_rl_env('RL_COMMUNITY_COMMENT_LONG_MAX', 20), _rl_env('RL_COMMUNITY_COMMENT_LONG_WINDOW', 3600)],
        'community_comment_edit' => [_rl_env('RL_COMMUNITY_COMMENT_EDIT_MAX', 10), _rl_env('RL_COMMUNITY_COMMENT_EDIT_WINDOW', 3600)],

        // Mention emails, per member: in one post and its comments, and across the whole forum in an hour.
        'community_mention_email_post' => [_rl_env('RL_COMMUNITY_MENTION_EMAIL_POST_MAX', 10), _rl_env('RL_COMMUNITY_MENTION_EMAIL_POST_WINDOW', 86400)],
        'community_mention_email' => [_rl_env('RL_COMMUNITY_MENTION_EMAIL_MAX', 30), _rl_env('RL_COMMUNITY_MENTION_EMAIL_WINDOW', 3600)],

        // The public API, counted per key per minute and advertised in the account endpoint.
        'api_v1_per_minute' => [_rl_env('RL_API_V1_PER_MINUTE_MAX', 120), _rl_env('RL_API_V1_PER_MINUTE_WINDOW', 60)],

        // Creates are counted per company rather than per key, and counted whatever happens to the object, because that is what bounds storage.
        'api_v1_creates_per_day' => [_rl_env('RL_API_V1_CREATES_PER_DAY_MAX', 5000), _rl_env('RL_API_V1_CREATES_PER_DAY_WINDOW', 86400)],
        'api_account_create_ip' => [_rl_env('RL_API_ACCOUNT_CREATE_IP_MAX', 10), _rl_env('RL_API_ACCOUNT_CREATE_IP_WINDOW', 86400)],
        'api_key_create_ip' => [_rl_env('RL_API_KEY_CREATE_IP_MAX', 30), _rl_env('RL_API_KEY_CREATE_IP_WINDOW', 86400)],

        // The desktop reads its trial once per launch, so this only stops a script hammering it.
        'premium_trial_status_ip' => [_rl_env('RL_PREMIUM_TRIAL_STATUS_IP_MAX', 60), _rl_env('RL_PREMIUM_TRIAL_STATUS_IP_WINDOW', 3600)],
        // The Refer a friend window reads its link when it opens and a free copy checks once per launch, so this only stops a script making links.
        'refer_status_ip' => [_rl_env('RL_REFER_STATUS_IP_MAX', 60), _rl_env('RL_REFER_STATUS_IP_WINDOW', 3600)],

        // The partner kit: member claims and their resends, checkout codes, signed agreements, member list uploads and bulk key emails.
        'partner_claim_ip' => [_rl_env('RL_PARTNER_CLAIM_IP_MAX', 10), _rl_env('RL_PARTNER_CLAIM_IP_WINDOW', 3600)],
        'partner_claim_resend' => [_rl_env('RL_PARTNER_CLAIM_RESEND_MAX', 3), _rl_env('RL_PARTNER_CLAIM_RESEND_WINDOW', 3600)],
        'checkout_code_ip' => [_rl_env('RL_CHECKOUT_CODE_IP_MAX', 20), _rl_env('RL_CHECKOUT_CODE_IP_WINDOW', 3600)],
        'dpa_sign_ip' => [_rl_env('RL_DPA_SIGN_IP_MAX', 5), _rl_env('RL_DPA_SIGN_IP_WINDOW', 3600)],
        'partner_list_upload' => [_rl_env('RL_PARTNER_LIST_UPLOAD_MAX', 20), _rl_env('RL_PARTNER_LIST_UPLOAD_WINDOW', 3600)],
        'key_order_email' => [_rl_env('RL_KEY_ORDER_EMAIL_MAX', 300), _rl_env('RL_KEY_ORDER_EMAIL_WINDOW', 86400)],

        // A stranger types the address the download link goes to, so the per-address ceiling is what stops the form flooding someone else's inbox.
        'download_link_email_ip' => [_rl_env('RL_DOWNLOAD_LINK_EMAIL_IP_MAX', 5), _rl_env('RL_DOWNLOAD_LINK_EMAIL_IP_WINDOW', 3600)],
        'download_link_email_to' => [_rl_env('RL_DOWNLOAD_LINK_EMAIL_TO_MAX', 2), _rl_env('RL_DOWNLOAD_LINK_EMAIL_TO_WINDOW', 86400)],
    ];

    $limits = [];
    foreach ($table as $name => [$max, $window]) {
        $limits[$name] = ['max' => $max, 'window' => $window];
    }

    return $limits;
}

/**
 * @return array{max: int, window: int}
 */
function rate_limit(string $name): array
{
    $limits = rate_limits();
    if (!isset($limits[$name])) {
        // A name that is not defined would otherwise mean no limit at all, so fail closed on a
        // tight default and leave a trace.
        error_log('Unknown rate limit name: ' . $name);
        return ['max' => 5, 'window' => 900];
    }

    return $limits[$name];
}

function rate_limit_max(string $name): int
{
    return rate_limit($name)['max'];
}

function rate_limit_window(string $name): int
{
    return rate_limit($name)['window'];
}
