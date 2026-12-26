<?php
/**
 * Things that expire, read by cron/expiry_reminders.php, which emails 30 days and again 7 days before each date.
 *
 * Each entry: a stable id, a name, the expiry date as YYYY-MM-DD (null when it is not known yet) and one line on what to do.
 * After renewing something, put its new date here: a new date starts its reminders over.
 */

return [
    [
        'id'      => 'apple-developer-id-application',
        'name'    => 'Apple Developer ID Application certificate (Mac app signing)',
        'expires' => '2027-02-01',
        'todo'    => 'Create a new Developer ID Application certificate at developer.apple.com, export it as a .p12, and update the MACOS_CERTIFICATE_* GitHub secrets in the desktop repository, or Mac builds stop signing.',
    ],
    [
        'id'      => 'apple-distribution',
        'name'    => 'Apple Distribution certificate (iPhone apps)',
        'expires' => '2027-11-28',
        'todo'    => 'Create a new Apple Distribution certificate at developer.apple.com and install it where the iPhone builds are signed, then renew the provisioning profiles that use it.',
    ],
    [
        'id'      => 'slow-sunday-ios-profiles',
        'name'    => 'The four Slow Sunday game iOS provisioning profiles',
        'expires' => '2027-11-28',
        'todo'    => 'Regenerate the four games\' App Store provisioning profiles at developer.apple.com against the current Apple Distribution certificate and replace them in each game\'s iOS export settings.',
    ],
    [
        'id'      => 'domain-argorobots-com',
        'name'    => 'Domain argorobots.com',
        'expires' => '2027-04-05',
        'todo'    => 'Renew argorobots.com at the registrar, or the website, the app\'s update checks and every email address on it stop working.',
    ],
    [
        'id'      => 'domain-slowsundaygames-com',
        'name'    => 'Domain slowsundaygames.com',
        'expires' => '2027-12-11',
        'todo'    => 'Renew slowsundaygames.com at the registrar, or the game store and its downloads stop working.',
    ],
    [
        'id'      => 'apple-developer-program',
        'name'    => 'Apple Developer Program membership',
        'expires' => null,
        'todo'    => 'Renew the membership at developer.apple.com, or the apps are removed from the App Store and no new builds can be signed. Fill in the renewal date here from the Membership page.',
    ],
];
