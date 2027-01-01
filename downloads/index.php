<?php
require_once __DIR__ . '/../resources/icons.php';
require_once __DIR__ . '/../resources/format.php';
require_once __DIR__ . '/../track_referral.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../resources/includes/release-files.php';
require_once __DIR__ . '/../resources/includes/i18n.php';

// The translated download pages in fr/ and es/ set their language and then render this page.
set_site_page('downloads/');
$lang = site_lang();
$base = site_base_path();

// A visit from the emailed link is marked so the funnel can count the phone visitors who came back on a computer.
track_referral_event('downloads_page', ($_GET['via'] ?? '') === 'email-link' ? ['event_data' => ['via' => 'email-link']] : []);

$hide_header_cta = true;
/**
 * Which desktop system the visitor is on, or null when it cannot be told.
 *
 * Only used to pick which store badges to show. The platform cards above stay
 * whole whatever this returns, because the user agent is not reliable enough to
 * decide what somebody is allowed to see: it reports Intel on Apple Silicon, and
 * people download for machines they are not sitting at.
 *
 * Android says Linux and an iPhone says Mac OS X, so the mobile check comes
 * first. A phone gets null and is shown everything, which is the right answer
 * when it cannot install any of it anyway.
 */
function visitorDesktopOs(): ?string
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if ($ua === '' || preg_match('/Android|iPhone|iPad|iPod/i', $ua)) {
        return null;
    }
    if (stripos($ua, 'Windows NT') !== false) {
        return 'windows';
    }
    if (preg_match('/Macintosh|Mac OS X/i', $ua)) {
        return 'macos';
    }
    if (preg_match('/Linux|X11|CrOS/i', $ua)) {
        return 'linux';
    }
    return null;
}

