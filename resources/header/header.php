<?php
require_once __DIR__ . '/../includes/site-base-path.php';
require_once __DIR__ . '/../includes/i18n.php';
$base = site_base_path();

// Pages that are themselves the download destination set $hide_header_cta = true.
$show_header_cta = empty($hide_header_cta);

// The visitor's referral lives in the session, so pages without one skip the offer bar, as do pages that set $hide_offer_bar and visitors who closed it.
$header_offer_days = 0;
$header_offer_text = null;
if (empty($hide_offer_bar) && empty($_COOKIE['argo_offer_bar']) && session_status() === PHP_SESSION_ACTIVE) {
  require_once __DIR__ . '/../../premium_referral_offer.php';
  $header_offer_days = premium_referral_trial_days();
  $header_offer_text = $header_offer_days > 0 ? premium_referral_offer_text($header_offer_days)['bar']
    : (premium_referral_half_price() !== null ? premium_referral_half_price_text()['bar'] : null);
}
?>
<?php if ($header_offer_text !== null): ?>
<div class="offer-bar" id="offer-bar">
  <p class="offer-bar-text">
    <span><?= htmlspecialchars($header_offer_text) ?></span>
    <a class="offer-bar-link" href="<?= $base . site_page_path('pricing/') ?>"><?= t('offer.see_premium') ?></a>
  </p>
  <button type="button" class="offer-bar-close" aria-label="<?= t('offer.close') ?>">
    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
  </button>
</div>
<?php endif; ?>
<!-- BURGER MENU -->
<input class="menu-btn" type="checkbox" id="menu-btn" onclick="headerToggleMenu()">
<label class="menu-icon" id="menu-icon" for="menu-btn"><span class="nav-icon"></span></label>

<div class="header-inner">
  <!-- LOGO -->
  <a href="<?= $base . site_home_path() ?>">
    <img class="logo" id="logo" alt="<?= t('site.logo_alt') ?>" src="<?= $base ?>resources/images/argo-logo/argo-logo-white.png">
  </a>

  <div class="menu-container" id="menu-container">
    <!-- MENU -->
    <nav aria-label="<?= t('nav.main') ?>">
      <ul class="menu">
        <li class="has-dropdown">
          <a class="features" href="<?= $base ?>features/"><?= t('nav.features') ?>
            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6,9 12,15 18,9"/></svg>
          </a>
          <div class="dropdown-menu">
            <div class="dropdown-split">
              <div class="dropdown-side">
                <div class="dropdown-columns">
                  <div class="dropdown-col">
                    <span class="dropdown-col-header"><?= t('nav.automation') ?></span>
                    <a class="dropdown-item" href="<?= $base ?>features/receipt-scanning/"><?= t('feature.receipt_scanning') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/bank-statement-import/"><?= t('feature.bank_import') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/spreadsheet-import/"><?= t('feature.spreadsheet_import') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/predictive-analytics/"><?= t('feature.predictive') ?></a>
                  </div>
                  <div class="dropdown-col">
                    <span class="dropdown-col-header"><?= t('nav.financial_tools') ?></span>
                    <a class="dropdown-item" href="<?= $base ?>features/expense-revenue-tracking/"><?= t('feature.expense_revenue') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/invoicing/"><?= t('feature.invoicing') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/payroll/"><?= t('feature.payroll') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/report-builder/"><?= t('feature.report_builder') ?></a>
                  </div>
                  <div class="dropdown-col">
                    <span class="dropdown-col-header"><?= t('nav.operations') ?></span>
                    <a class="dropdown-item" href="<?= $base ?>features/inventory-management/"><?= t('feature.inventory') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/rental-management/"><?= t('feature.rental') ?></a>
                    <a class="dropdown-item" href="<?= $base ?>features/customer-management/"><?= t('feature.customers') ?></a>
                  </div>
                </div>
                <a class="dropdown-all-features" href="<?= $base ?>features/">
                  <?= t('nav.all_features') ?>
                  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                </a>
              </div>
              <div class="dropdown-vline"></div>
              <div class="dropdown-side">
                <div class="dropdown-columns">
                  <div class="dropdown-col">
                    <span class="dropdown-col-header"><?= t('nav.integrations') ?></span>
                    <a class="dropdown-item" href="<?= $base ?>integrations/stripe/">Stripe</a>
                    <a class="dropdown-item" href="<?= $base ?>integrations/argo-books-api/"><?= t('nav.api') ?></a>
                  </div>
                </div>
                <a class="dropdown-all-features" href="<?= $base ?>integrations/">
                  <?= t('nav.all_integrations') ?>
                  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                </a>
              </div>
            </div>
          </div>
        </li>
        <li><a class="pricing" href="<?= $base . site_page_path('pricing/') ?>"><?= t('nav.pricing') ?></a></li>
        <li><a class="whats-new" href="<?= $base ?>whats-new/"><?= t('nav.whats_new') ?></a></li>
        <li><a class="about-us" href="<?= $base ?>about-us/"><?= t('nav.about') ?></a></li>
        <li><a class="documentation" href="<?= $base ?>documentation/"><?= t('nav.documentation') ?></a></li>
        <li><a class="contact-us" href="<?= $base ?>contact-us/"><?= t('nav.contact') ?></a></li>
      </ul>
    </nav>
  </div>

  <!-- Account Button -->
  <div class="right-container">
    <?php if ($show_header_cta): ?>
    <a class="header-cta" href="<?= $base . site_page_path('downloads/') ?>"><?= t('nav.download') ?></a>
    <?php endif; ?>
    <a id="account-button" class="account-button" href="<?= $base ?>community/users/profile.php">
      <div class="account-avatar">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"
          stroke="currentColor" stroke-width="2">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
          <circle cx="12" cy="7" r="4"></circle>
        </svg>
      </div>
    </a>
  </div>
