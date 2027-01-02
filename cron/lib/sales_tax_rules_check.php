<?php
declare(strict_types=1);

/** The date part of an index timestamp such as 2027-03-01T00:00:00, or null when it is not a date. */
function sales_tax_rules_date(mixed $value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
        return null;
    }
    return substr($value, 0, 10);
}

/** A missing or unreadable index reports index false instead of failing, so the reminder stays quiet before the first upload. */
function sales_tax_rules_status(string $folder, DateTimeImmutable $today): array
{
    $status = ['index' => false, 'files' => 0, 'missing' => [], 'unreadable' => [], 'reviewDue' => []];

    $indexPath = rtrim($folder, '/\\') . '/index.json';
    $raw = is_file($indexPath) ? @file_get_contents($indexPath) : false;
    $index = $raw === false ? null : json_decode($raw, true);
    if (!is_array($index) || !is_array($index['countries'] ?? null)) {
        return $status;
    }
    $status['index'] = true;

    $cutoff = $today->modify('+30 days')->format('Y-m-d');

    foreach ($index['countries'] as $entry) {
        $code = is_array($entry) && is_string($entry['code'] ?? null) ? $entry['code'] : '';
        // The code becomes part of a file name, so only plain country codes are accepted.
        if (!preg_match('/^[A-Za-z0-9]{2,3}$/', $code)) {
            continue;
        }

        $file = rtrim($folder, '/\\') . '/' . $code . '.json.gz';
        if (!is_file($file)) {
            $status['missing'][] = $code;
            continue;
        }
        $status['files']++;

        $zipped = @file_get_contents($file);
        $json = $zipped === false ? false : @gzdecode($zipped);
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data)) {
            $status['unreadable'][] = $code;
            continue;
        }

        $reviewBy = sales_tax_rules_date($entry['reviewBy'] ?? null) ?? sales_tax_rules_date($data['reviewBy'] ?? null);
        if ($reviewBy !== null && $reviewBy <= $cutoff) {
            $status['reviewDue'][] = [
                'code'     => $code,
                'name'     => is_string($entry['name'] ?? null) ? $entry['name'] : $code,
                'reviewBy' => $reviewBy,
            ];
        }
    }

    return $status;
}
