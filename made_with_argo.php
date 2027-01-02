<?php
// The "Made with Argo Books" line that ends the emails about a free-plan business's documents, switched on by MADE_WITH_LINE_ENABLED in .env.

require_once __DIR__ . '/env_helper.php';

const MADE_WITH_ARGO_SOURCE = 'made-with-argo';
const MADE_WITH_ARGO_TEXT = 'Made with Argo Books';
// Always the live site, because the reader is a business's customer or supplier, never a tester.
const MADE_WITH_ARGO_URL = 'https://argorobots.com/?source=' . MADE_WITH_ARGO_SOURCE;

/** Whether the line is switched on for this site, from MADE_WITH_LINE_ENABLED in .env. */
function made_with_line_enabled(): bool
{
    return filter_var(env('MADE_WITH_LINE_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
}

/** Whether an email ends with the line: it is switched on and the business was on the free plan. An app that named no plan keeps the footer it always had. */
function made_with_line_for(?bool $freePlan): bool
{
    return $freePlan === true && made_with_line_enabled();
}

/** The plan a request from Argo Books names in freePlan, or null when it names none. */
function made_with_line_plan_from(array $data): ?bool
{
    if (!isset($data['freePlan'])) {
        return null;
    }
    return filter_var($data['freePlan'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
}

/** The plan stored with a portal invoice row, or null when the row holds none. */
function made_with_line_stored_plan(array $row): ?bool
{
    return isset($row['free_plan']) ? (int) $row['free_plan'] === 1 : null;
}

/** The line as the last line of an HTML email: small and grey, the whole phrase a link to the home page. */
function made_with_line_email_html(): string
{
    return '<a href="' . MADE_WITH_ARGO_URL . '" style="color: #9ca3af; text-decoration: none;">' . MADE_WITH_ARGO_TEXT . '</a>';
}

/** The line for a plain-text email, which can only show the link written out. */
function made_with_line_text(): string
{
    return MADE_WITH_ARGO_TEXT . ': ' . MADE_WITH_ARGO_URL;
}
