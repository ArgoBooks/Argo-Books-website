<?php
// Reads and appends tools/art/ledger.csv in the Pixel Twin game repo, in the format its tools/art/pixellab.py writes, so both tools share one spend record.

const PT_TEST_MARK = 'more_pets_1/';
const PT_LEDGER_COLUMNS = ['time', 'kind', 'name', 'cost_usd', 'cost_generations', 'job_bill', 'usd_left'];

/**
 * @param array<string, string> $row one ledger row by column name
 */
function pt_ledger_row_cost(array $row): float
{
    $cost = (float) ($row['cost_usd'] ?? 0);
    $billText = trim((string) ($row['job_bill'] ?? ''));
    $bill = $billText === '' ? 0.0 : (float) explode(' ', $billText)[0];
    // A credit top-up during a job makes the balance change negative, so the job's own bill is counted then.
    return $cost < 0 ? $bill : max($cost, $bill);
}

/**
 * @return array<int, array<string, string>> every row by column name, or none when the ledger does not exist
 */
function pt_ledger_rows(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $h = fopen($path, 'rb');
    if ($h === false) {
        throw new RuntimeException('Could not open the ledger');
    }
    $rows = [];
    try {
        // A writer holds an exclusive lock, and Windows refuses reads of a locked file, so this waits for it.
        flock($h, LOCK_SH);
        $header = fgetcsv($h, null, ',', '"', '');
        while ($header !== false && ($line = fgetcsv($h, null, ',', '"', '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $column) {
                $row[(string) $column] = (string) ($line[$i] ?? '');
            }
            $rows[] = $row;
        }
        flock($h, LOCK_UN);
    } finally {
        fclose($h);
    }
    return $rows;
}

function pt_ledger_spent(string $path, string $mark = PT_TEST_MARK): float
{
    $total = 0.0;
    foreach (pt_ledger_rows($path) as $row) {
        if (str_starts_with($row['name'] ?? '', $mark)) {
            $total += pt_ledger_row_cost($row);
        }
    }
    return $total;
}

function pt_ledger_has(string $path, string $name): bool
{
    foreach (pt_ledger_rows($path) as $row) {
        if (($row['name'] ?? '') === $name) {
            return true;
        }
    }
    return false;
}

/**
 * One CSV line quoted the way Python's csv module quotes, only where a field needs it.
 */
function pt_ledger_line(array $fields): string
{
    $cells = array_map(
        static fn($f): string => strpbrk((string) $f, ",\"\r\n") === false ? (string) $f : '"' . str_replace('"', '""', (string) $f) . '"',
        $fields
    );
    return implode(',', $cells) . "\r\n";
}

/**
 * @param array{0: float, 1: float} $before the balance in US dollars and subscription generations before the job
 * @param array{0: float, 1: float} $after the balance after it
 * @param array{0: float, 1: float}|null $bill the job's own bill, when PixelLab gave one
 */
function pt_ledger_append(string $path, string $kind, string $name, array $before, array $after, ?array $bill): void
{
    $billText = $bill === null ? '' : sprintf('%.4F usd + %g gen', $bill[0], $bill[1]);
    $row = [
        date('Y-m-d\TH:i:s'), $kind, $name,
        sprintf('%.4F', $before[0] - $after[0]), sprintf('%g', $before[1] - $after[1]), $billText, sprintf('%.4F', $after[0]),
    ];
    $h = fopen($path, 'ab');
    if ($h === false) {
        throw new RuntimeException('Could not open the ledger');
    }
    try {
        // Jobs in parallel runs can finish in the same instant, and without the lock one line writes over the other.
        if (!flock($h, LOCK_EX)) {
            throw new RuntimeException('Could not lock the ledger');
        }
        $text = fstat($h)['size'] === 0 ? pt_ledger_line(PT_LEDGER_COLUMNS) : '';
        fwrite($h, $text . pt_ledger_line($row));
        fflush($h);
        flock($h, LOCK_UN);
    } finally {
        fclose($h);
    }
}