</div>

<div id="menu" class="hamburger-nav-menu">
  <nav aria-label="<?= t('nav.mobile') ?>">
    <ul>
      <li><a href="<?= $base ?>features/"><?= t('nav.features') ?></a></li>
      <li><a href="<?= $base . site_page_path('pricing/') ?>"><?= t('nav.pricing') ?></a></li>
      <li><a href="<?= $base ?>whats-new/"><?= t('nav.whats_new') ?></a></li>
      <li><a href="<?= $base ?>about-us/"><?= t('nav.about') ?></a></li>
      <li><a href="<?= $base ?>documentation/"><?= t('nav.documentation') ?></a></li>
      <li><a href="<?= $base ?>contact-us/"><?= t('nav.contact_mobile') ?></a></li>
      <li><a href="<?= $base ?>community/users/login.php" id="mobile-account-link"><?= t('nav.account') ?></a></li>
    </ul>
  </nav>
</div>

<script>
  const menu = document.getElementById('menu');
  const header = document.querySelector('header');
  const menuBtn = document.getElementById('menu-btn');
  const menuIcon = document.getElementById('menu-icon');
  let lastScroll = 0;

  function headerToggleMenu() {
    if (!menu.classList.contains('active')) {
      // Opening the menu
      menu.classList.add('active');

      const currentMenuHeight = menu.scrollHeight;
      menu.style.height = currentMenuHeight + 'px';

      document.body.classList.add('menu-open');
    } else {
      // Closing the menu
      menu.classList.remove('active');
      menu.style.height = '0';
      document.body.classList.remove('menu-open');
    }
  }

  // Sticky header functionality
  window.addEventListener('scroll', () => {
    const currentScroll = window.pageYOffset;

    // Add sticky class only after scrolling past header height
    if (currentScroll > header.offsetHeight) {
      header.classList.add('sticky');

      // Show header when scrolling up, hide when scrolling down
      if (currentScroll < lastScroll) {
        header.classList.add('show');
      } else {
        header.classList.remove('show');
      }
    } else {
      header.classList.remove('sticky', 'show');
    }

    lastScroll = currentScroll;
  });

  // Close menu when clicking outside
  document.addEventListener('click', (e) => {
    // Don't close if clicking header
    if (menuIcon.contains(e.target)) {
      return;
    }

    // Close only if menu is active and click is outside
    if (menu.classList.contains('active') && !header.contains(e.target)) {
      menuBtn.checked = false;
      headerToggleMenu();
    }
  });

  // Handle window resize to ensure menu works properly
  window.addEventListener('resize', function () {
    // If menu is open and we resize to desktop, close it
    if (window.innerWidth > 900 && menu.classList.contains('active')) {
      menuBtn.checked = false;
      headerToggleMenu();
    }
  });

  // Dropdown touch support for mobile/tablet
  (function() {
    var dropdownLi = document.querySelector('.has-dropdown');
    if (!dropdownLi) return;
    var dropdownLink = dropdownLi.querySelector(':scope > a');

    dropdownLink.addEventListener('click', function(e) {
      // Only intercept on touch devices
      if (!('ontouchstart' in window || navigator.maxTouchPoints > 0)) return;
      if (dropdownLi.classList.contains('dropdown-open')) {
        // Second tap: navigate
        return;
      }
      // First tap: toggle dropdown open
      e.preventDefault();
      dropdownLi.classList.add('dropdown-open');
    });

    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
      if (!dropdownLi.contains(e.target)) {
        dropdownLi.classList.remove('dropdown-open');
      }
    });
  })();

  (function() {
    var offerBar = document.getElementById('offer-bar');
    if (!offerBar) return;
    offerBar.querySelector('.offer-bar-close').addEventListener('click', function() {
      // A cookie with no expiry lasts until the browser closes, and the server leaves the bar out of every page while it is set.
      document.cookie = 'argo_offer_bar=closed; path=/; SameSite=Lax';
      offerBar.remove();
    });
  })();
</script>
