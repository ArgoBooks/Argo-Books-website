<?php
/**
 * The <head> and site header of a partner kit page: the partner page, the claim pages and the plan review.
 *
 * @var string $pageTitle
 * @var string|null $metaDescription
 * @var string $robots
 * @var bool $lightPage true for a page on a light background, which needs the dark header
 * @var list<string> $extraCss stylesheets after partners/style.css, from the site root
 */
$base = site_base_path();
$hide_offer_bar = true;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="<?= pk_e($robots ?? 'noindex,follow') ?>">
    <?php if (!empty($metaDescription)): ?>
    <meta name="description" content="<?= pk_e($metaDescription) ?>">
    <?php endif; ?>
    <title><?= pk_e($pageTitle) ?> - Argo Books</title>
    <link rel="shortcut icon" type="image/x-icon" href="<?= $base ?>resources/images/argo-logo/argo-icon.ico">

    <script src="<?= $base ?>resources/scripts/main.js"></script>

    <?= argo_font_links('dashboard', '    ') ?>
    <link rel="stylesheet" href="<?= $base ?>resources/styles/custom-colors.css">
    <link rel="stylesheet" href="<?= $base ?>resources/styles/button.css">
    <link rel="stylesheet" href="<?= $base ?>resources/header/style.css">
    <?php if (!empty($lightPage)): ?>
    <link rel="stylesheet" href="<?= $base ?>resources/header/dark.css">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $base ?>resources/footer/style.css">
    <link rel="stylesheet" href="<?= $base ?>partners/style.css">
    <?php foreach ($extraCss ?? [] as $css): ?>
    <link rel="stylesheet" href="<?= $base . pk_e($css) ?>">
    <?php endforeach; ?>
</head>

<body>
    <header>
        <?php include __DIR__ . '/../../../resources/header/header.php'; ?>
    </header>
