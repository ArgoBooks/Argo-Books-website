<?php
declare(strict_types=1);

/** What the owner reminder crons share: the record of what was sent, and their date rules, kept apart from the database so they can be tested. */

/** The owner emails go out from production only, because the dev host shares the database and would send each one twice. */
function owner_reminders_can_send(): bool
{
    return current_environment() === 'production';
}

/** When the reminder with this key was last sent, or null if never. */
function owner_reminder_sent_at(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT sent_at FROM owner_reminders_sent WHERE reminder_key = ?');
    $stmt->execute([$key]);
    $sentAt = $stmt->fetchColumn();
    return $sentAt === false ? null : (string) $sentAt;
}

/** Records that the reminder with this key was sent now. */
function owner_reminder_mark(PDO $pdo, string $key, ?string $detail = null): void
{
    $pdo->prepare(
        'INSERT INTO owner_reminders_sent (reminder_key, sent_at, detail) VALUES (?, NOW(), ?)
         ON DUPLICATE KEY UPDATE sent_at = VALUES(sent_at), detail = VALUES(detail)'
    )->execute([$key, $detail === null ? null : mb_substr($detail, 0, 255)]);
}

/** Whole days from $today to $date; negative once the date has passed. */
function owner_days_until(string $date, DateTimeImmutable $today): int
{
    $target = new DateTimeImmutable(substr($date, 0, 10));
    $from   = new DateTimeImmutable($today->format('Y-m-d'));
    $diff   = $from->diff($target);
    return $diff->invert ? -$diff->days : $diff->days;
}

const MILEAGE_COUNTRY_NAMES = [
    'CA' => 'Canada (CRA)', 'US' => 'United States (IRS)', 'GB' => 'United Kingdom', 'AU' => 'Australia',
    'NZ' => 'New Zealand', 'DE' => 'Germany', 'AT' => 'Austria', 'ES' => 'Spain', 'SE' => 'Sweden',
    'FI' => 'Finland', 'DK' => 'Denmark', 'NL' => 'Netherlands', 'BE' => 'Belgium', 'LU' => 'Luxembourg',
    'PT' => 'Portugal', 'CH' => 'Switzerland', 'NO' => 'Norway', 'MT' => 'Malta', 'CY' => 'Cyprus',
    'EE' => 'Estonia', 'HR' => 'Croatia', 'SI' => 'Slovenia', 'ZA' => 'South Africa', 'TH' => 'Thailand',
    'PR' => 'Puerto Rico', 'IE' => 'Ireland', 'FR' => 'France', 'PL' => 'Poland',
];

/** The last day of each country's latest period in mileage.json by country code, reading Canada and the US from their own top-level arrays. */
function mileage_latest_period_ends(array $data): array
{
    $lists = [];
    if (isset($data['canada']) && is_array($data['canada'])) {
        $lists['CA'] = $data['canada'];
    }
    if (isset($data['unitedStates']) && is_array($data['unitedStates'])) {
        $lists['US'] = $data['unitedStates'];
    }
    foreach (array_merge($data['countries'] ?? [], $data['bandedCountries'] ?? []) as $country) {
        if (is_array($country) && isset($country['country']) && is_array($country['periods'] ?? null)) {
            $lists[(string) $country['country']] = $country['periods'];
        }
    }

    $ends = [];
    foreach ($lists as $code => $periods) {
        $latest = null;
        foreach ($periods as $period) {
            $to = is_array($period) ? ($period['to'] ?? null) : null;
            if (is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) && ($latest === null || $to > $latest)) {
                $latest = $to;
            }
        }
        if ($latest !== null) {
            $ends[$code] = $latest;
        }
    }
    return $ends;
}

/** The countries whose latest period ends within $leadDays of $today or has already ended, soonest first. */
function mileage_periods_due(array $data, DateTimeImmutable $today, int $leadDays = 30): array
{
    $due = [];
    foreach (mileage_latest_period_ends($data) as $code => $ends) {
        $daysLeft = owner_days_until($ends, $today);
        if ($daysLeft <= $leadDays) {
            $due[] = [
                'country'  => $code,
                'name'     => MILEAGE_COUNTRY_NAMES[$code] ?? $code,
                'ends'     => $ends,
                'daysLeft' => $daysLeft,
                'key'      => 'mileage:' . $code . ':' . $ends,
            ];
        }
    }
    usort($due, static fn(array $a, array $b) => [$a['ends'], $a['country']] <=> [$b['ends'], $b['country']]);
    return $due;
}

/** The tax year whose year-end specs to check, from September 1 to December 31, or null before September. */
function year_end_forms_due_year(DateTimeImmutable $today): ?int
{
    return (int) $today->format('n') >= 9 ? (int) $today->format('Y') : null;
}

