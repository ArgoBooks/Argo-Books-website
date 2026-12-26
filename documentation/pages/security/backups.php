<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Regular Backups';
$pageDescription = 'Learn how to create and restore backups of your Argo Books data to prevent data loss.';
$currentPage = 'backups';
$pageCategory = 'security';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>Regularly backing up your business data protects you against data loss from hardware failure, accidental deletion, or other unexpected events. We recommend creating backups at least weekly, or after entering significant amounts of new data.</p>

            <h2>Automatic Backups</h2>
            <p>Argo Books can keep dated copies of your company for you. Automatic backups are off until you turn them on.</p>
            <ol class="steps-list">
                <li>Go to "Settings" and select the "Backups" tab</li>
                <li>Turn on "Back up automatically"</li>
                <li>Under "How often", choose "Every time I save", "Once a day" or "Once a week". A copy is made after a save, when one is due</li>
                <li>Under "Copies to keep", choose how many copies to keep: 3, 5, 10 or 25. Older copies are removed once a newer one has been written</li>
                <li>Leave "Copy before imports" on to take an extra copy before an import or a restore, so you can go back if an import isn't what you wanted</li>
            </ol>
            <p>Copies go in an <strong>Argo Books Backups</strong> folder beside your company file. Use "Choose folder" to keep them somewhere else, such as a second drive, which also protects them if the drive holding your company file fails. "Back up now" makes a copy straight away, and "Open folder" shows you where they are.</p>
            <p>When your company has a password, its copies are locked with it, and they follow your company when you rename it. If you add or change the password, Argo Books locks the copies it has already made with the new one.</p>

            <h2>Creating a Backup</h2>
            <ol class="steps-list">
                <li>Open your company file in Argo Books</li>
                <li>Click "File" in the header, then select "Export As..."</li>
                <li>Make sure you're in the "Backup File" tab</li>
                <li>Click "Export"</li>
                <li>Choose a location to save the backup file, then click "Save"</li>
            </ol>
            <p>Backup files are saved with the <strong>.argobk</strong> extension.</p>

            <h2>Restoring from a Backup</h2>
            <p>To restore a copy made by automatic backups, go to Settings &gt; Backups and click "Restore" next to the copy you want. To restore a backup file you saved yourself:</p>
            <ol class="steps-list">
                <li>Open Argo Books</li>
                <li>Click "File" and select "Import"</li>
                <li>Select "Backup File (.argobk)"</li>
                <li>Navigate to your backup file and open it</li>
            </ol>
            <p>Either way, Argo Books asks where to save the restored company, then opens it as a new company file. Your current company file is left as it is.</p>

            <div class="info-box">
                <strong>Tip:</strong> Argo Books stores all your company data in a single <strong>.argo</strong> file. You can also back up simply by copying this file to another location. To reopen a copied <strong>.argo</strong> file, use File &gt; "Open Company..."
            </div>

            <h2>Backup Best Practices</h2>
            <ul>
                <li><strong>Back up regularly:</strong> At least once a week, or after any major data entry session. Automatic backups do this for you</li>
                <li><strong>Use multiple locations:</strong> Store backups on a different device, external drive, or cloud storage service</li>
                <li><strong>Keep multiple versions:</strong> Don't overwrite old backups. Keep several recent copies in case you need to go back further</li>
                <li><strong>Test your backups:</strong> Periodically open a backup file to verify it contains your data correctly</li>
            </ul>

            <div class="page-navigation">
                <a href="password.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Password Protection</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
