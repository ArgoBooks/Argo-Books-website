<?php require_once __DIR__ . '/../resources/icons.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Community Guidelines - Argo Community</title>

    <script src="../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="guidelines.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/header/dark.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>

    <div class="guidelines-container">
        <div class="guidelines-header">
            <h1>Community Guidelines</h1>
            <p>Help us keep the community friendly, professional, and productive.</p>
        </div>

        <a href="index.php" class="link-no-underline back-link">
            <?= svg_icon('arrow-back', 16) ?>
            Back to Community
        </a>

        <!-- General Rules -->
        <div class="guidelines-section">
            <h3>General Rules</h3>
            <ul class="guidelines-list">
                <li>Be respectful and constructive in all interactions.</li>
                <li>Search before posting to avoid duplicate questions or requests.</li>
                <li>Keep discussions relevant to the Argo Books project.</li>
                <li>Use clear titles and provide context and details in your posts.</li>
                <li>No spam, advertising or self-promotion.</li>
                <li>Use votes to highlight helpful posts and comments.</li>
                <li>Use comments for clarification and keep them civil.</li>
                <li>Include useful information when reporting bugs or requesting features.</li>
                <li>Moderators may edit or remove posts that don't follow these guidelines.</li>
            </ul>
        </div>

        <!-- Professional Conduct -->
        <div class="guidelines-section">
            <h3>Professional Conduct</h3>
            <ul class="guidelines-list">
                <li>Maintain professional language appropriate for a business software community.</li>
                <li>Avoid personal attacks, harassment, or discriminatory language.</li>
                <li>Respect differing experience levels, and business needs.</li>
                <li>Stay patient when helping newcomers or explaining concepts.</li>
                <li>Focus on the software issue, not personal characteristics of other users.</li>
            </ul>
        </div>

        <!-- Prohibited Content -->
        <div class="guidelines-section">
            <h3>Prohibited Content</h3>
            <ul class="guidelines-list">
                <li>Sexual, explicit, or inappropriate content of any kind.</li>
                <li>Hate speech, harassment, threats, or discriminatory content.</li>
                <li>Illegal activities or content that violates laws.</li>
                <li>Malicious software, viruses, or security exploits.</li>
                <li>Doxxing or sharing personal information without consent.</li>
                <li>Impersonation of other users, companies, or Argo team members.</li>
                <li>Copyright infringement or unauthorized sharing of proprietary content.</li>
                <li>Excessive profanity or inappropriate language.</li>
                <li>Off-topic discussions unrelated to Argo Books.</li>
            </ul>
        </div>

        <!-- Privacy & Security -->
        <div class="guidelines-section">
            <h3>Privacy & Security Guidelines</h3>
            <ul class="guidelines-list">
                <li>Never share your license keys, passwords, or account credentials publicly. Admins will never ask you
                    for your key or personal information!</li>
                <li>Avoid sharing detailed customer information or financial data.</li>
                <li>Report security vulnerabilities privately through the <a href="../contact-us/?subject=support#contact">contact form</a>.</li>
                <li>Use discretion when sharing business processes or proprietary workflows.</li>
                <li>Respect the privacy of other community members.</li>
            </ul>
        </div>

        <!-- Account Guidelines -->
        <div class="guidelines-section">
            <h3>Account Guidelines</h3>
            <ul class="guidelines-list">
                <li>One account per person - multiple accounts are not permitted.</li>
                <li>Use a recognizable username, preferably related to your business or real name.</li>
                <li>Complete email verification to ensure account security.</li>
                <li>Keep your contact information current for important updates.</li>
                <li>Don't share accounts or let others post using your credentials.</li>
            </ul>
        </div>

        <!-- Enforcement -->
        <div class="guidelines-section">
            <h3>Enforcement & Consequences</h3>
            <ul class="guidelines-list">
                <li><strong>First violation:</strong> Warning and content removal.</li>
                <li><strong>Repeated violations:</strong> Temporary account suspension (1-7 days).</li>
                <li><strong>Serious violations:</strong> Permanent account ban and content removal.</li>
                <li>Appeals can be submitted through the <a href="../contact-us/?subject=support#contact">contact form</a>.</li>
                <li>Moderators have final discretion in enforcement decisions.</li>
            </ul>
        </div>

        <!-- Reporting -->
        <div class="guidelines-section">
            <h3>Reporting Issues</h3>
            <ul class="guidelines-list">
                <li>Use the report button on posts or comments that violate guidelines.</li>
                <li>For urgent issues, send a message through the <a href="../contact-us/?subject=support#contact">contact form</a>.</li>
                <li>Provide specific details about the violation when reporting.</li>
                <li>Don't publicly call out violations - use the proper reporting channels.</li>
                <li>False or malicious reports may result in penalties for the reporter.</li>
            </ul>
        </div>
    </div>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>