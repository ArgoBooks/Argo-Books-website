<?php require_once __DIR__ . '/../includes/site-base-path.php'; require_once __DIR__ . '/../includes/i18n.php'; $base = site_base_path(); ?>
<div class="footer-content">
  <div class="footer-section">
    <img src="<?= $base ?>resources/images/argo-logo/argo-logo-white.png" alt="<?= t('site.logo_alt') ?>" class="footer-logo">
    <p><?= t('footer.made_in') ?> <img src="<?= $base ?>resources/images/canada-flag.svg" alt="<?= t('footer.flag_alt') ?>" width="24" height="12" style="vertical-align: middle; display: inline-block; margin-left: 4px;"></p>
  </div>
  <div class="footer-section">
    <h3><?= t('footer.features') ?></h3>
    <ul class="footer-links">
      <li><a href="<?= $base ?>features/receipt-scanning/"><?= t('footer.ai_receipts') ?></a></li>
      <li><a href="<?= $base ?>features/expense-revenue-tracking/"><?= t('footer.expense_revenue') ?></a></li>
      <li><a href="<?= $base ?>features/predictive-analytics/"><?= t('footer.predictive') ?></a></li>
      <li><a href="<?= $base ?>features/inventory-management/"><?= t('footer.inventory') ?></a></li>
      <li><a href="<?= $base ?>features/invoicing/"><?= t('footer.invoicing') ?></a></li>
      <li><a href="<?= $base . site_page_path('payroll/') ?>"><?= t('footer.payroll') ?></a></li>
      <li><a href="<?= $base ?>catch-up-bookkeeping/"><?= t('footer.catch_up') ?></a></li>
      <li><a href="<?= $base ?>features/"><?= t('footer.all_features') ?></a></li>
    </ul>
  </div>
  <div class="footer-section">
    <h3><?= t('footer.who_for') ?></h3>
    <ul class="footer-links">
      <li><a href="<?= $base ?>for-contractors/"><?= t('footer.contractors') ?></a></li>
      <li><a href="<?= $base ?>for-landscapers/"><?= t('footer.landscapers') ?></a></li>
      <li><a href="<?= $base ?>for-cleaning-companies/"><?= t('footer.cleaning') ?></a></li>
      <li><a href="<?= $base . site_page_path('affiliates/accountants/') ?>"><?= t('footer.accountants') ?></a></li>
      <li><a href="<?= $base ?>who-its-for/"><?= t('footer.all_industries') ?></a></li>
    </ul>
  </div>
  <div class="footer-section">
    <h3><?= t('footer.compare') ?></h3>
    <ul class="footer-links">
      <li><a href="<?= $base ?>compare/"><?= t('footer.compare_argo') ?></a></li>
      <li><a href="<?= $base ?>best-free-accounting-software-for-small-business/"><?= t('footer.best_free') ?></a></li>
      <li><a href="<?= $base ?>best-quickbooks-alternatives/"><?= t('footer.quickbooks') ?></a></li>
      <li><a href="<?= $base ?>xero-alternatives/"><?= t('footer.xero') ?></a></li>
      <li><a href="<?= $base ?>accounting-software-for-mac/"><?= t('footer.mac') ?></a></li>
      <li><a href="<?= $base ?>free-accounting-software-canada/"><?= t('footer.canada') ?></a></li>
      <li><a href="<?= $base ?>moving-off-xero/"><?= t('footer.xero_aunz') ?></a></li>
      <li><a href="<?= $base ?>myob-accountright-offline/"><?= t('footer.myob') ?></a></li>
      <li><a href="<?= $base ?>best-accounting-software-for-photographers/"><?= t('footer.photographers') ?></a></li>
      <li><a href="<?= $base ?>best-invoicing-software-for-small-business/"><?= t('footer.best_invoicing') ?></a></li>
      <li><a href="<?= $base ?>best-free-ai-receipt-scanner/"><?= t('footer.receipt_scanners') ?></a></li>
    </ul>
  </div>
  <div class="footer-section">
    <h3><?= t('footer.legal') ?></h3>
    <ul class="footer-links">
      <li><a href="<?= $base ?>legal/terms.php"><?= t('footer.terms') ?></a></li>
      <li><a href="<?= $base ?>legal/privacy.php"><?= t('footer.privacy') ?></a></li>
      <li><a href="<?= $base ?>legal/refund.php"><?= t('footer.refund') ?></a></li>
      <li><a href="<?= $base ?>legal/eula.php"><?= t('footer.eula') ?></a></li>
    </ul>
  </div>
  <div class="footer-section">
    <h3><?= t('footer.company') ?></h3>
    <ul class="footer-links">
      <li><a href="<?= $base ?>about-us/"><?= t('footer.about') ?></a></li>
      <li><a href="<?= $base ?>contact-us/"><?= t('footer.contact') ?></a></li>
      <li><a href="<?= $base ?>guides/"><?= t('footer.guides') ?></a></li>
      <li><a href="<?= $base ?>tools/"><?= t('footer.tools') ?></a></li>
      <li><a href="<?= $base ?>affiliates/"><?= t('footer.affiliates') ?></a></li>
      <li><a href="<?= $base ?>review/"><?= t('footer.review') ?></a></li>
    </ul>
  </div>
</div>
<div class="footer-bottom">
  <nav class="footer-languages" aria-label="<?= t('footer.languages') ?>">
    <?php foreach (site_languages() as $footer_lang => $footer_lang_name): ?>
    <a href="<?= $base . site_language_menu_path($footer_lang) ?>" hreflang="<?= $footer_lang ?>" lang="<?= $footer_lang ?>"<?= $footer_lang === site_lang() ? ' aria-current="true"' : '' ?>><?= htmlspecialchars($footer_lang_name) ?></a>
    <?php endforeach; ?>
  </nav>
  <p><?= t('footer.copyright') ?></p>
</div>
<?php
// JS-confirmation beacon (bot filter for the marketing funnel); shared with
// shared/layout.php via the single partial.
$confirm_url_js = json_encode(($base ?? '/') . 'api/referral/confirm.php');
include __DIR__ . '/../referral-confirm-beacon.php';
?>