/** Which reminder an expiry date is due for: '7' within 7 days or once passed, '30' within 30 days, otherwise null. */
function expiry_reminder_stage(string $expires, DateTimeImmutable $today): ?string
{
    $daysLeft = owner_days_until($expires, $today);
    if ($daysLeft <= 7) {
        return '7';
    }
    return $daysLeft <= 30 ? '30' : null;
}

/** The entries with a reminder due today, leaving out those without a date; the key holds the date, so a renewed date starts over. */
function expiry_reminders_due(array $entries, DateTimeImmutable $today): array
{
    $due = [];
    foreach ($entries as $entry) {
        $expires = $entry['expires'] ?? null;
        if (!is_string($expires) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires)) {
            continue;
        }
        $stage = expiry_reminder_stage($expires, $today);
        if ($stage === null) {
            continue;
        }
        $due[] = [
            'entry'    => $entry,
            'stage'    => $stage,
            'daysLeft' => owner_days_until($expires, $today),
            'key'      => 'expiry:' . $entry['id'] . ':' . $expires . ':' . $stage,
        ];
    }
    usort($due, static fn(array $a, array $b) => $a['daysLeft'] <=> $b['daysLeft']);
    return $due;
}

/** How many entries have no expiry date yet. */
function expiry_entries_without_date(array $entries): int
{
    return count(array_filter($entries, static fn(array $e) => !is_string($e['expires'] ?? null) || $e['expires'] === ''));
}

const CRON_STUCK_REPORT_HOURS = 48;

/** Everything wrong with the crons in $config, from each one's latest run without skips, its last start with skips, since a skip still means it fired, and the runs still marked running. */
function cron_problems(array $config, array $latest, array $lastStarted, array $running, DateTimeImmutable $now): array
{
    $hoursSince = static fn(string $at): float => ($now->getTimestamp() - (new DateTimeImmutable($at))->getTimestamp()) / 3600;

    $problems = [];
    foreach ($config as $cron => $cfg) {
        $expected = (float) ($cfg['expected_interval_hours'] ?? 48);
        $label = (string) ($cfg['label'] ?? $cron);

        if (!isset($lastStarted[$cron])) {
            $problems[] = ['cron' => $cron, 'label' => $label, 'kind' => 'never', 'detail' => 'Has never run. Check its line in cPanel > Cron Jobs.'];
        } elseif (($hours = $hoursSince($lastStarted[$cron])) > $expected) {
            $problems[] = ['cron' => $cron, 'label' => $label, 'kind' => 'overdue',
                'detail' => sprintf('Last started %s, %d hours ago; expected at least every %s hours.', $lastStarted[$cron], (int) floor($hours), rtrim(rtrim(number_format($expected, 1, '.', ''), '0'), '.'))];
        }

        $run = $latest[$cron] ?? null;
        if ($run !== null && $run['status'] === 'error') {
            $message = trim((string) ($run['error_message'] ?? ''));
            $problems[] = ['cron' => $cron, 'label' => $label, 'kind' => 'error',
                'detail' => 'Latest run, started ' . $run['started_at'] . ', ended in an error' . ($message !== '' ? ': ' . mb_substr($message, 0, 300) : '.')];
        }

        // A hung run is reported for two days after it is overdue to finish, so it is mentioned without coming back for ever.
        $stuckAfter = max($expected, 1.0);
        $stuck = array_values(array_filter($running, static function (array $r) use ($cron, $hoursSince, $stuckAfter): bool {
            $hours = $hoursSince($r['started_at']);
            return $r['cron_name'] === $cron && $hours > $stuckAfter && $hours <= $stuckAfter + CRON_STUCK_REPORT_HOURS;
        }));
        if ($stuck) {
            $problems[] = ['cron' => $cron, 'label' => $label, 'kind' => 'stuck',
                'detail' => count($stuck) === 1
                    ? 'A run started ' . $stuck[0]['started_at'] . ' and never finished.'
                    : count($stuck) . ' runs started and never finished, the first at ' . min(array_column($stuck, 'started_at')) . '.'];
        }
    }
    return $problems;
}

/** Identifies a problem list by which crons have which kind of problem, so hours ticking by or a new error message do not count as a change. */
function cron_problems_fingerprint(array $problems): string
{
    $parts = array_map(static fn(array $p) => $p['cron'] . '|' . $p['kind'], $problems);
    sort($parts);
    return sha1(implode("\n", $parts));
}

/** Whether a reminder last sent at $sentAt may go again, $days after it was sent. */
function owner_reminder_due_again(?string $sentAt, DateTimeImmutable $now, int $days): bool
{
    if ($sentAt === null) {
        return true;
    }
    return $now->getTimestamp() - (new DateTimeImmutable($sentAt))->getTimestamp() >= $days * 86400;
}