// An iPad in desktop mode reports a Mac, so the page's script also checks for a touch screen.
function visitorIsPhone(): bool
{
    return (bool) preg_match('/Android|iPhone|iPad|iPod/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
}

// Load system requirements from JSON
function getSystemRequirements()
{
    $jsonPath = __DIR__ . '/../resources/data/system-requirements.json';
    if (file_exists($jsonPath)) {
        $json = file_get_contents($jsonPath);
        return json_decode($json, true);
    }
    return [];
}

// Platform file patterns for Avalonia builds
$avaloniaPatterns = [
    // Setup.exe since the move to Velopack, and the Advanced Installer installer up to the bridge release.
    'windows'     => ['ArgoBooks-{version}-win-Setup.exe', 'Argo Books Installer V.{version}.exe'],
    // The disk image when the release has one, and the zip for releases from before disk images.
    'macos-arm64' => ['ArgoBooks-{version}-osx-arm64.dmg', 'ArgoBooks-{version}-osx-arm64.zip'],
    'macos-x64'   => ['ArgoBooks-{version}-osx-x64.dmg', 'ArgoBooks-{version}-osx-x64.zip'],
    'linux'       => 'ArgoBooks-{version}-linux-x64.AppImage',
];

// The newest fully uploaded build of each platform. Chosen per platform so that while a
// release is uploading, each platform keeps offering its previous build until its own file
// has finished.
function getLatestVersion()
{
    $basePath = __DIR__ . '/../resources/downloads/';

    if (!is_dir($basePath)) {
        return null;
    }

    $versions = [];
    foreach (scandir($basePath) as $folder) {
        if ($folder === '.' || $folder === '..') continue;
        if (!is_dir($basePath . $folder)) continue;
        if (!preg_match('/^\d+\.\d+\.\d+/', $folder)) continue;
        $versions[] = $folder;
    }

    if (empty($versions)) {
        return null;
    }

    usort($versions, function ($a, $b) {
        return version_compare($b, $a);
    });

    global $avaloniaPatterns;
    $platforms = [];
    foreach ($avaloniaPatterns as $platform => $pattern) {
        foreach ($versions as $version) {
            $file = release_find_file($version, $pattern, $basePath);
            if ($file !== null) {
                $platforms[$platform] = [
                    'version'  => $version,
                    'filename' => $file['filename'],
                    'filesize' => filesize($file['filepath']),
                ];
                break;
            }
        }
    }

    return ['platforms' => $platforms];
}


$latestVersion = getLatestVersion();
$systemRequirements = getSystemRequirements();
$bold = ['{b}' => '<strong>', '{/b}' => '</strong>'];
$guideLink = ['{link}' => '<a href="' . $base . 'documentation/pages/getting-started/installation.php">', '{/link}' => '</a>'];
$fileSize = fn(int $bytes) => htmlspecialchars(t_text(str_replace('.', t_raw('downloads.decimal_point'), formatFileSize($bytes))));

// The guide's config, detection and markup live in resources/smartscreen-guide/guide.php, which the paid landing pages share too.
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <!-- Platform wording here has to match the page. The title and description are what
         Google prints in the SERP and what link previews and crawlers read, so a Mac user
         arriving from search has to find the download the snippet promised. Which of the two
         Mac builds to take is the card's job, not the snippet's. -->
    <meta name="description"
        content="<?= t('downloads.description') ?>">
    <meta name="keywords"
        content="<?= t('downloads.keywords') ?>">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= t('downloads.title') ?>">
    <meta property="og:description"
        content="<?= t('downloads.share_description') ?>">
    <meta property="og:url" content="<?= site_page_url('downloads/', $lang) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="<?= t('meta.og_locale') ?>">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= t('downloads.title') ?>">
    <meta name="twitter:description"
        content="<?= t('downloads.share_description') ?>">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Additional SEO Meta Tags -->
    <meta name="geo.region" content="CA-SK">
    <meta name="geo.placename" content="Canada">
    <meta name="geo.position" content="52.1579;-106.6702">
    <meta name="ICBM" content="52.1579, -106.6702">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?= site_page_url('downloads/', $lang) ?>">
<?= site_alternate_links('downloads/') ?>

    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">
    <title><?= t('downloads.title') ?></title>

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <link rel="stylesheet" href="<?= $base ?>downloads/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/smartscreen-guide.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/link.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="<?= $base ?>resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <section class="hero">
        <div class="hero-content">
            <h1><?= t('downloads.hero_title') ?></h1>
            <p><?= t('downloads.hero_text') ?></p>
        </div>
    </section>

    <div class="container">
        <div class="phone-link" id="phoneLink"<?= visitorIsPhone() ? '' : ' hidden' ?>>
            <div class="phone-link-text">
                <h2><?= t('downloads.phone_title') ?></h2>
                <p><?= t('downloads.phone_text') ?></p>
            </div>
            <form class="phone-link-form" id="phoneLinkForm" novalidate>
                <label class="phone-link-label" for="phoneLinkEmail"><?= t('downloads.phone_label') ?></label>
                <div class="phone-link-row">
                    <input type="email" id="phoneLinkEmail" name="email" autocomplete="email" inputmode="email"
                           placeholder="you@example.com" maxlength="254" required>
                    <button type="submit" class="btn btn-blue" id="phoneLinkButton"><?= t('downloads.phone_button') ?></button>
                </div>
                <input type="text" name="website" class="phone-link-trap" tabindex="-1" autocomplete="off" aria-hidden="true">
                <p class="phone-link-status" id="phoneLinkStatus" role="status" aria-live="polite"></p>
                <p class="phone-link-note"><?= t('downloads.phone_note') ?></p>
            </form>
        </div>

        <?php
        // One shape for every platform: a version tag, then a button per download carrying its own size, because macOS has two builds.
        $platformCards = [
            [
                'class' => 'platform-windows',
                'name'  => 'Windows',
                'desc'  => t('downloads.windows_desc'),
                'icon'  => svg_icon('windows'),
                'builds' => [
                    ['key' => 'windows', 'slug' => 'win', 'label' => t('downloads.windows_button')],
                ],
                'help' => null,
            ],
            [
                'class' => 'platform-macos',
                'name'  => 'macOS',
                'desc'  => t('downloads.mac_desc'),
                'icon'  => svg_icon('apple'),
                'builds' => [
                    ['key' => 'macos-arm64', 'slug' => 'mac-arm64', 'label' => t('downloads.apple_silicon')],
                    ['key' => 'macos-x64',   'slug' => 'mac-intel', 'label' => t('downloads.intel')],
                ],
                // Only worth asking when there are two answers. The browser cannot tell them
                // apart: Safari and Chrome both report an Intel user agent on Apple Silicon.
                'help' => ['id' => 'macInstallHelp', 'text' => t('downloads.mac_help'), 'min_builds' => 2],
            ],
            [
                'class' => 'platform-linux',
                'name'  => 'Linux',
                'desc'  => t('downloads.linux_desc'),
                'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="' . getPlatformIconPath('linux') . '"/></svg>',
                'builds' => [
                    ['key' => 'linux', 'slug' => 'linux', 'label' => t('downloads.linux_button')],
                ],
                'help' => ['id' => 'linuxInstallHelp', 'text' => t('downloads.linux_help'), 'min_builds' => 1],
            ],
        ];
        ?>
        <div class="platform-grid">
            <?php foreach ($platformCards as $card): ?>
                <?php
                $available = array_values(array_filter(
                    $card['builds'],
                    fn($build) => isset($latestVersion['platforms'][$build['key']])
                ));
                ?>
                <div class="platform-card <?php echo $card['class']; ?>">
                    <div class="platform-icon"><?= $card['icon'] ?></div>
                    <div class="platform-info">
                        <h2><?php echo $card['name']; ?></h2>
                        <p class="platform-desc"><?= $card['desc'] ?></p>
                        <?php if ($available): ?>
                            <div class="version-details">
                                <span class="version-tag">V.<?php echo htmlspecialchars($latestVersion['platforms'][$available[0]['key']]['version']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="platform-actions">
                        <?php foreach ($card['builds'] as $build): ?>
                            <?php $file = $latestVersion['platforms'][$build['key']] ?? null; ?>
                            <?php if ($file): ?>
                                <a href="<?= $base ?>download/avalonia/<?php echo $build['slug']; ?>"
                                   class="btn btn-blue download-btn"
                                   data-platform="<?php echo $build['key']; ?>">
                                    <?= svg_icon('download', null, 'btn-icon') ?>
                                    <?php echo $build['label']; ?> &middot; <?php echo $fileSize($file['filesize']); ?>
                                </a>
                            <?php else: ?>
                                <span class="btn btn-blue download-btn disabled" aria-disabled="true">
                                    <?= svg_icon('download', null, 'btn-icon') ?>
                                    <?php echo $build['label']; ?> &middot; <?= t('downloads.not_available') ?>
                                </span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($card['help'] && count($card['builds']) >= $card['help']['min_builds']): ?>
                            <button type="button" class="install-help-link" id="<?php echo $card['help']['id']; ?>"><?php echo $card['help']['text']; ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php
        // Shown to everyone rather than matched to the visitor's platform, because the point is that the app is carried in real stores.
        $store_badges = array_values(array_filter([
            [
                'enabled' => true,
                'url'     => 'https://apps.microsoft.com/detail/xpdmdvrxj0xs0m?referrer=appbadge&cid=argorobots-downloads',
                'img'     => $base . 'resources/images/badges/microsoft-store-badge-dark.svg',
                'w'       => 200,
                'h'       => 55,
                'alt'     => t_raw('downloads.ms_store_alt'),
                'key'     => 'microsoft-store',
                'os'      => 'windows',
            ],
            [
                'enabled' => false,
                'url'     => '',
                'img'     => $base . 'resources/images/badges/mac-app-store-badge.svg',
                'w'       => 200,
                'h'       => 55,
                'alt'     => t_raw('downloads.mac_store_alt'),
                'key'     => 'mac-app-store',
                'os'      => 'macos',
            ],
            [
                'enabled' => false,
                'url'     => 'https://flathub.org/apps/com.argorobots.ArgoBooks',
                'img'     => $base . 'resources/images/badges/flathub-badge.svg',
                'w'       => 165,
                'h'       => 55,
                'alt'     => t_raw('downloads.flathub_alt'),
                'key'     => 'flathub',
                'os'      => 'linux',
            ],
            [
                'enabled' => false,
                'url'     => 'https://snapcraft.io/argo-books',
                'img'     => $base . 'resources/images/badges/snapcraft-badge.svg',
                'w'       => 179,
                'h'       => 55,
                'alt'     => t_raw('downloads.snap_alt'),
                'key'     => 'snap-store',
                'os'      => 'linux',
            ],
        ], fn($b) => $b['enabled'] && $b['url'] !== ''));

        // Flathub and the Snap Store mean nothing to someone who has never used Linux, and a brew command means nothing on Windows. Each entry is shown only to the system it is for.
        $visitor_os = visitorDesktopOs();
        $for_visitor = fn(array $e) => $visitor_os === null || $e['os'] === $visitor_os;
        $store_badges = array_values(array_filter($store_badges, $for_visitor));

        // Homebrew has no badge artwork of its own, so it is a command. Flathub and
        // the Snap Store do have badges and sit in the list above instead.
        $package_commands = array_values(array_filter([
            [
                'enabled' => true,
                'label'   => t_raw('downloads.brew_label'),
                'command' => 'brew install --cask argo-books',
                'os'      => 'macos',
            ],
        ], fn($c) => $c['enabled']));
        $package_commands = array_values(array_filter($package_commands, $for_visitor));
        ?>
        <?php if ($store_badges || $package_commands): ?>
        <div class="store-badges">
            <p class="store-badges-label"><?= t('downloads.also_from') ?></p>
            <div class="store-badges-row">
                <?php foreach ($store_badges as $badge): ?>
                <a href="<?= htmlspecialchars($badge['url']) ?>" target="_blank" rel="noopener" data-store="<?= htmlspecialchars($badge['key']) ?>">
                    <img src="<?= htmlspecialchars($badge['img']) ?>"
                         width="<?= (int) $badge['w'] ?>" height="<?= (int) $badge['h'] ?>"
                         alt="<?= t('downloads.new_tab', ['{label}' => htmlspecialchars($badge['alt'])]) ?>"
                         loading="lazy" decoding="async">
                </a>
                <?php endforeach; ?>
            </div>
            <?php if ($package_commands): ?>
            <div class="store-commands">
                <?php foreach ($package_commands as $pc): ?>
                <span class="store-command">
                    <span class="store-command-label"><?= htmlspecialchars($pc['label']) ?></span>
                    <button type="button" class="store-command-copy"
                            data-command="<?= htmlspecialchars($pc['command']) ?>"
                            aria-label="<?= t('downloads.copy_command') ?>">
                        <code><?= htmlspecialchars($pc['command']) ?></code>
                        <span class="store-command-feedback" aria-hidden="true"><?= svg_icon('clipboard-check', 13) ?></span>
                    </button>
                </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Post-download walkthrough: the browser's "keep" steps (when the browser
             warns) followed by a final Windows launch step, as one continuous
             numbered list. Revealed after a Windows download click. -->
        <?php $guide_asset_base = $base; include __DIR__ . '/../resources/smartscreen-guide/guide.php'; ?>

        <!-- What you get after installing. Sits between the download buttons and the
             requirements because this is where the "should I run an unknown installer"
             hesitation lands, and the page had nothing but text to answer it. -->
        <div class="preview-section">
            <img class="preview-image"
                 src="<?= $base ?>resources/images/laptop-coffee-800.webp"
                 srcset="<?= $base ?>resources/images/laptop-coffee-800.webp 800w, <?= $base ?>resources/images/laptop-coffee-1200.webp 1200w, <?= $base ?>resources/images/laptop-coffee-1600.webp 1600w"
                 sizes="(max-width: 900px) 100vw, 560px"
                 width="1200" height="900"
                 alt="<?= t('downloads.preview_alt') ?>"
                 loading="lazy" decoding="async">
            <div class="preview-copy">
                <h2><?= t('downloads.preview_title') ?></h2>
                <p><?= t('downloads.preview_text') ?></p>
            </div>
        </div>

        <!-- System Requirements -->
        <div class="requirements-section">
            <h2><?= t('downloads.requirements_title') ?></h2>
            <div class="requirements-grid">
                <?php foreach ($systemRequirements as $platform => $data): ?>
                <div class="requirement-card">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="currentColor" class="req-icon">
                            <path d="<?php echo getPlatformIconPath($platform); ?>"/>
                        </svg>
                        <?php echo htmlspecialchars($data['name']); ?>
                    </h3>
                    <ul>
                        <?php foreach ($data['requirements'] as $req): ?>
                        <li><?php echo htmlspecialchars(t_text($req)); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Additional Links -->
        <div class="additional-section">
            <div class="additional-card">
                <div class="additional-icon">
                    <?= svg_icon('clock') ?>
                </div>
                <div class="additional-content">
                    <h3><?= t('downloads.older_title') ?></h3>
                    <p><?= t('downloads.older_text') ?></p>
                    <a href="<?= $base ?>older-versions/" class="link-arrow">
                        <?= t('downloads.older_link') ?>
                        <?= svg_icon('arrow-right-sm') ?>
                    </a>
                </div>
            </div>
            <div class="additional-card">
                <div class="additional-icon">
                    <?= svg_icon('document-lines') ?>
                </div>
                <div class="additional-content">
                    <h3><?= t('downloads.help_title') ?></h3>
                    <p><?= t('downloads.help_text') ?></p>
                    <a href="<?= $base ?>documentation/" class="link-arrow">
                        <?= t('downloads.help_link') ?>
                        <?= svg_icon('arrow-right-sm') ?>
                    </a>
                </div>
            </div>
        </div>
    </div>

    </main>

    <!-- Which Mac build? The Apple menu is the only place a user can check, and the
         browser cannot answer it for them. -->
    <div class="install-modal" id="macInstallModal">
        <div class="install-modal-backdrop"></div>
        <div class="install-modal-content" role="dialog" aria-modal="true" aria-labelledby="macInstallModalTitle">
            <button class="install-modal-close" aria-label="<?= t('downloads.close') ?>">&times;</button>
            <h2 id="macInstallModalTitle"><?= t('downloads.mac_modal_title') ?></h2>
            <ol class="install-modal-steps">
                <li><?= t('downloads.mac_step1', $bold) ?></li>
                <li><?= t('downloads.mac_step2', $bold) ?></li>
                <li><?= t('downloads.mac_step3', $bold) ?></li>
                <li><?= t('downloads.mac_step4', $bold) ?></li>
            </ol>
            <p class="install-modal-alt"><?= t('downloads.mac_alt') ?></p>
            <p class="install-modal-note"><?= t('downloads.mac_note', $guideLink) ?></p>
        </div>
    </div>

    <!-- Linux installation instructions modal -->
    <div class="install-modal" id="linuxInstallModal">
        <div class="install-modal-backdrop"></div>
        <div class="install-modal-content" role="dialog" aria-modal="true" aria-labelledby="linuxInstallModalTitle">
            <button class="install-modal-close" aria-label="<?= t('downloads.close') ?>">&times;</button>
            <h2 id="linuxInstallModalTitle"><?= t('downloads.linux_modal_title') ?></h2>
            <ol class="install-modal-steps">
                <li><?= t('downloads.linux_step1') ?></li>
                <li><?= t('downloads.linux_step2', $bold) ?></li>
                <li><?= t('downloads.linux_step3', $bold) ?></li>
                <li><?= t('downloads.linux_step4') ?></li>
            </ol>
            <p class="install-modal-alt"><?= t('downloads.linux_alt', ['{code}' => '<code>chmod +x ArgoBooks-' . (isset($latestVersion['platforms']['linux']) ? htmlspecialchars($latestVersion['platforms']['linux']['version']) : 'X.X.X') . '-linux-x64.AppImage</code>']) ?></p>
            <p class="install-modal-note"><?= t('downloads.linux_note', $guideLink) ?></p>
        </div>
    </div>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>

    <script>
        document.querySelectorAll('.store-command-copy').forEach(function (btn) {
            btn.addEventListener('click', function () {
                navigator.clipboard.writeText(btn.dataset.command).then(function () {
                    btn.classList.add('copied');
                    setTimeout(function () { btn.classList.remove('copied'); }, 1600);
                });
            });
        });

        const downloadGuides = document.getElementById('downloadGuides');

        // Add download tracking + reveal SmartScreen guide for Windows downloads
        document.querySelectorAll('.download-btn:not(.disabled)').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                const platform = this.getAttribute('data-platform');
                if (platform && typeof gtag !== 'undefined') {
                    gtag('event', 'download_click', {
                        'event_category': 'software',
                        'event_label': 'argo_books_' + platform,
                        'platform': platform
                    });

                    // Google Ads conversion: fire on the download click
                    gtag('event', 'conversion', {'send_to': 'AW-17210317271/niGZCJv2vbkbENezwo5A'});
                }

                if (platform === 'windows' && downloadGuides) {
                    downloadGuides.hidden = false;
                    requestAnimationFrame(function() {
                        downloadGuides.querySelectorAll('.smartscreen-guide')
                            .forEach(function(g) { g.classList.add('is-visible'); });
                        setTimeout(function() {
                            const targetY = downloadGuides.getBoundingClientRect().top
                                + window.pageYOffset - 130;
                            window.scrollTo({ top: targetY, behavior: 'smooth' });
                        }, 120);
                    });
                }
            });
        });

        // Install-help modals: Linux permissions, and which Mac build to take.
        function wireInstallModal(triggerId, modalId) {
            const modal = document.getElementById(modalId);
            const trigger = document.getElementById(triggerId);
            if (!modal || !trigger) return;

            function close() {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }

            trigger.addEventListener('click', function() {
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            });
            modal.querySelector('.install-modal-close').addEventListener('click', close);
            modal.querySelector('.install-modal-backdrop').addEventListener('click', close);
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && modal.classList.contains('active')) {
                    close();
                }
            });
        }

        wireInstallModal('linuxInstallHelp', 'linuxInstallModal');
        wireInstallModal('macInstallHelp', 'macInstallModal');

        // Store badges open another site, so the click is counted on the way out or the funnel would show it as leaving.
        document.querySelectorAll('.store-badges a[data-store]').forEach(function(link) {
            link.addEventListener('click', function() {
                try {
                    const url = <?= json_encode($base . 'api/referral/store-click.php', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
                    const body = JSON.stringify({ store: link.dataset.store });
                    if (navigator.sendBeacon) {
                        navigator.sendBeacon(url, new Blob([body], { type: 'application/json' }));
                    } else {
                        fetch(url, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin',
                                     headers: { 'Content-Type': 'application/json' } }).catch(function() {});
                    }
                } catch (e) { /* counting must never stop the visitor reaching the store */ }
            });
        });

        // Phone visitors get a form to email themselves the link. An iPad in desktop mode reports a Mac user agent, so it is found by its touch screen.
        const phoneLink = document.getElementById('phoneLink');
        if (phoneLink && phoneLink.hidden && navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent)) {
            phoneLink.hidden = false;
        }

        const phoneLinkForm = document.getElementById('phoneLinkForm');
        if (phoneLinkForm) {
            const emailInput = document.getElementById('phoneLinkEmail');
            const sendButton = document.getElementById('phoneLinkButton');
            const status = document.getElementById('phoneLinkStatus');
            const text = <?= json_encode([
                'sending' => t_raw('downloads.phone_sending'),
                'sent'    => t_raw('downloads.phone_sent'),
                'invalid' => t_raw('downloads.phone_invalid'),
                'failed'  => t_raw('downloads.phone_failed'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS) ?>;

            function showStatus(text, kind) {
                status.textContent = text;
                status.className = 'phone-link-status' + (kind ? ' is-' + kind : '');
            }

            phoneLinkForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const email = emailInput.value.trim();
                if (email === '' || !emailInput.checkValidity()) {
                    showStatus(text.invalid, 'error');
                    emailInput.focus();
                    return;
                }

                sendButton.disabled = true;
                showStatus(text.sending, '');
                fetch(<?= json_encode($base . 'api/referral/email-link.php', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ email: email, website: phoneLinkForm.elements.website.value, lang: <?= json_encode($lang) ?> })
                })
                    .then(function(response) {
                        return response.json()
                            .catch(function() { return {}; })
                            .then(function(data) { return { ok: response.ok && data.ok === true, error: data.error }; });
                    })
                    .then(function(result) {
                        if (result.ok) {
                            showStatus(text.sent, 'success');
                            phoneLinkForm.reset();
                        } else {
                            showStatus(result.error || text.failed, 'error');
                        }
                    })
                    .catch(function() { showStatus(text.failed, 'error'); })
                    .finally(function() { sendButton.disabled = false; });
            });
        }
    </script>
</body>

</html>
