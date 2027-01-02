<?php
// The data processing agreement for partners that share a member list, signed online at the foot of the page.

session_start();
require_once __DIR__ . '/../partials/schema.php';
require_once __DIR__ . '/../partials/fonts.php';
require_once __DIR__ . '/../partials/bot-trap.php';
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../rate_limit_helper.php';
require_once __DIR__ . '/../partners/lib/dpa_text.php';
require_once __DIR__ . '/../resources/icons.php';

function dpa_send_pdf(string $pdf, string $filename): never
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}

if (($_GET['pdf'] ?? '') === '1') {
    dpa_send_pdf(dpa_pdf(), dpa_pdf_filename());
}

// The signed copy is offered from the session only, since the email carries the lasting copy.
if (($_GET['download'] ?? '') === 'signed') {
    $signed = $_SESSION['dpa_signed'] ?? null;
    if (!is_array($signed) || empty($signed['pdf'])) {
        header('Location: dpa.php#sign', true, 303);
        exit;
    }
    dpa_send_pdf(base64_decode($signed['pdf']), $signed['filename']);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$fields = dpa_signature_fields([]);
$errors = [];
$formError = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $fields = dpa_signature_fields($_POST);
    if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $formError = 'This page was open for a long time, so please sign again.';
    } elseif (bot_trap_caught()) {
        unset($_SESSION['dpa_signed']);
        header('Location: dpa.php?signed=1#sign', true, 303);
        exit;
    } elseif ($fields['errors'] !== []) {
        $errors = $fields['errors'];
    } elseif ($pdo === null) {
        $formError = "Signing isn't available right now. Please try again in a few minutes.";
    } elseif (rate_limit_hit('dpa_sign_ip', get_client_ip())) {
        $formError = 'This connection has signed several times already. Please try again in ' . rate_limit_wait_phrase('dpa_sign_ip') . '.';
    } else {
        require_once __DIR__ . '/../partners/lib/dpa.php';
        try {
            $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
            $result = dpa_sign($pdo, $fields, dpa_partner_for_signer($pdo, $userId, $fields['organisation']), get_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $_SESSION['dpa_signed'] = [
                'pdf' => base64_encode($result['pdf']),
                'filename' => dpa_pdf_filename($fields['organisation']),
                'organisation' => $fields['organisation'],
                'email' => $fields['signer_email'],
                'emailed' => $result['emailed'],
                'token' => bin2hex(random_bytes(8)),
            ];
            header('Location: dpa.php?signed=1#sign', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('dpa: signing failed: ' . $e->getMessage());
            $formError = "We couldn't record your signature. Please try again in a few minutes.";
        }
    }
}

$signed = isset($_GET['signed']) ? ($_SESSION['dpa_signed'] ?? []) : null;
$base = '../';
$fieldError = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<p class="dpa-field-error" id="' . $key . '-error">' . htmlspecialchars($errors[$key]) . '</p>' : '';
};
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="The Argo Books data processing agreement for partner organisations that share a member list: what we store, what we do with it, and how we keep it safe. Sign it online.">

    <meta property="og:title" content="Data Processing Agreement - Argo Books">
    <meta property="og:description" content="What Argo Books does with a partner's member list, and how it is kept safe. Sign it online.">
    <meta property="og:url" content="https://argorobots.com/legal/dpa.php">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Data Processing Agreement - Argo Books">
    <meta name="twitter:description" content="What Argo Books does with a partner's member list, and how it is kept safe.">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <link rel="canonical" href="https://argorobots.com/legal/dpa.php">
    <?php if ($signed !== null || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
    <meta name="robots" content="noindex,follow">
    <?php endif; ?>

    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Data Processing Agreement" => "/legal/dpa.php"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Data Processing Agreement - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>

    <?= argo_font_links('dashboard') ?>

    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../partners/style.css">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dpa.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/header/dark.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body class="pk-page dpa-page">
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <div class="legal-container">
        <article class="legal-content">
            <div class="dpa-head">
                <div>
                    <h1>Data Processing Agreement</h1>
                    <p class="dpa-lede"><?= htmlspecialchars(dpa_lede()) ?></p>
                </div>
                <a class="pk-btn pk-btn-outline pk-btn-sm" href="dpa.php?pdf=1"><?= svg_icon('download', 16) ?> Download PDF</a>
            </div>

            <div class="dpa-short">
                <p class="dpa-short-title">In short</p>
                <p><?= htmlspecialchars(dpa_in_short()) ?></p>
            </div>

            <?php foreach (dpa_sections() as $section): ?>
            <h2><?= htmlspecialchars($section['title']) ?></h2>
            <?php foreach ($section['blocks'] as [$type, $content]): ?>
            <?php if ($type === 'ul'): ?>
            <ul>
                <?php foreach ($content as $item): ?>
                <li><?= dpa_inline_html($item, $base) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p><?= dpa_inline_html($content, $base) ?></p>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php endforeach; ?>

            <section class="dpa-sign" id="sign" aria-labelledby="sign-title">
                <?php if ($signed !== null): ?>
                <div class="dpa-signed">
                    <span class="dpa-signed-icon"><?= svg_icon('circle-check', 26) ?></span>
                    <div>
                        <h2 id="sign-title">Signed. Thank you.</h2>
                        <?php if (!empty($signed['pdf'])): ?>
                        <p>The agreement is signed for <?= htmlspecialchars($signed['organisation']) ?>.
                            <?= $signed['emailed'] ? 'We emailed a signed copy to ' . htmlspecialchars($signed['email']) . '.' : 'Download the signed copy below and keep it with your records.' ?>
                            We keep a record of your signature on file.</p>
                        <a class="pk-btn pk-btn-primary" href="dpa.php?download=signed" id="dpa-download"><?= svg_icon('download', 16) ?> Download the signed PDF</a>
                        <?php else: ?>
                        <p>We emailed a signed copy to the address you gave, and we keep a record of your signature on file.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($signed['pdf'])): ?>
                <script>
                    (function () {
                        var key = 'dpa-downloaded-<?= htmlspecialchars($signed['token'] ?? '') ?>';
                        if (sessionStorage.getItem(key) === '1') {
                            return;
                        }
                        sessionStorage.setItem(key, '1');
                        window.location.href = document.getElementById('dpa-download').href;
                    })();
                </script>
                <?php endif; ?>
                <?php else: ?>
                <h2 id="sign-title">Sign for your organisation</h2>
                <p class="dpa-sign-sub">We email a signed copy to you and keep a record of your signature on file.</p>

                <?php if ($formError !== null): ?>
                <div class="pk-note pk-note-red" role="alert"><?= svg_icon('alert-circle', 18) ?><span><?= htmlspecialchars($formError) ?></span></div>
                <?php endif; ?>

                <form method="post" action="dpa.php#sign" class="dpa-form" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <?php bot_trap_field(); ?>
                    <div class="dpa-grid">
                        <div class="pk-field">
                            <label class="pk-label" for="organisation">Organisation</label>
                            <input class="pk-input" type="text" id="organisation" name="organisation" maxlength="150" autocomplete="organization" required value="<?= htmlspecialchars($fields['organisation']) ?>"<?= isset($errors['organisation']) ? ' aria-invalid="true" aria-describedby="organisation-error"' : '' ?>>
                            <?= $fieldError('organisation') ?>
                        </div>
                        <div class="pk-field">
                            <label class="pk-label" for="signer_name">Your name</label>
                            <input class="pk-input" type="text" id="signer_name" name="signer_name" maxlength="100" autocomplete="name" required value="<?= htmlspecialchars($fields['signer_name']) ?>"<?= isset($errors['signer_name']) ? ' aria-invalid="true" aria-describedby="signer_name-error"' : '' ?>>
                            <?= $fieldError('signer_name') ?>
                        </div>
                        <div class="pk-field">
                            <label class="pk-label" for="signer_role">Your role</label>
                            <input class="pk-input" type="text" id="signer_role" name="signer_role" maxlength="100" autocomplete="organization-title" required value="<?= htmlspecialchars($fields['signer_role']) ?>"<?= isset($errors['signer_role']) ? ' aria-invalid="true" aria-describedby="signer_role-error"' : '' ?>>
                            <?= $fieldError('signer_role') ?>
                        </div>
                        <div class="pk-field">
                            <label class="pk-label" for="signer_email">Email</label>
                            <input class="pk-input" type="email" id="signer_email" name="signer_email" maxlength="255" autocomplete="email" required value="<?= htmlspecialchars($fields['signer_email']) ?>"<?= isset($errors['signer_email']) ? ' aria-invalid="true" aria-describedby="signer_email-error"' : '' ?>>
                            <?= $fieldError('signer_email') ?>
                        </div>
                    </div>
                    <label class="pk-check dpa-agree">
                        <input type="checkbox" name="agree" value="1" required<?= $fields['agree'] ? ' checked' : '' ?>>
                        <span>I can sign for this organisation, and I agree to this Data Processing Agreement.</span>
                    </label>
                    <?= $fieldError('agree') ?>
                    <button type="submit" class="pk-btn pk-btn-primary dpa-submit">Sign and download the PDF</button>
                </form>
                <?php endif; ?>
            </section>
        </article>
    </div>

    </main>
    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>
