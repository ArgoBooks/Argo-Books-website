<?php
// User Activity tab body, included by admin/app-stats/index.php inside the
// #user-activity tab. Admin auth + page chrome are handled by the host page.
//
// Telemetry lives in JSON files, NOT the database. New uploads land in
// data-logs/telemetry/; the legacy data-logs/ root is still read during the
// transition. Files are named argo_data_{tier}_{date}_{rand}.json and each is
// tagged at the top level with {tier, authId} by api/data/upload.php. This tab
// groups every file by user, shows what each user did, and lets you delete a
// user's files (e.g. your own test installs) one card at a time.

// Direct-access guard. This partial is only valid when included by its parent page (app- stats/index.php), which starts the session and verifies the admin login.
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../../founder_identity.php';      // is_founder_auth_id()
require_once __DIR__ . '/../../country_names.php';         // country_name()
require_once __DIR__ . '/../../telemetry_environment.php'; // is_other_environment_auth_id()
// ua_describe_event() / ua_is_warning() / ua_unwrap_event(). Shared with
// download-user.php so the CSV export says the same thing this timeline does.
require_once __DIR__ . '/user-activity-events.php';
require_once __DIR__ . '/telemetry-dedupe.php';       // telemetry_is_duplicate_event()
require_once __DIR__ . '/telemetry-time.php';         // telemetry_ts_seconds()
require_once __DIR__ . '/user-activity-files.php'; // ua_collect_files()
require_once __DIR__ . '/os-name.php';             // telemetry_os_name()

if (!function_exists('ua_set_language')) {
    // Newest wins: files are read in name order, not event order. Language comes from
    // the company profile and from switching it in settings, whichever is later.
    function ua_set_language(array &$u, $language, $ts): void {
        if (!is_string($language) || $language === '') return;
        $ts = $ts === false ? 0 : (int)$ts;
        if ($u['languageTs'] !== null && $ts < $u['languageTs']) return;
        $u['language']   = $language;
        $u['languageTs'] = $ts;
    }
}

// Tier and date range come from the page-level control bar, so this tab shows the same slice as the charts. Defaulted here so the partial still renders if it's ever included without them.
$ua_tierFilter   = $tierFilter ?? 'all';
$ua_rangeStartTs = $rangeStartTs ?? null;
$ua_rangeEndTs   = $rangeEndTs ?? PHP_INT_MAX;

// Collected by basename, so a file in both the current folder and the legacy root counts once.
$ua_files = ua_collect_files();

// ---- Aggregate per authId ---------------------------------------------------
$ua_users = []; // authId => aggregate

// This tab reads the files in its own pass, so it needs its own seen-set rather
// than sharing index.php's. See telemetry-dedupe.php for why duplicates exist.
$ua_seenEventIds = [];

// Installs whose premium came from another environment's subscription, counted so
// the page can say they were left out rather than silently dropping them.
$ua_otherEnvUsers = [];
// device authId => subscription authId, for installs seen on both sides of an upgrade.
$ua_identityLinks = [];
// Name the environment rather than saying "another" one: on the live site what gets
// hidden is sandbox, and on dev it is production.
$ua_otherEnvLabel = current_environment() === 'production' ? 'sandbox' : 'production';

