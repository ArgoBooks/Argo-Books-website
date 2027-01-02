<?php require_once __DIR__ . '/../partials/schema.php';
require_once __DIR__ . '/../partials/fonts.php'; ?>
<?php require_once __DIR__ . '/../resources/icons.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="Argo">

    <!-- SEO Meta Tags -->
    <meta name="description"
        content="Leave a review for Argo Books on G2. One review counts on G2, Capterra, Software Advice and GetApp. See how G2 verifies you and what stays private.">
    <meta name="keywords"
        content="argo books review, g2 review, capterra review, leave a review, software review, accounting software review">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Leave a Review - Argo Books">
    <meta property="og:description"
        content="Help others discover Argo Books. Leave a review on G2, which also shows it on Capterra, Software Advice and GetApp.">
    <meta property="og:url" content="https://argorobots.com/review/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Leave a Review - Argo Books">
    <meta name="twitter:description"
        content="Help others discover Argo Books. Leave a review on G2, which also shows it on Capterra, Software Advice and GetApp.">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/review/">

    <!-- Breadcrumb Schema -->
    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Leave a Review" => "/review/"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Leave a Review - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="../resources/styles/marketing-sections.css">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
    <!-- Brand typefaces (Fraunces display + IBM Plex Sans body), matched to the rest of the site -->
    <?= argo_font_links('default', '    ') ?>
    <link rel="stylesheet" href="../resources/styles/typography.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <?php
        // The app sends people who bought Argo Books on AppSumo here with from=appsumo, because only buyers can review it there.
        $from_appsumo = ($_GET['from'] ?? '') === 'appsumo';
        $review_site = $from_appsumo ? 'AppSumo' : 'G2';
        // G2 owns Capterra and collects its reviews, so this one review form covers G2, Capterra, Software Advice and GetApp.
        $review_url = $from_appsumo
            ? 'https://appsumo.com/products/argo-books/reviews/'
            : 'https://www.g2.com/products/argo-books/take_survey';
    ?>

    <!-- =============================================
         HERO
         ============================================= -->
    <section class="hero hero--rise">
        <div class="container">
            <?php if ($from_appsumo): ?>
            <h1>Review Argo Books on AppSumo</h1>
            <p class="hero-subtitle">
                You got Argo Books through AppSumo, and the reviews there are what other buyers read before they decide. If Argo Books has saved you time or simplified your books, a few honest lines on AppSumo help other small businesses find out whether it fits them.
            </p>
            <?php else: ?>
            <h1>Help others discover Argo Books</h1>
            <p class="hero-subtitle">
                If Argo Books has saved you time or simplified your books, a review on G2 is one of the most useful ways to give back. One review counts on G2, Capterra, Software Advice and GetApp, and it helps small businesses find software that fits the way they actually work.
            </p>
            <?php endif; ?>
            <div class="review-prefer-contact">
                <?= svg_icon('message-circle', 18) ?>
                <span>
                    Having an issue? <a href="../contact-us/">Tell us first. We'd love to fix it.</a>
                </span>
            </div>
            <div class="hero-ctas">
                <a href="<?= htmlspecialchars($review_url) ?>" target="_blank" rel="noopener" class="btn-cta btn-cta-primary">
                    <span>Leave a Review on <?= $review_site ?></span>
                    <?= svg_icon('arrow-top-right', 18) ?>
                </a>
                <a href="#what-to-expect" class="btn-cta btn-cta-outline">
                    <span>See What to Expect</span>
                </a>
            </div>
        </div>
    </section>

    <!-- =============================================
         WHAT IS G2? / WHY AN APPSUMO REVIEW MATTERS
         ============================================= -->
    <section class="feature-detail-section rise-section">
        <div class="container">
            <div class="rise-sheet">
            <div class="feature-detail">
                <?php if ($from_appsumo): ?>
                <div class="feature-detail-text">
                    <h2>Why your review matters</h2>
                    <p>
                        AppSumo buyers read the reviews on a product before they buy. A review from someone who runs their own books in Argo Books tells them more than anything we can write about it.
                    </p>
                    <ul class="feature-checklist">
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span>AppSumo only takes reviews from people who bought the product, so yours comes from a real customer</span>
                        </li>
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span>Honest, balanced reviews help us improve and tell us what's working</span>
                        </li>
                    </ul>
                </div>
                <?php else: ?>
                <div class="feature-detail-text">
                    <h2>What G2 is</h2>
                    <p>
                        G2 is a software review site where people compare business tools using reviews from verified users. Your review also counts on Capterra, Software Advice and GetApp, so it reaches more people researching accounting software.
                    </p>
                    <ul class="feature-checklist">
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span>G2 is independent: we don't pay for placement or curate reviews</span>
                        </li>
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span>Honest, balanced reviews help us improve and tell us what's working</span>
                        </li>
                    </ul>
                </div>
                <?php endif; ?>
                <div class="feature-detail-visual">
                    <div class="review-note">
                        <p>I build Argo Books on my own, so reviews are one of the few ways I hear how it holds up in someone else's business. Please be honest, including about what's missing or annoying. Critical reviews tell me what to fix next.</p>
                        <p class="review-note-sign">Evan, founder of Argo Books</p>
                    </div>
                </div>
            </div>
            </div>
        </div>
    </section>

    <?php if ($from_appsumo): ?>
    <!-- =============================================
         HOW TO REVIEW ON APPSUMO: 3 steps
         ============================================= -->
    <section id="what-to-expect" class="how-it-works">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">How to leave your review</h2>
            </div>
            <div class="steps-grid">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <h3>Sign in to AppSumo</h3>
                    <p>Use the AppSumo account you bought Argo Books with. AppSumo only opens the review form to buyers.</p>
                </div>
                <div class="step-card">
                    <div class="step-number">2</div>
                    <h3>Give your rating</h3>
                    <p>Choose Write a review, then rate Argo Books from one to five tacos, which is how AppSumo does stars.</p>
                </div>
                <div class="step-card">
                    <div class="step-number">3</div>
                    <h3>Say what you think</h3>
                    <p>Write how you use Argo Books, what works and what could be better. Other buyers see it on the Argo Books page on AppSumo.</p>
                </div>
            </div>
        </div>
    </section>
    <?php else: ?>
    <!-- =============================================
         WHAT YOU'LL SEE
         ============================================= -->
    <section id="what-to-expect" class="feature-detail-section" style="background: var(--gray-50);">
        <div class="container">
            <div class="feature-detail reversed">
                <div class="feature-detail-text">
                    <h2>Verifying you're a real person</h2>
                    <p>
                        Before publishing your review, G2 needs to confirm you're genuinely a user of Argo Books and not a bot, a competitor, or someone connected to us. You'll sign in first, with LinkedIn, Google, or a new G2 account.
                    </p>
                    <ul class="feature-checklist">
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span><strong>Sign in with LinkedIn or a work email:</strong> the fastest path. G2 says a work email helps its moderators verify you more quickly than a Gmail or Hotmail address.</span>
                        </li>
                        <li>
                            <?= svg_icon('check', 20) ?>
                            <span><strong>Add a screenshot of Argo Books in use:</strong> it shows G2 you really use the app, and with a personal Gmail address G2 needs one. Screenshots are never made public.</span>
                        </li>
                    </ul>
                    <div class="review-callout">
                        <?= svg_icon('info', 18) ?>
                        <span>The most common reason a review doesn't get published is missing verification details. A work email or a screenshot fixes it.</span>
                    </div>
                </div>
                <div class="feature-detail-visual">
                    <div class="review-screenshot-frame">
                        <div class="review-screenshot-fallback">
                            <?= svg_icon('shield-check', 56) ?>
                            <h3>Identity verification</h3>
                            <p>Sign in with LinkedIn, Google or email. G2 checks who you are, and the screenshot you add stays private.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- =============================================
         TIPS FOR A GREAT REVIEW
         ============================================= -->
    <section class="benefits-section">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">Tips for a useful review</h2>
                <p class="section-desc">What makes a review useful to the next business owner reading it.</p>
            </div>
            <div class="benefits-grid benefits-grid--three">
                <div class="benefit-card">
                    <div class="benefit-card-icon">
                        <?= svg_icon('search', 22) ?>
                    </div>
                    <h3>Be specific &amp; relevant</h3>
                    <p>Share concrete examples of features you liked or disliked. Details from your day-to-day use are more useful to readers than general impressions.</p>
                </div>
                <div class="benefit-card">
                    <div class="benefit-card-icon">
                        <?= svg_icon('user', 22) ?>
                    </div>
                    <h3>Be authentic</h3>
                    <p>Write in your own words about your genuine experience.<?php if (!$from_appsumo): ?> G2 can turn down a review that reads as if AI wrote it.<?php endif; ?></p>
                </div>
                <div class="benefit-card">
                    <div class="benefit-card-icon">
                        <?= svg_icon('analytics', 22) ?>
                    </div>
                    <h3>Be balanced</h3>
                    <p>Cover what works and what could be better. A review that only praises is harder for other owners to judge.</p>
                </div>
            </div>
        </div>
    </section>

    <?php if (!$from_appsumo): ?>
    <!-- =============================================
         WHAT'S PUBLISHED VS PRIVATE
         ============================================= -->
    <section class="feature-detail-section">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">What's shared, and what stays private</h2>
                <p class="section-desc">G2 publishes enough information to make a review credible, and you can post anonymously if you'd rather not show your name.</p>
            </div>
            <div class="review-privacy-grid">
                <div class="review-privacy-card review-privacy-public">
                    <div class="review-privacy-card-icon">
                        <?= svg_icon('eye', 22) ?>
                    </div>
                    <h3>Shown publicly</h3>
                    <ul>
                        <li><?= svg_icon('check', 18) ?><span>Your name and profile photo, unless you post anonymously</span></li>
                        <li><?= svg_icon('check', 18) ?><span>Your job role</span></li>
                        <li><?= svg_icon('check', 18) ?><span>Your industry</span></li>
                        <li><?= svg_icon('check', 18) ?><span>Your rating and what you wrote</span></li>
                    </ul>
                </div>
                <div class="review-privacy-card review-privacy-private">
                    <div class="review-privacy-card-icon">
                        <?= svg_icon('lock', 22) ?>
                    </div>
                    <h3>Kept private</h3>
                    <ul>
                        <li><?= svg_icon('check', 18) ?><span>Your email address</span></li>
                        <li><?= svg_icon('check', 18) ?><span>The screenshot you add to verify you</span></li>
                        <li><?= svg_icon('check', 18) ?><span>Your name, photo and company, if you post anonymously</span></li>
                        <li><?= svg_icon('check', 18) ?><span>Who you are, from us too: G2 doesn't share an anonymous reviewer's details with us</span></li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- =============================================
         WHAT HAPPENS AFTER YOU SUBMIT: 3 steps
         ============================================= -->
    <section class="how-it-works">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">What happens after you submit</h2>
            </div>
            <div class="steps-grid">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <h3>You submit your review</h3>
                    <p>Sign in, then fill in the rating, what you like, what could be better, and how you use Argo Books. Add a screenshot of the app if you can.</p>
                </div>
                <div class="step-card">
                    <div class="step-number">2</div>
                    <h3>G2 checks it</h3>
                    <p>An automatic filter runs first, then G2's team reads every review by hand before it goes live. If something is missing, they email you the reason so you can fix it.</p>
                </div>
                <div class="step-card">
                    <div class="step-number">3</div>
                    <h3>Your review goes live</h3>
                    <p>Once approved, it counts toward Argo Books' rating on G2, Capterra, Software Advice and GetApp.</p>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    </main>

    <!-- =============================================
         FINAL CTA + Footer (dark wrapper)
         ============================================= -->
    <div class="dark-section-wrapper">
        <section class="cta-section">
            <div class="container">
                <div class="cta-card">
                    <h2>Leave a review on <?= $review_site ?></h2>
                    <p>Your review helps other small business owners decide whether Argo Books fits them. Thank you for taking the time.</p>
                    <div class="cta-buttons">
                        <a href="<?= htmlspecialchars($review_url) ?>" target="_blank" rel="noopener" class="btn-cta btn-cta-primary">
                            <span>Leave a Review on <?= $review_site ?></span>
                            <?= svg_icon('arrow-top-right', 18) ?>
                        </a>
                        <a href="../contact-us/" class="btn-cta btn-cta-ghost">
                            <span>Or Send Us Feedback Directly</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <footer class="footer">
            <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
        </footer>
    </div>

</body>

</html>
