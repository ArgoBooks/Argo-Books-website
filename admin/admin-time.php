<?php
// Admin pages show times and count days in the admin's own timezone, so "today" starts at the admin's midnight rather than the server's.

/** Saskatoon, where the admin works. Saskatchewan keeps the same offset all year. */
function admin_timezone(): DateTimeZone
{
    return new DateTimeZone('America/Regina');
}

/** The Unix time of the admin's most recent midnight. */
function admin_today_start(): int
{
    return (new DateTimeImmutable('today', admin_timezone()))->getTimestamp();
}

/** A moment as a <time> element reading in the admin's timezone, which the script in admin_header.php then relabels to the browser's. */
function admin_time_html(int|float|null $ts, bool $withSeconds = false): string
{
    if (!$ts) {
        return '—';
    }
    $ts = (int) $ts;
    $text = (new DateTimeImmutable('@' . $ts))
        ->setTimezone(admin_timezone())
        ->format($withSeconds ? 'Y-m-d g:i:s a T' : 'Y-m-d g:i a T');
    return '<time data-epoch="' . $ts . '"' . ($withSeconds ? ' data-epoch-seconds="1"' : '') . '>' . $text . '</time>';
}

/** A moment as the text a DATETIME column holds, since the database writes those in the server's zone. */
function admin_sql_datetime(DateTimeInterface $moment): string
{
    return DateTimeImmutable::createFromInterface($moment)
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->format('Y-m-d H:i:s');
}