foreach ($ua_files as $name => $path) {
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') continue;
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['events']) || !is_array($d['events'])) continue;

    $tier   = $d['tier'] ?? 'premium';
    $authId = $d['authId'] ?? '(no authId)';
    $geo    = $d['geoLocation'] ?? [];

    // The one place the founder's own installs are visible, badged. Every other read skips them so they never reach a real-user number.
    $isFounder = is_founder_auth_id($authId);

    // Sandbox is the one thing it does not show, since the upload endpoint authenticates a licence without checking its environment, so a test looks like a customer.
    if (is_other_environment_auth_id($authId)) {
        $ua_otherEnvUsers[$authId] = true;
        continue;
    }

    // Page-level tier filter.
    if ($ua_tierFilter !== 'all' && $tier !== $ua_tierFilter) {
        continue;
    }

    if (!isset($ua_users[$authId])) {
        $ua_users[$authId] = [
            'tier'      => $tier,
            'authId'    => $authId,
            'isFounder' => $isFounder,
            'platforms' => [],
            'versions'  => [],
            'country'   => geo_country_name($geo),
            'region'    => $geo['region'] ?? '',
            'timezone'  => $geo['timezone'] ?? '',
            'language'  => null,
            'languageTs'=> null, // when 'language' was set, so the newest wins across files
            'first'     => null,
            'last'      => null,
            'sessions'  => 0,
            'unclean'   => 0,     // sessions that ended without a clean shutdown
            'events'    => 0,
            'errors'    => 0,
            'warnings'  => 0,    // severity=Warning events, counted apart from errors
            'company'   => null, // most recent non-sample CompanyProfile, shown on the card
            'companyTs' => null,
            'triedSample' => false,
            'timeline'  => [],   // every event: ['ts','type','text']
            'files'     => [],
        ];
    }
    // Upgrading swaps the identity an upload authenticates with, so one person arrives as a device
    // and later as a subscription. The upload that carried both says which install it was.
    if (!empty($d['deviceAuthId']) && $d['deviceAuthId'] !== $authId) {
        $ua_identityLinks[$d['deviceAuthId']] = $authId;
    }

    $u =& $ua_users[$authId];
    $u['files'][] = $name;
    if (!empty($d['platform'])) {
        $ua_os = telemetry_os_name($d['platform'], $d['osVersion'] ?? null);
        // An older upload names only the platform, and must not replace a version a newer one already gave.
        if ($ua_os !== $d['platform'] || !isset($u['platforms'][$d['platform']])) {
            $u['platforms'][$d['platform']] = $ua_os;
        }
    }
    if (!empty($d['appVersion'])) $u['versions'][$d['appVersion']] = true;
    if (empty($u['country'])  && geo_country_name($geo) !== '') $u['country'] = geo_country_name($geo);
    if (empty($u['region'])   && !empty($geo['region']))   $u['region']   = $geo['region'];
    if (empty($u['timezone']) && !empty($geo['timezone'])) $u['timezone'] = $geo['timezone'];

    foreach ($d['events'] as $ev) {
        // A re-uploaded event is the same action, not a second one. This is what
        // stops a single tutorial skip rendering as three at the same timestamp.
        if (telemetry_is_duplicate_event($ev, $authId, $ua_seenEventIds)) {
            continue;
        }

        // Normalize the compact format's nesting before reading any field. The dedupe
        // check above already does this internally; everything below it needs it too.
        $ev = ua_unwrap_event($ev);

        $ts = telemetry_ts_seconds($ev['timestamp'] ?? null);

        // The business names the card whatever the date range, because the app reports it only when a company is opened.
        $ua_type = $ev['dataType'] ?? '';
        if ($ua_type === 'CompanyProfile' && empty($ev['isSample'])) {
            $ua_profileTs = $ts === false ? 0 : $ts;
            if ($u['companyTs'] === null || $ua_profileTs >= $u['companyTs']) {
                $u['company']   = $ev;
                $u['companyTs'] = $ua_profileTs;
            }
        }
        if (($ua_type === 'FeatureUsage' && ($ev['featureName'] ?? '') === 'SampleCompanyOpened')
            || ($ua_type === 'CompanyProfile' && !empty($ev['isSample']))) {
            $u['triedSample'] = true;
        }

        // Page-level date range. An event we can't date is kept, matching how
        // the crash tab treats undated reports.
        if ($ts !== false) {
            if ($ts > $ua_rangeEndTs || ($ua_rangeStartTs !== null && $ts < $ua_rangeStartTs)) {
                continue;
            }
        }

        $u['events']++;
        if ($ts !== false) {
            if ($u['first'] === null || $ts < $u['first']) $u['first'] = $ts;
            if ($u['last']  === null || $ts > $u['last'])  $u['last']  = $ts;
        }

        switch ($ev['dataType'] ?? '') {
            case 'Session':
                if (($ev['action'] ?? '') === 'SessionStart') {
                    $u['sessions']++;
                    ua_set_language($u, $ev['language'] ?? null, $ts);
                } elseif (array_key_exists('clean', $ev) && $ev['clean'] === false) {
                    $u['unclean']++;
                }
                break;
            case 'Error':
                if (ua_is_warning($ev)) {
                    $u['warnings']++;
                } else {
                    $u['errors']++;
                }
                break;
            case 'CompanyProfile':
                ua_set_language($u, $ev['language'] ?? null, $ts);
                break;
            case 'FeatureUsage':
                if (($ev['featureName'] ?? '') === 'LanguageChanged') {
                    ua_set_language($u, $ev['context'] ?? null, $ts);
                }
                break;
        }

        [$evType, $evText] = ua_describe_event($ev);
        $ua_row = ['ts' => ($ts !== false ? $ts : 0), 'type' => $evType, 'text' => $evText];
        // ua_fold_bursts() counts and times a run of calls from these rather than from the wording.
        if ($evType === 'api') {
            $ua_row['api'] = (string)($ev['apiName'] ?? 'Unknown');
            $ua_row['ok']  = array_key_exists('success', $ev) ? (bool)$ev['success'] : null;
            $ua_row['ms']  = (int)($ev['durationMs'] ?? 0);
        }
        $u['timeline'][] = $ua_row;
    }
    unset($u);
}

// Fold each install's pre-upgrade card into the subscription it became, so one person is one card.
foreach ($ua_identityLinks as $ua_deviceId => $ua_subId) {
    if (!isset($ua_users[$ua_deviceId], $ua_users[$ua_subId])) {
        continue;
    }

    $ua_from = $ua_users[$ua_deviceId];
    $ua_into =& $ua_users[$ua_subId];

    $ua_into['isFounder'] = $ua_into['isFounder'] || $ua_from['isFounder'];
    $ua_into['platforms'] += $ua_from['platforms'];
    $ua_into['versions']  += $ua_from['versions'];
    foreach (['country', 'region', 'timezone'] as $ua_field) {
        if (empty($ua_into[$ua_field]) && !empty($ua_from[$ua_field])) {
            $ua_into[$ua_field] = $ua_from[$ua_field];
        }
    }
    if ($ua_from['languageTs'] !== null && ($ua_into['languageTs'] === null || $ua_from['languageTs'] > $ua_into['languageTs'])) {
        $ua_into['language']   = $ua_from['language'];
        $ua_into['languageTs'] = $ua_from['languageTs'];
    }
    if ($ua_from['company'] !== null && ($ua_into['company'] === null || $ua_from['companyTs'] > $ua_into['companyTs'])) {
        $ua_into['company']   = $ua_from['company'];
        $ua_into['companyTs'] = $ua_from['companyTs'];
    }
    $ua_into['triedSample'] = $ua_into['triedSample'] || $ua_from['triedSample'];
    if ($ua_from['first'] !== null && ($ua_into['first'] === null || $ua_from['first'] < $ua_into['first'])) {
        $ua_into['first'] = $ua_from['first'];
    }
    if ($ua_from['last'] !== null && ($ua_into['last'] === null || $ua_from['last'] > $ua_into['last'])) {
        $ua_into['last'] = $ua_from['last'];
    }
    foreach (['sessions', 'unclean', 'events', 'errors', 'warnings'] as $ua_counter) {
        $ua_into[$ua_counter] += $ua_from[$ua_counter];
    }
    $ua_into['timeline'] = array_merge($ua_into['timeline'], $ua_from['timeline']);
    $ua_into['files']    = array_merge($ua_into['files'], $ua_from['files']);
    unset($ua_into);

    unset($ua_users[$ua_deviceId]);
}

