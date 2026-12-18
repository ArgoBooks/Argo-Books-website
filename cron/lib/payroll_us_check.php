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
 * entry repeats last half-year's rules, 'localCarried' the states whose local file does,
 * 'federal' whether the federal section has content, and 'editionId', 'federalYear' and
 * 'deductionsYear' what the file says it is for.
 * An absent or unreadable file is not present and reports nothing else.
 */
function payroll_us_missing(string $file): array
{
    $none = [
        'present' => false, 'missing' => [], 'carried' => [], 'localCarried' => [], 'federal' => false,
        'editionId' => null, 'federalYear' => null, 'deductionsYear' => null,
    ];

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

    $localCarried = array_values(array_filter(
        is_array($data['localCarriedForward'] ?? null) ? $data['localCarriedForward'] : [],
        'is_string'
    ));
    sort($localCarried);

    $year = fn ($section) => is_array($section) && is_int($section['year'] ?? null) ? $section['year'] : null;

    return [
        'present'        => true,
        'missing'        => $missing,
        'carried'        => $carried,
        'localCarried'   => $localCarried,
        'federal'        => !empty($data['federal']),
        'editionId'      => is_string($data['editionId'] ?? null) ? $data['editionId'] : null,
        'federalYear'    => $year($data['federal'] ?? null),
        'deductionsYear' => $year($data['deductions'] ?? null),
    ];
}

/**
 * Everything that keeps an edition from being complete, one plain sentence each, for the
 * reminder email; an empty list means the file is complete. $edition is the file id, such as 2027-01.
 */
function payroll_us_problems(array $check, string $edition): array
{
    if (!$check['present']) {
        return [$edition . '.json.gz is not on the server.'];
    }

    $problems = [];
    $editionYear = (int) substr($edition, 0, 4);

    if ($check['editionId'] !== 'US-' . $edition) {
        $problems[] = 'The file says it is edition ' . ($check['editionId'] ?? 'nothing') . ', not US-' . $edition . '.';
    }
    if (!$check['federal']) {
        $problems[] = 'The file has no federal section.';
    } elseif ($check['federalYear'] === null) {
        $problems[] = 'Its federal figures have no year, and should be for ' . $editionYear . '.';
    } elseif ($check['federalYear'] !== $editionYear) {
        $problems[] = 'Its federal figures are for ' . $check['federalYear'] . ', not ' . $editionYear . '.';
    }
    if ($check['deductionsYear'] === null) {
        $problems[] = 'Its deduction limits have no year, and should be for ' . $editionYear . '.';
    } elseif ($check['deductionsYear'] !== $editionYear) {
        $problems[] = 'Its deduction limits are for ' . $check['deductionsYear'] . ', not ' . $editionYear . '.';
    }
    if ($check['missing']) {
        $problems[] = 'Missing states: ' . payroll_us_state_list($check['missing']) . '.';
    }
    if ($check['carried']) {
        $problems[] = 'Still using last half-year\'s rules: ' . payroll_us_state_list($check['carried'])
                    . '. Their new rules need entering.';
    }
    if ($check['localCarried']) {
        $problems[] = 'Local taxes still using last half-year\'s rates: ' . payroll_us_state_list($check['localCarried'])
                    . '. Their local files need regenerating with the new figures.';
    }

    return $problems;
}
