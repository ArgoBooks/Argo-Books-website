<?php
declare(strict_types=1);

/** The 50 states and DC, code => full name. */
function payroll_us_state_names(): array
{
    return [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California',
        'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia',
        'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois',
        'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana',
        'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota',
        'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
        'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
        'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon',
        'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota',
        'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia',
        'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
    ];
}

/** Every jurisdiction code an edition must hold, sorted. */
function payroll_us_expected_states(): array
{
    $codes = array_keys(payroll_us_state_names());
    sort($codes);
    return $codes;
}

/** "Kansas, Ohio and District of Columbia" for a list of codes. */
function payroll_us_state_list(array $codes): string
{
    $names = array_map(fn ($c) => payroll_us_state_names()[$c] ?? $c, $codes);
    if (count($names) <= 1) {
        return implode('', $names);
    }
    $last = array_pop($names);
    return implode(', ', $names) . ' and ' . $last;
}

/**
 * Reads a gzipped US edition and reports what it lacks.
 * 'missing' is the expected states with no versions, 'carried' the states whose first
 * entry repeats last half-year's rules, 'federal' whether the federal section has content.
 * An absent or unreadable file is not present and reports nothing else.
 */
function payroll_us_missing(string $file): array
{
    $none = ['present' => false, 'missing' => [], 'carried' => [], 'federal' => false];

    $raw = is_file($file) ? @file_get_contents($file) : false;
    $json = $raw === false ? false : @gzdecode($raw);
    $data = $json === false ? null : json_decode($json, true);
    if (!is_array($data)) {
        return $none;
    }

    $states = is_array($data['states'] ?? null) ? $data['states'] : [];
    $missing = [];
    $carried = [];
    foreach (payroll_us_expected_states() as $code) {
        $versions = $states[$code] ?? null;
        if (!is_array($versions) || $versions === []) {
            $missing[] = $code;
            continue;
        }
        $first = reset($versions);
        if (is_array($first) && !empty($first['carriedForward'])) {
            $carried[] = $code;
        }
    }

    return [
        'present' => true,
        'missing' => $missing,
        'carried' => $carried,
        'federal' => !empty($data['federal']),
    ];
}