// A user whose files hold no events in the range is not part of this view, but the card still lists every file, because deleting a user removes all of them.
$ua_users = array_filter($ua_users, function ($u) { return $u['events'] > 0; });

// What a premium install is running on: the subscription key behind it, and whether that key was redeemed rather than paid for.
$ua_subInfo = [];   // subscription_id => ['key' =>, 'batch' =>, 'isFreeKey' =>]
$ua_subIds  = [];
foreach ($ua_users as $ua_authId => $_ua_ignored) {
    if (strncmp($ua_authId, 'subscription:', 13) === 0) {
        $ua_subIds[] = substr($ua_authId, 13);
    }
}
if ($ua_subIds && isset($pdo)) {
    try {
        $ua_ph = implode(',', array_fill(0, count($ua_subIds), '?'));
        // Ordered by key id so that if a subscription ever carries more than one key row, the newest is the one left on the card: that is the key the install is actually running on.
        $ua_stmt = $pdo->prepare("
            SELECT s.subscription_id, s.payment_method, k.subscription_key, k.batch_label
            FROM premium_subscriptions s
            LEFT JOIN premium_subscription_keys k ON k.subscription_id = s.subscription_id
            WHERE s.subscription_id IN ($ua_ph)
              AND s.environment = ?
            ORDER BY k.id ASC
        ");
        $ua_stmt->execute(array_merge($ua_subIds, [current_environment()]));
        foreach ($ua_stmt->fetchAll(PDO::FETCH_ASSOC) as $ua_row) {
            $ua_subInfo[$ua_row['subscription_id']] = [
                'key'       => $ua_row['subscription_key'] ?? null,
                'batch'     => $ua_row['batch_label'] ?? null,
                'isFreeKey' => ($ua_row['payment_method'] ?? '') === 'free_key',
            ];
        }
    } catch (PDOException $e) {
        // Neither the key nor the badge is worth failing the page over. Without them
        // these users render as plain premium.
        error_log('user-activity subscription lookup failed: ' . $e->getMessage());
    }
}
foreach ($ua_users as $ua_authId => &$ua_u) {
    $ua_sid  = strncmp($ua_authId, 'subscription:', 13) === 0 ? substr($ua_authId, 13) : null;
    $ua_info = $ua_sid !== null ? ($ua_subInfo[$ua_sid] ?? null) : null;
    $ua_u['isKeyUser']  = $ua_info !== null && $ua_info['isFreeKey'];
    $ua_u['keyBatch']   = $ua_u['isKeyUser'] ? $ua_info['batch'] : null;
    // Shown only when it differs from the subscription id, which is the case for a key redeemed before the two became one value.
    $ua_key = $ua_info !== null ? $ua_info['key'] : null;
    $ua_u['licenseKey'] = ($ua_key !== null && $ua_key !== $ua_sid) ? $ua_key : null;
}
unset($ua_u);

// Where a free install came from. api/track-app-event.php stores the same device hash on the install's app_first_run row that upload.php files telemetry under.
$ua_deviceHashes = [];
foreach ($ua_users as $ua_authId => $_ua_ignored) {
    if (strncmp($ua_authId, 'device:', 7) === 0) {
        $ua_deviceHashes[] = substr($ua_authId, 7);
    }
}
$ua_referrals = [];   // device hash => ['link' =>, 'linkCode' =>, 'survey' =>, 'visitorId' =>, 'premium' =>]
if ($ua_deviceHashes && isset($pdo)) {
    try {
        require_once __DIR__ . '/../../config/survey_options.php';
        require_once __DIR__ . '/../../referral_categories.php';
        $ua_surveyLabels = [];
        foreach (get_survey_options() ?? [] as $ua_opt) {
            $ua_surveyLabels[$ua_opt['key']] = $ua_opt['label'];
        }

        $ua_ph = implode(',', array_fill(0, count($ua_deviceHashes), '?'));
        $ua_stmt = $pdo->prepare("
            SELECT JSON_UNQUOTE(JSON_EXTRACT(e.event_data, '$.device_hash')) AS device_hash,
                   e.visitor_id,
                   e.source_code, l.name AS source_name, l.category AS source_category,
                   e.source_survey_answer, e.source_survey_other_text
            FROM referral_events e
            LEFT JOIN referral_links l ON l.source_code = e.source_code
            WHERE e.event_type = 'app_first_run'
              AND e.environment = ?
              AND JSON_UNQUOTE(JSON_EXTRACT(e.event_data, '$.device_hash')) IN ($ua_ph)
            ORDER BY e.created_at ASC
        ");
        $ua_stmt->execute(array_merge([current_environment()], $ua_deviceHashes));
        foreach ($ua_stmt->fetchAll(PDO::FETCH_ASSOC) as $ua_row) {
            // A reinstall adds a second row. The first answer found for each part is
            // kept, so a later bare reinstall can't blank out a known source.
            $ua_ref =& $ua_referrals[$ua_row['device_hash']];
            $ua_ref ??= ['link' => null, 'linkCode' => null, 'survey' => null,
                         'visitorId' => null, 'premium' => null];
            $ua_ref['visitorId'] ??= $ua_row['visitor_id'] ?: null;
            if ($ua_ref['link'] === null && !empty($ua_row['source_code'])) {
                // A source code with no referral_links row has no category to show.
                $ua_ref['link']     = $ua_row['source_name'] !== null
                    ? referral_display_name($ua_row['source_category'], $ua_row['source_name'], $ua_row['source_code'])
                    : $ua_row['source_code'];
                $ua_ref['linkCode'] = $ua_row['source_code'];
            }
            if ($ua_ref['survey'] === null && !empty($ua_row['source_survey_answer'])) {
                $ua_answer = $ua_row['source_survey_answer'];
                $ua_ref['survey'] = $ua_surveyLabels[$ua_answer] ?? $ua_answer;
                if (!empty($ua_row['source_survey_other_text'])) {
                    $ua_ref['survey'] .= ': ' . $ua_row['source_survey_other_text'];
                }
            }
            unset($ua_ref);
        }

        // A purchase happens in a browser and is filed against a visitor id, so it never reaches the telemetry this tab is built from.
        $ua_visitorDevice = [];   // visitor id => device hash
        foreach ($ua_referrals as $ua_hash => $ua_r) {
            if (!empty($ua_r['visitorId'])) {
                $ua_visitorDevice[$ua_r['visitorId']] = $ua_hash;
            }
        }
        if ($ua_visitorDevice) {
            $ua_vids = array_keys($ua_visitorDevice);
            $ua_vph  = implode(',', array_fill(0, count($ua_vids), '?'));
            $ua_pstmt = $pdo->prepare("
                SELECT visitor_id, event_type, subscription_id, created_at
                FROM referral_events
                WHERE event_type IN ('premium_signup', 'premium_paid', 'premium_churned')
                  AND environment = ?
                  AND visitor_id IN ($ua_vph)
                ORDER BY created_at ASC
            ");
            $ua_pstmt->execute(array_merge([current_environment()], $ua_vids));
            foreach ($ua_pstmt->fetchAll(PDO::FETCH_ASSOC) as $ua_prow) {
                $ua_hash = $ua_visitorDevice[$ua_prow['visitor_id']] ?? null;
                if ($ua_hash === null) continue;
                $ua_p =& $ua_referrals[$ua_hash]['premium'];
                $ua_p ??= [];
                // Ordered oldest first, so the first of each type is the one that counts:
                // a renewal must not overwrite the date they originally paid.
                $ua_p[$ua_prow['event_type']] ??= [
                    'at'           => strtotime($ua_prow['created_at']) ?: null,
                    'subscription' => $ua_prow['subscription_id'] ?: null,
                ];
                unset($ua_p);
            }
        }
    } catch (PDOException $e) {
        error_log('user-activity referral lookup failed: ' . $e->getMessage());
    }

    // What each person said they came to do, and what they said on the way out. Read on
    // its own so that a problem here cannot take the referral lookup above with it.
    try {
        $ua_goalLabels = survey_choice_labels('goals');
        $ua_ph = implode(',', array_fill(0, count($ua_deviceHashes), '?'));
        $ua_gstmt = $pdo->prepare("
            SELECT JSON_UNQUOTE(JSON_EXTRACT(event_data, '$.device_hash')) AS device_hash,
                   survey_goal, survey_goal_other_text, exit_survey_answer, exit_survey_text
            FROM referral_events
            WHERE event_type = 'app_first_run'
              AND environment = ?
              AND JSON_UNQUOTE(JSON_EXTRACT(event_data, '$.device_hash')) IN ($ua_ph)
              AND (survey_goal IS NOT NULL OR exit_survey_answered_at IS NOT NULL)
            ORDER BY created_at ASC
        ");
        $ua_gstmt->execute(array_merge([current_environment()], $ua_deviceHashes));
        foreach ($ua_gstmt->fetchAll(PDO::FETCH_ASSOC) as $ua_row) {
            $ua_ref =& $ua_referrals[$ua_row['device_hash']];
            $ua_ref ??= ['link' => null, 'linkCode' => null, 'survey' => null,
                         'visitorId' => null, 'premium' => null];
            if (empty($ua_ref['goal']) && !empty($ua_row['survey_goal'])) {
                $ua_ref['goal'] = $ua_goalLabels[$ua_row['survey_goal']] ?? $ua_row['survey_goal'];
                if (!empty($ua_row['survey_goal_other_text'])) {
                    $ua_ref['goal'] .= ': ' . $ua_row['survey_goal_other_text'];
                }
            }
            // The closing question asks what they were hoping to do from the same goals list, and only of people who skipped the first one.
            if (empty($ua_ref['goal']) && !empty($ua_row['exit_survey_answer'])) {
                $ua_ref['goal'] = $ua_goalLabels[$ua_row['exit_survey_answer']] ?? $ua_row['exit_survey_answer'];
            }
            if (empty($ua_ref['blocker']) && !empty($ua_row['exit_survey_text'])) {
                $ua_ref['blocker'] = $ua_row['exit_survey_text'];
            }
            unset($ua_ref);
        }
    } catch (PDOException $e) {
        error_log('user-activity survey goal lookup failed: ' . $e->getMessage());
    }
}

// Most recent first, whatever the tier, so the list reads the same at every tier setting.
uasort($ua_users, fn($a, $b) => ($b['last'] ?? 0) <=> ($a['last'] ?? 0));

// Delete posts back to this tab with the current filters intact, so the page
// doesn't snap back to the default range after removing a user's files.
$ua_action = '?tab=user-activity&tier=' . urlencode($ua_tierFilter);
if (isset($selectedRange)) {
    $ua_action .= '&range=' . urlencode($selectedRange);
    if ($selectedRange === 'Custom Range' && isset($rangeStart, $rangeEnd)) {
        $ua_action .= '&start=' . urlencode($rangeStart->format('Y-m-d'))
                    . '&end=' . urlencode($rangeEnd->format('Y-m-d'));
    }
}

if (!function_exists('ua_fmt')) {
    // Printed as UTC and relabelled to the reader's timezone by the script in
    // admin_header.php. Telemetry timestamps arrive as UTC (Z-suffixed).
    function ua_fmt($ts, $withSeconds = false) {
        if (!$ts) return '—';
        return '<time data-epoch="' . (int)$ts . '"'
            . ($withSeconds ? ' data-epoch-seconds="1"' : '') . '>'
            . gmdate($withSeconds ? 'Y-m-d g:i:s a' : 'Y-m-d g:i a', (int)$ts) . ' UTC</time>';
    }
}

if (!function_exists('ua_business_title')) {
    // The app reports a business only from 2.0.12 and only once a company of the user's own is open, so a card without one says which case it is.
    function ua_business_title(array $u): array
    {
        if ($u['company'] !== null) {
            $name = trim((string)($u['company']['companyName'] ?? ''));
            return $name !== '' ? [$name, false] : ['Business with no name', true];
        }
        foreach (array_keys($u['versions']) as $version) {
            if (version_compare((string)$version, '2.0.12', '<')) {
                return ['Business not reported (app before 2.0.12)', true];
            }
        }
        return $u['triedSample'] ? ['Sample company only', true] : ['No business set up yet', true];
    }
}
?>
<style>
.ua-intro { color:var(--black); margin-bottom:1rem; }
.ua-card { border:1px solid #e5e7eb; border-radius:10px; padding:1rem 1.25rem; margin-bottom:1rem; background:#fff; }
.ua-card h3 { margin:0 0 .25rem; font-size:1.05rem; word-break:break-word; }
.ua-badge { display:inline-block; font-size:.7rem; font-weight:700; text-transform:uppercase; padding:2px 8px; border-radius:999px; margin-left:.5rem; vertical-align:middle; }
.ua-badge.free { background:#dbeafe; color:#1e40af; }
.ua-badge.premium { background:#fef3c7; color:#92400e; }
/* Premium via a redeemed key rather than a payment. Distinct from the premium
   badge because these users pay nothing recurring and are worth reading
   separately when judging what Premium usage actually costs. */
.ua-badge.keyuser { background:#dcfce7; color:#166534; }
/* The founder's own install. Deliberately loud so it can never be mistaken for a
   real user while reading the list. */
.ua-badge.founder { background:#7c3aed; color:#fff; }
.ua-meta { color:var(--black); font-size:.85rem; margin:.4rem 0; }
.ua-meta span { display:inline-block; margin-right:1.25rem; }
.ua-row { font-size:.85rem; margin:.25rem 0; }
.ua-row b { color:var(--black); }
.ua-key { font-family:monospace; font-size:.8rem; background:#f3f4f6; border:1px solid #e5e7eb; border-radius:5px; padding:1px 6px; user-select:all; }
/* Download sits left of Delete. Flex rather than the old bare float, because the
   delete form is block-level and would otherwise push the link onto its own line. */
.ua-del { float:right; display:flex; gap:8px; align-items:center; }
.ua-del button { background:#ef4444; color:#fff; border:0; border-radius:6px; padding:6px 12px; font-size:.8rem; cursor:pointer; }
.ua-del button:hover { background:#dc2626; }
/* Secondary to Delete: this one is safe to click, so it reads as a quiet action. */
.ua-dl { background:#f3f4f6; color:#374151; border:1px solid #d1d5db; border-radius:6px; padding:6px 12px; font-size:.8rem; text-decoration:none; white-space:nowrap; }
.ua-dl:hover { background:#e5e7eb; color:#111827; }
.ua-events { margin-top:.6rem; }
.ua-events > summary { cursor:pointer; font-size:.85rem; font-weight:600; color:#2563eb; }
.ua-timeline { margin-top:.5rem; max-height:340px; overflow-y:auto; border:1px solid #e5e7eb; border-radius:8px; }
.ua-evt { display:flex; gap:.75rem; padding:5px 12px; font-size:.78rem; border-bottom:1px solid #f3f4f6; }
.ua-evt:last-child { border-bottom:0; }
.ua-evt-ts { color:var(--black); font-family:monospace; white-space:nowrap; }
.ua-evt-text { color:var(--black); }
.ua-evt.error  .ua-evt-text { color:#b91c1c; font-family:monospace; }
.ua-evt.api    .ua-evt-text { color:#1d4ed8; }
.ua-evt.export .ua-evt-text { color:#0369a1; }
.ua-evt.feature .ua-evt-text { color:#047857; }
.ua-evt.session .ua-evt-text { color:var(--black); }
/* Force-quit / OS restart / power loss. Red like an error because it's worth
   noticing, but prose rather than the error rows' monospace: there's no code here. */
.ua-evt.unclean .ua-evt-text { color:#b91c1c; font-weight:600; }
.ua-unclean, .ua-err { color:#b91c1c; font-weight:700; }
/* Warnings are expected, handled conditions. Amber and prose, so they read as
   "worth knowing" rather than sitting in the error rows' red monospace. */
.ua-evt.warning .ua-evt-text { color:#b45309; }
.ua-warn { color:#b45309; font-weight:700; }
/* Who the user is, rather than what they did. Bold and near-black so it stands out
   from the activity around it: it's usually the only row on a card worth reading first. */
.ua-evt.company .ua-evt-text { color:#6d28d9; font-weight:600; }
/* Launch timings. Deliberately muted: one per session, and only interesting in bulk. */
.ua-evt.startup .ua-evt-text { color:#6b7280; font-family:monospace; }
/* How much is in the file. Its own type rather than 'company': that one is claimed by the
   CompanyCreated merge, which would otherwise fold the creation into a scale row. */
.ua-evt.scale .ua-evt-text { color:#0f766e; font-family:monospace; }
.ua-title-bits { font-size:.8rem; font-weight:400; color:inherit; margin-left:.5rem; }
/* A card with no business name says why in muted italics, so it never reads as a business called that. */
.ua-noname { font-style:italic; font-weight:600; color:var(--gray-500); }
[data-theme="dark"] .ua-noname { color:var(--gray-400); }
[data-theme="dark"] .ua-card { background:var(--gray-800); border-color:var(--gray-700); }
[data-theme="dark"] .ua-card h3, [data-theme="dark"] .ua-meta, [data-theme="dark"] .ua-row, [data-theme="dark"] .ua-row b, [data-theme="dark"] .ua-evt-text { color:var(--white); }
[data-theme="dark"] .ua-timeline { border-color:var(--gray-700); }
[data-theme="dark"] .ua-evt { border-bottom-color:var(--gray-700); }
[data-theme="dark"] .ua-evt-ts { color:var(--gray-400); }
[data-theme="dark"] .ua-evt.error  .ua-evt-text { color:#f87171; }
[data-theme="dark"] .ua-evt.api    .ua-evt-text { color:#93c5fd; }
[data-theme="dark"] .ua-evt.export .ua-evt-text { color:#38bdf8; }
[data-theme="dark"] .ua-evt.feature .ua-evt-text { color:#34d399; }
[data-theme="dark"] .ua-evt.session .ua-evt-text { color:var(--white); }
[data-theme="dark"] .ua-evt.unclean .ua-evt-text, [data-theme="dark"] .ua-unclean, [data-theme="dark"] .ua-err { color:#f87171; }
[data-theme="dark"] .ua-evt.warning .ua-evt-text, [data-theme="dark"] .ua-warn { color:#fbbf24; }
[data-theme="dark"] .ua-dl { background:var(--gray-700); border-color:var(--gray-600); color:var(--white); }
[data-theme="dark"] .ua-dl:hover { background:var(--gray-600); color:var(--white); }
[data-theme="dark"] .ua-evt.company .ua-evt-text { color:#c4b5fd; }
[data-theme="dark"] .ua-evt.startup .ua-evt-text { color:#9ca3af; }
[data-theme="dark"] .ua-evt.scale .ua-evt-text { color:#5eead4; }
[data-theme="dark"] .ua-key { background:var(--gray-700); border-color:var(--gray-600); color:var(--white); }
[data-theme="dark"] .ua-evt.company .ua-evt-text { color:#c4b5fd; }

/* Filter controls. Pagination itself is the shared admin TablePaginator. */
.ua-controls { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-bottom:1rem; }
.ua-input { padding:8px 10px; border:1px solid #d1d5db; border-radius:6px; font-size:.85rem; background:#fff; color:var(--admin-text); }
.ua-input:focus { outline:none; border-color:#3b82f6; }
#ua-search { flex:0 1 320px; min-width:220px; }
.ua-count { font-size:.8rem; color:#6b7280; margin-left:auto; white-space:nowrap; }
.ua-noresults { color:#6b7280; font-size:.9rem; padding:1rem 0; }
.ua-table { width:100%; border-collapse:collapse; }
.ua-table td.ua-td { padding:0; border:0; background:transparent; }
/* The rows only exist so the shared paginator can page the cards. They aren't
   selectable table rows, so the global admin row-hover highlight is cancelled. */
.ua-table tbody tr, .ua-table tbody tr:hover,
[data-theme="dark"] .ua-table tbody tr, [data-theme="dark"] .ua-table tbody tr:hover { background:transparent !important; transition:none; }
[data-theme="dark"] .ua-input { background:var(--gray-800); border-color:var(--gray-700); color:var(--white); }
[data-theme="dark"] .ua-count, [data-theme="dark"] .ua-noresults { color:var(--gray-400); }
</style>

<h2 class="section-title">User Activity</h2>


<?php if (!$ua_users): ?>
    <?php if ($ua_files && isset($rangeDisplay)): ?>
        <p>
            No <?= $ua_tierFilter !== 'all' ? htmlspecialchars($ua_tierFilter) . '-tier ' : '' ?>user
            activity in <?= htmlspecialchars($rangeDisplay) ?>. Widen the date range<?= $ua_tierFilter !== 'all' ? ' or switch tier' : '' ?> above.
        </p>
    <?php else: ?>
        <p>No telemetry files found.</p>
    <?php endif; ?>
    <?php if ($ua_otherEnvUsers): ?>
        <?php // Otherwise an empty page looks like nothing was uploaded, when in fact
              // every install that did upload belongs to another environment. ?>
        <p><?= count($ua_otherEnvUsers) ?> <?= htmlspecialchars($ua_otherEnvLabel) ?> install<?= count($ua_otherEnvUsers) === 1 ? '' : 's' ?> hidden: no subscription for them in this environment.</p>
    <?php endif; ?>
<?php else: ?>
    <!-- Search only. Tier and date range are set once in the page's control bar. -->
    <div class="ua-controls" id="ua-controls">
        <input type="text" id="ua-search" class="ua-input" placeholder="Search id, country, region, version&hellip;">
        <span class="ua-count" id="ua-count"></span>
        <!-- Same scope as the per-user button, for everybody at once: every event
             ever sent, ignoring this page's range and tier. Grouped by user with an
             auth_id column, which the single-user file does not carry. -->
        <a class="ua-dl" href="download-user.php?all=1"
           title="Every event from every user, in one file. Ignores the filters above.">Download all users (CSV)</a>
        <a class="ua-dl" href="download-user.php?all=1&amp;today=1"
           title="Everyone who has used the app today, with every event each of them has ever sent. Ignores the filters above.">Download today's users (CSV)</a>
    </div>

    <div class="table-responsive">
    <table class="ua-table" data-paginate="25" data-paginate-noun="users">
        <tbody>
    <?php foreach ($ua_users as $u):
        // Newest-first timeline for display.
        $timeline = $u['timeline'];
        $timeline = ua_fold_bursts(ua_merge_timeline($timeline));
        usort($timeline, fn($a, $b) => $b['ts'] <=> $a['ts']);
        $ua_ref = strncmp($u['authId'], 'device:', 7) === 0
            ? ($ua_referrals[substr($u['authId'], 7)] ?? null)
            : null;
        [$ua_title, $ua_titleIsLabel] = ua_business_title($u);
        // Searchable haystack + filter keys for the client-side filters.
        $ua_haystack = strtolower(trim(
            $u['authId'] . ' ' . $ua_title . ' ' . $u['country'] . ' ' . $u['region'] . ' ' . ($u['language'] ?? '') . ' ' .
            implode(' ', array_keys($u['versions'])) . ' ' .
            implode(' ', $u['platforms']) .
            // So "me" / "you" / "founder" all find your own card.
            ($u['isFounder'] ? ' founder you me' : '') .
            // And so a promo cohort can be pulled up by name, e.g. "stacksocial".
            (!empty($u['isKeyUser']) ? ' freekey free key promo redeemed ' . ($u['keyBatch'] ?? '') : '') .
            // Pasting a key from a support email should land on the install using it.
            ' ' . ($u['licenseKey'] ?? '') .
            // So "youtube" pulls up everyone a video brought in.
            ' ' . ($ua_ref['link'] ?? '') . ' ' . ($ua_ref['linkCode'] ?? '') . ' ' . ($ua_ref['survey'] ?? '')
            . ' ' . ($ua_ref['goal'] ?? '') . ' ' . ($ua_ref['blocker'] ?? '')
        ));
    ?>
    <tr class="ua-user"<?= $u['isFounder'] ? ' data-founder="1"' : '' ?> data-search="<?= htmlspecialchars($ua_haystack) ?>">
      <td class="ua-td">
        <div class="ua-card">
        <div class="ua-del">
            <!-- Plain GET link, so the browser downloads it natively with no JS. Exports
                 every event this user ever sent, ignoring the page's range and tier the
                 same way the Delete button beside it does. -->
            <a class="ua-dl" href="download-user.php?authId=<?= urlencode($u['authId']) ?>"
               title="Every event this user has ever sent, ignoring the filters above.">Download CSV</a>
            <form method="post" action="<?= htmlspecialchars($ua_action) ?>"
                  onsubmit="return confirm('Delete ALL <?= count($u['files']) ?> file(s) for this user? This cannot be undone.');">
                <?php foreach ($u['files'] as $fn): ?>
                    <input type="hidden" name="del_files[]" value="<?= htmlspecialchars($fn) ?>">
                <?php endforeach; ?>
                <button type="submit">Delete this user</button>
            </form>
        </div>
        <?php
        $c = $u['company'];
        // Escaped per item, then joined with the raw separator: escaping the joined string would turn the separator entity into visible "&middot;" text.
        $companyBits = $c === null ? [] : array_map('htmlspecialchars', array_filter([
            $c['industry'] ?? null,
            $c['businessType'] ?? null,
            $c['country'] ?? null,
            $c['currency'] ?? null,
        ]));
        $ua_prem = $ua_ref['premium'] ?? [];
        $ua_sub  = strncmp($u['authId'], 'subscription:', 13) === 0
            ? substr($u['authId'], 13)
            : ($ua_prem['premium_paid']['subscription'] ?? $ua_prem['premium_signup']['subscription'] ?? null);
        ?>
        <h3><?= $ua_titleIsLabel ? '<span class="ua-noname">' . htmlspecialchars($ua_title) . '</span>' : htmlspecialchars($ua_title) ?><?php if ($companyBits): ?><span class="ua-title-bits"><?= implode(' &middot; ', $companyBits) ?></span><?php endif; ?><span class="ua-badge <?= $u['tier'] ?>"><?= htmlspecialchars($u['tier']) ?></span><?php if (!empty($u['isKeyUser'])): ?><span class="ua-badge keyuser" title="Premium from a redeemed key, not a paid subscription<?= $u['keyBatch'] ? ' — batch: ' . htmlspecialchars($u['keyBatch']) : '' ?>."><?= $u['keyBatch'] ? htmlspecialchars($u['keyBatch']) : 'Free key' ?></span><?php endif; ?><?php if ($u['isFounder']): ?><span class="ua-badge founder" title="Your own install. Counted nowhere else on the site.">You</span><?php endif; ?></h3>
        <div class="ua-meta">
            <span><b>Platform:</b> <?= htmlspecialchars(implode(', ', $u['platforms']) ?: '—') ?></span>
            <span><b>Country:</b> <?= htmlspecialchars($u['country'] ?: '—') ?></span>
            <span><b>Region:</b> <?= htmlspecialchars($u['region'] ?: '—') ?></span>
            <span><b>Timezone:</b> <?= htmlspecialchars($u['timezone'] ?: '—') ?></span>
            <span><b>Language:</b> <?= htmlspecialchars($u['language'] ?? '—') ?></span>
            <span><b>Version:</b> <?= htmlspecialchars(implode(', ', array_keys($u['versions'])) ?: '—') ?></span>
        </div>
        <div class="ua-meta">
            <span><b>First seen:</b> <?= ua_fmt($u['first']) ?></span>
            <span><b>Last seen:</b> <?= ua_fmt($u['last']) ?></span>
            <span><b>Sessions:</b> <?= $u['sessions'] ?></span>
            <?php if ($u['unclean'] > 0): ?>
                <span><b>Unclean exits:</b> <span class="ua-unclean"><?= $u['unclean'] ?></span></span>
            <?php endif; ?>
            <span><b>Total events:</b> <?= $u['events'] ?></span>
            <span><b>Errors:</b> <?php if ($u['errors'] > 0): ?><span class="ua-err"><?= $u['errors'] ?></span><?php else: ?>0<?php endif; ?></span>
            <?php if ($u['warnings'] > 0): ?>
                <span><b>Warnings:</b> <span class="ua-warn"><?= $u['warnings'] ?></span></span>
            <?php endif; ?>
        </div>
        <?php if ($ua_ref !== null && ($ua_ref['link'] !== null || $ua_ref['survey'] !== null)): ?>
            <div class="ua-row"><b>Referral:</b>
                <?php if ($ua_ref['link'] !== null): ?>
                    <span title="Referral link <?= htmlspecialchars($ua_ref['linkCode']) ?>"><?= htmlspecialchars($ua_ref['link']) ?></span>
                <?php endif; ?>
                <?php if ($ua_ref['link'] !== null && $ua_ref['survey'] !== null): ?> &middot; <?php endif; ?>
                <?php if ($ua_ref['survey'] !== null): ?>
                    <span>said "<?= htmlspecialchars($ua_ref['survey']) ?>"</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($ua_ref !== null && !empty($ua_ref['goal'])): ?>
            <div class="ua-row"><b>Came to:</b> <span><?= htmlspecialchars($ua_ref['goal']) ?></span></div>
        <?php endif; ?>
        <?php if ($ua_ref !== null && !empty($ua_ref['blocker'])): ?>
            <div class="ua-row"><b>Got in the way:</b> <span>"<?= htmlspecialchars($ua_ref['blocker']) ?>"</span></div>
        <?php endif; ?>
        <?php if ($ua_prem): ?>
            <div class="ua-row"><b>Premium:</b>
                <?php $ua_parts = [];
                if (isset($ua_prem['premium_signup']))  $ua_parts[] = 'signed up ' . ua_fmt($ua_prem['premium_signup']['at']);
                if (isset($ua_prem['premium_paid']))    $ua_parts[] = 'paid ' . ua_fmt($ua_prem['premium_paid']['at']);
                else                                    $ua_parts[] = '<span class="ua-warn">not paid</span>';
                if (isset($ua_prem['premium_churned'])) $ua_parts[] = '<span class="ua-err">churned ' . ua_fmt($ua_prem['premium_churned']['at']) . '</span>';
                echo implode(' &middot; ', $ua_parts); ?>
            </div>
        <?php endif; ?>
        <?php if ($ua_sub !== null): ?>
            <div class="ua-row"><b>Subscription:</b> <span class="ua-key"><?= htmlspecialchars($ua_sub) ?></span></div>
        <?php endif; ?>
        <?php if (!empty($u['licenseKey'])): ?>
            <?php // The key this install's premium is running on. Support material, so it
                  // renders whole rather than masked: the page is already behind admin 2FA. ?>
            <div class="ua-row"><b>License key:</b> <span class="ua-key"><?= htmlspecialchars($u['licenseKey']) ?></span></div>
        <?php endif; ?>
        <?php if ($timeline): ?>
        <details class="ua-events">
            <summary>Show timeline (<?= count($timeline) ?> row<?= count($timeline) === 1 ? '' : 's' ?>)</summary>
            <div class="ua-timeline">
                <?php foreach ($timeline as $t): ?>
                    <div class="ua-evt <?= $t['type'] ?>">
                        <span class="ua-evt-ts"><?= ua_fmt($t['ts'], true) ?></span>
                        <span class="ua-evt-text"><?= htmlspecialchars($t['text']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
        </tbody>
    </table>
    </div><!-- /.table-responsive -->

    <p class="ua-noresults" id="ua-noresults" style="display:none;">No users match your search.</p>

    <script>
    // Text search only; tier and date range are applied server-side from the
    // page's control bar. Pagination is the shared admin TablePaginator, which we
    // re-run via reset() after hiding non-matching rows. Rows we hide use
    // display:none WITHOUT the .pg-hidden class, so the paginator excludes them
    // from its counts and pages (see admin/pagination.js _rows()).
    (function () {
        var table = document.querySelector('.ua-table');
        if (!table) return;
        var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr.ua-user'));
        var search = document.getElementById('ua-search');
        var countEl = document.getElementById('ua-count');
        var noRes = document.getElementById('ua-noresults');
        var t;

        function apply() {
            var q = (search.value || '').trim().toLowerCase();
            var visible = 0;
            var mine = 0;

            rows.forEach(function (tr) {
                var ok = !q || (tr.dataset.search || '').indexOf(q) !== -1;
                if (ok) {
                    tr.style.display = '';
                    // The founder's own installs render here but are not real users, so
                    // they are tallied separately rather than inflating the count.
                    if (tr.dataset.founder) { mine++; } else { visible++; }
                } else {
                    tr.style.display = 'none';
                    tr.classList.remove('pg-hidden');
                }
            });

            countEl.textContent = visible + (visible === 1 ? ' user' : ' users') +
                (mine ? ' + you' : '');
            // Founder rows count here: searching "me" matches only your own card, and
            // that is still a result even though it adds nothing to the user tally.
            noRes.style.display = (visible + mine) === 0 ? '' : 'none';
            if (table._paginator) table._paginator.reset();
        }

        search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(apply, 150); });
        apply();
    })();
    </script>
<?php endif; ?>
