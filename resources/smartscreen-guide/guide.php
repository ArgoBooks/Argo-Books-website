<?php
/**
 * SmartScreen / download-warning walkthrough, shared by the downloads page and
 * the paid landing pages.
 *
 * Renders the hidden #downloadGuides block: the browser's "keep the download"
 * steps (when we have an illustrated guide for it) followed by the Windows
 * launch step, as one continuous numbered list. The including page's JS
 * un-hides it after a Windows download click.
 *
 * Include where the block should appear in the DOM. Optional variable before
 * including:
 *   $guide_asset_base (string) path prefix to the site root, default '../'
 *     (both the downloads page and the for-... landing pages sit one level deep).
 *
 * Styles: resources/styles/smartscreen-guide.css (link it in <head>).
 */

require_once __DIR__ . '/../icons.php';
require_once __DIR__ . '/../includes/i18n.php';

if (!function_exists('detectBrowserForGuide')) {
    /** Detect browser for the SmartScreen guide (Windows downloads only). */
    function detectBrowserForGuide(): string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $chUa = $_SERVER['HTTP_SEC_CH_UA'] ?? '';

        if (stripos($chUa, 'Brave') !== false) return 'brave';
        if (stripos($ua, 'Edg/') !== false) return 'edge';
        if (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera/') !== false) return 'opera';
        if (stripos($ua, 'Vivaldi/') !== false) return 'vivaldi';
        if (stripos($ua, 'Firefox/') !== false) return 'firefox';
        if (stripos($ua, 'Chrome/') !== false) return 'chrome';
        return 'unknown';
    }
}

$guide_asset_base = $guide_asset_base ?? '../';

// Add a browser by dropping a key here and saving screenshots to resources/images/smartscreen- guide/<browser>-step-N.svg.
$smartScreenGuides = [
    'edge' => [
        'browser_name' => 'Microsoft Edge',
        'intro' => t_raw('guide.edge_intro'),
        'steps' => [
            [
                'title' => t_raw('guide.edge_step1'),
                'image' => $guide_asset_base . 'resources/images/smartscreen-guide/edge-step-1.svg',
                'alt'   => t_raw('guide.edge_step1_alt'),
            ],
            [
                'title' => t_raw('guide.edge_step2'),
                'image' => $guide_asset_base . 'resources/images/smartscreen-guide/edge-step-2.svg',
                'alt'   => t_raw('guide.edge_step2_alt'),
            ],
            [
                'title' => t_raw('guide.edge_step3'),
                'image' => $guide_asset_base . 'resources/images/smartscreen-guide/edge-step-3.svg',
                'alt'   => t_raw('guide.edge_step3_alt'),
            ],
        ],
    ],
];

// Windows launch step. Appended as the final step of the walkthrough (after the browser's "keep" steps), because the "Windows protected your PC" prompt appears when the installer is opened.
$windowsLaunchStep = [
    'title' => t_raw('guide.windows_step'),
    'image' => $guide_asset_base . 'resources/images/smartscreen-guide/windows-step.svg',
    'alt'   => t_raw('guide.windows_alt'),
];

$browserKey = detectBrowserForGuide();
$smartScreenGuide = $smartScreenGuides[$browserKey] ?? null;

if ($smartScreenGuide) {
    $guideHeading = t_raw('guide.browser_heading', ['{browser}' => $smartScreenGuide['browser_name']]);
    $guideIntro   = $smartScreenGuide['intro'];
    $guideSteps   = $smartScreenGuide['steps'];
} else {
    // Browser without a keep-guide: still show the Windows launch step alone.
    $guideHeading = t_raw('guide.windows_heading');
    $guideIntro   = t_raw('guide.windows_intro');
    $guideSteps   = [];
}
// Append the Windows launch step as the final numbered step.
$guideSteps[] = $windowsLaunchStep;
?>
<div class="download-guides" id="downloadGuides" data-browser="<?php echo htmlspecialchars($browserKey); ?>" style="--step-count: <?php echo count($guideSteps); ?>;" hidden>
    <div class="smartscreen-guide">
        <div class="smartscreen-guide-header">
            <div class="smartscreen-status">
                <?= svg_icon('check', 16) ?>
                <span><?= t('guide.starting') ?></span>
            </div>
            <h2><?php echo htmlspecialchars($guideHeading); ?></h2>
            <p><?php echo htmlspecialchars($guideIntro); ?></p>
        </div>
        <ol class="smartscreen-steps" style="--step-count: <?php echo count($guideSteps); ?>;">
            <?php foreach ($guideSteps as $i => $step): ?>
            <li class="smartscreen-step">
                <?php if (count($guideSteps) > 1): ?>
                <div class="smartscreen-step-number"><?php echo $i + 1; ?></div>
                <?php endif; ?>
                <p class="smartscreen-step-title"><?php echo htmlspecialchars($step['title']); ?></p>
                <?php if (!empty($step['image'])): ?>
                <div class="smartscreen-step-image">
                    <img src="<?php echo htmlspecialchars($step['image']); ?>" alt="<?php echo htmlspecialchars($step['alt'] ?? ''); ?>" loading="lazy">
                </div>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </div>
</div>
