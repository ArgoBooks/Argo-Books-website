-- License keys table
CREATE TABLE IF NOT EXISTS license_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    license_key VARCHAR(255) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL,
    user_id INT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    activated TINYINT(1) DEFAULT 0,
    activation_date DATETIME DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    transaction_id VARCHAR(100),
    order_id VARCHAR(100),
    payment_method VARCHAR(50),
    payment_intent VARCHAR(100),
    review_email_sent_at DATETIME DEFAULT NULL,
    review_email_variant VARCHAR(20) DEFAULT NULL COMMENT 'active, inactive, or manually_skipped',
    review_email_token CHAR(48) DEFAULT NULL,
    INDEX idx_license_keys_user_id (user_id),
    UNIQUE KEY uk_review_email_token (review_email_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin users table
CREATE TABLE IF NOT EXISTS admin_users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    two_factor_secret VARCHAR(100),
    two_factor_enabled TINYINT(1) DEFAULT 0,
    last_2fa_counter BIGINT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_login DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For existing installs, add the TOTP replay-prevention column:
--   ALTER TABLE admin_users
--     ADD COLUMN last_2fa_counter BIGINT NOT NULL DEFAULT 0 AFTER two_factor_enabled;

-- Trusted admin devices (skip TOTP step on opted-in devices for 30 days).
-- Split-token pattern: cookie holds "selector.validator"; DB stores selector
-- in plaintext (for O(1) lookup) and a SHA-256 hash of the validator so a DB
-- read cannot impersonate the user. The trust cookie ONLY bypasses TOTP;
-- the password step is still required on every login.
CREATE TABLE IF NOT EXISTS admin_trusted_devices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    selector CHAR(16) NOT NULL UNIQUE,
    validator_hash CHAR(64) NOT NULL,
    label VARCHAR(120),
    user_agent VARCHAR(255),
    ip_address VARCHAR(45),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    CONSTRAINT fk_atd_user FOREIGN KEY (user_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    INDEX idx_atd_user_id (user_id),
    INDEX idx_atd_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create users table
CREATE TABLE IF NOT EXISTS community_users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    bio TEXT,
    avatar VARCHAR(255),
    role VARCHAR(20) DEFAULT 'user',
    email_verified BOOLEAN DEFAULT 0,
    verification_code VARCHAR(10),
    reset_token VARCHAR(100),
    reset_token_expiry DATETIME,
    email_change_new_email VARCHAR(100) DEFAULT NULL,
    email_change_code VARCHAR(10) DEFAULT NULL,
    email_change_expires_at DATETIME DEFAULT NULL,
    email_change_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_login DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deletion_scheduled_at DATETIME DEFAULT NULL,
    email_pref_product_updates BOOLEAN NOT NULL DEFAULT 0,
    email_pref_tips_onboarding BOOLEAN NOT NULL DEFAULT 0,
    email_pref_reviews BOOLEAN NOT NULL DEFAULT 0,
    email_pref_promotions BOOLEAN NOT NULL DEFAULT 0,
    email_pref_community_digest BOOLEAN NOT NULL DEFAULT 0,
    email_pref_unsubscribe_token CHAR(48) DEFAULT NULL,
    UNIQUE KEY uk_email_pref_unsubscribe_token (email_pref_unsubscribe_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For existing installs, add the email-change code columns (pending address,
-- code, expiry, guess count):
--   ALTER TABLE community_users
--     ADD COLUMN email_change_new_email VARCHAR(100) DEFAULT NULL AFTER reset_token_expiry,
--     ADD COLUMN email_change_code VARCHAR(10) DEFAULT NULL AFTER email_change_new_email,
--     ADD COLUMN email_change_expires_at DATETIME DEFAULT NULL AFTER email_change_code,
--     ADD COLUMN email_change_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER email_change_expires_at;

-- Create posts table
CREATE TABLE IF NOT EXISTS community_posts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    user_name VARCHAR(50) NOT NULL,
    user_email VARCHAR(100) NOT NULL,
    title VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    post_type VARCHAR(10) NOT NULL,
    status VARCHAR(20) DEFAULT 'open',
    votes INT DEFAULT 0,
    views INT DEFAULT 0,
    metadata TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE SET NULL,
    CHECK (post_type IN ('bug', 'feature')),
    CHECK (status IN ('open', 'in_progress', 'completed', 'declined'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create comments table
CREATE TABLE IF NOT EXISTS community_comments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    post_id INT NOT NULL,
    user_id INT,
    user_name VARCHAR(50) NOT NULL,
    user_email VARCHAR(100) NOT NULL,
    content TEXT NOT NULL,
    votes INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES community_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create votes table
CREATE TABLE IF NOT EXISTS community_votes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    post_id INT NOT NULL,
    user_id INT,
    user_email VARCHAR(100) NOT NULL,
    vote_type TINYINT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES community_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE SET NULL,
    UNIQUE KEY (post_id, user_email),
    CHECK (vote_type IN (-1, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app notifications (e.g. @mentions in posts/comments). Written by
-- community/mentions/mentions.php when a user is mentioned.
CREATE TABLE IF NOT EXISTS user_notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    link VARCHAR(255),
    is_read BOOLEAN DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create comment votes table
CREATE TABLE IF NOT EXISTS comment_votes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    comment_id INT NOT NULL,
    user_id INT,
    user_email VARCHAR(100) NOT NULL,
    vote_type TINYINT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (comment_id) REFERENCES community_comments(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE SET NULL,
    UNIQUE KEY (comment_id, user_email),
    CHECK (vote_type IN (-1, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create post edit history
CREATE TABLE IF NOT EXISTS post_edit_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    post_id INT NOT NULL,
    user_id INT,
    title VARCHAR(255),
    content TEXT,
    metadata TEXT,
    edited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES community_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create remember tokens table
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin notification preferences (single global row, id is always 1).
-- One destination email plus a set of on/off toggles that every admin alert
-- consults. Managed from admin/settings/ (Notifications tab).
CREATE TABLE IF NOT EXISTS admin_notification_prefs (
    id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    notification_email VARCHAR(255) NOT NULL,
    notify_new_posts BOOLEAN NOT NULL DEFAULT 1,
    notify_new_comments BOOLEAN NOT NULL DEFAULT 1,
    notify_new_reports BOOLEAN NOT NULL DEFAULT 1,
    notify_new_customer BOOLEAN NOT NULL DEFAULT 1,
    notify_subscription_cancelled BOOLEAN NOT NULL DEFAULT 1,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_admin_notification_prefs_single_row CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create a view for user profiles
CREATE OR REPLACE VIEW community_user_profiles AS
SELECT 
    u.id,
    u.username,
    u.email,
    u.bio,
    u.avatar,
    u.role,
    u.created_at,
    COUNT(DISTINCT p.id) AS post_count,
    COUNT(DISTINCT c.id) AS comment_count
FROM
    community_users u
LEFT JOIN
    community_posts p ON u.id = p.user_id
LEFT JOIN
    community_comments c ON u.id = c.user_id
GROUP BY
    u.id, u.username, u.email, u.bio, u.avatar, u.role, u.created_at;

-- Create statistics table for more detailed tracking
CREATE TABLE IF NOT EXISTS statistics (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_type VARCHAR(50) NOT NULL, -- 'download_avalonia', 'page_view', etc.
    event_data VARCHAR(255), -- Additional data like version, page, etc.
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    country_code VARCHAR(2),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_type (event_type),
    INDEX idx_created_at (created_at),
    INDEX idx_country_code (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create referral_links table for tracking ad/sponsor sources
CREATE TABLE IF NOT EXISTS referral_links (
    id INT PRIMARY KEY AUTO_INCREMENT,
    source_code VARCHAR(100) NOT NULL UNIQUE,
    name VARCHAR(255) NOT NULL,
    category VARCHAR(20) NOT NULL DEFAULT 'other' COMMENT 'A key from referral_categories() in referral_categories.php',
    description TEXT,
    target_url VARCHAR(500) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    is_active TINYINT(1) DEFAULT 1,
    INDEX idx_source_code (source_code),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create referral_visits table to track visits from referral sources
CREATE TABLE IF NOT EXISTS referral_visits (
    id INT PRIMARY KEY AUTO_INCREMENT,
    source_code VARCHAR(100) NOT NULL,
    page_url VARCHAR(500),
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    country_code VARCHAR(2),
    visited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    converted TINYINT(1) DEFAULT 0,
    license_key VARCHAR(255),
    INDEX idx_source_code (source_code),
    INDEX idx_visited_at (visited_at),
    INDEX idx_converted (converted),
    INDEX idx_country_code (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Content reports table
CREATE TABLE IF NOT EXISTS content_reports (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reporter_user_id INT,
    reporter_email VARCHAR(100) NOT NULL,
    content_type ENUM('post', 'comment', 'user') NOT NULL,
    content_id INT NOT NULL,
    violation_type VARCHAR(50) NOT NULL,
    additional_info TEXT,
    status ENUM('pending', 'resolved', 'dismissed') DEFAULT 'pending',
    resolved_by INT,
    resolved_at DATETIME,
    resolution_action VARCHAR(50),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reporter_user_id) REFERENCES community_users(id) ON DELETE SET NULL,
    FOREIGN KEY (resolved_by) REFERENCES community_users(id) ON DELETE SET NULL,
    INDEX idx_content_type_id (content_type, content_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User bans table
CREATE TABLE IF NOT EXISTS user_bans (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    banned_by INT,
    ban_reason TEXT NOT NULL,
    ban_duration VARCHAR(20) NOT NULL,
    banned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME,
    is_active BOOLEAN DEFAULT 1,
    unbanned_at DATETIME,
    unbanned_by INT,
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE CASCADE,
    FOREIGN KEY (banned_by) REFERENCES community_users(id) ON DELETE SET NULL,
    FOREIGN KEY (unbanned_by) REFERENCES community_users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_is_active (is_active),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Premium Subscriptions table
CREATE TABLE IF NOT EXISTS premium_subscriptions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subscription_id VARCHAR(50) NOT NULL UNIQUE,
    user_id INT DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    billing_cycle ENUM('monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    charged_amount DECIMAL(10,2) NULL COMMENT 'The plan''s price before tax in the buyer''s own currency when Stripe bills it in one other than CAD, such as rupees in India; amount holds its CAD value at the day''s rate',
    charged_currency VARCHAR(3) NULL COMMENT 'The currency of charged_amount, such as INR; NULL when the subscription is billed in CAD',
    price_group VARCHAR(40) NULL COMMENT 'The price group of the Stripe price the subscription is on, such as eur_9_90_incl, from config/local_prices.php; NULL for a CAD price from before price groups',
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL,
    status ENUM('active', 'cancelled', 'expired', 'past_due', 'payment_failed') NOT NULL DEFAULT 'active',
    payment_method VARCHAR(50),
    transaction_id VARCHAR(100),
    stripe_customer_id VARCHAR(255) COMMENT 'Stripe customer ID for recurring billing',
    stripe_subscription_id VARCHAR(255) DEFAULT NULL COMMENT 'Stripe subscription that bills this row; Stripe runs renewals, plan changes and cancellations',
    auto_renew TINYINT(1) DEFAULT 1 COMMENT 'Whether to auto-renew the subscription',
    cancelled_at DATETIME DEFAULT NULL,
    plan_tier ENUM('premium','premium_payroll','premium_payroll_ca','accountant') NOT NULL DEFAULT 'premium' COMMENT 'premium_payroll adds payroll for Canada and the US; premium_payroll_ca adds Canadian payroll only, for lifetime deals and Premium bought before payroll had its own plan; accountant is the free Argo accountants licence.',
    shopify_shop_id INT NULL COMMENT 'The shopify_shops.id whose Shopify plan bills this row.',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'Which environment created this row (APP_ENV at insert time). Admin dashboards filter by current env so dev test data does not pollute prod stats.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_subscription_id (subscription_id),
    INDEX idx_user_id (user_id),
    INDEX idx_email (email),
    INDEX idx_status (status),
    INDEX idx_end_date (end_date),
    INDEX idx_renewal (status, end_date, auto_renew),
    UNIQUE KEY uq_stripe_subscription_id (stripe_subscription_id),
    UNIQUE KEY uq_shopify_shop (shopify_shop_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE premium_subscriptions ADD plan_tier ENUM('premium','premium_payroll','premium_payroll_ca') NOT NULL DEFAULT 'premium' COMMENT 'premium_payroll adds payroll for Canada and the US; premium_payroll_ca adds Canadian payroll only, for lifetime deals and Premium bought before payroll had its own plan.', ADD shopify_shop_id INT NULL COMMENT 'The shopify_shops.id whose Shopify plan bills this row.', ADD UNIQUE KEY uq_shopify_shop (shopify_shop_id);
-- A database whose plan_tier holds only 'premium' and 'premium_payroll' runs this in place of the line above:
-- ALTER TABLE premium_subscriptions MODIFY plan_tier ENUM('premium','premium_payroll','premium_payroll_ca') NOT NULL DEFAULT 'premium' COMMENT 'premium_payroll adds payroll for Canada and the US; premium_payroll_ca adds Canadian payroll only, for lifetime deals and Premium bought before payroll had its own plan.';
-- ALTER TABLE premium_subscription_keys ADD plan_tier ENUM('premium','premium_payroll','premium_payroll_ca') NOT NULL DEFAULT 'premium' COMMENT 'The plan a redemption of this key creates.' AFTER duration_months;
-- Run once, after the production deploy of the release that adds Premium with payroll, with @release_at set to the database time read the moment that deploy finished (read-me/Shopify-app.md, Release block): Premium sold before it included Canadian payroll, and Premium sold after it is plain.
-- SET time_zone = @@global.time_zone;
-- SET @release_at = '2027-01-06 15:04:00';
-- UPDATE premium_subscription_keys k LEFT JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id SET k.plan_tier = 'premium_payroll_ca' WHERE k.plan_tier = 'premium' AND (k.created_at IS NULL OR k.created_at < @release_at) AND COALESCE(k.notes, '') <> 'Shopify plan' AND (s.subscription_id IS NULL OR (s.environment = 'production' AND s.shopify_shop_id IS NULL AND COALESCE(s.payment_method, '') <> 'shopify'));
-- UPDATE premium_subscriptions s SET s.plan_tier = 'premium_payroll_ca' WHERE s.environment = 'production' AND s.plan_tier = 'premium' AND s.shopify_shop_id IS NULL AND COALESCE(s.payment_method, '') <> 'shopify' AND (s.created_at IS NULL OR s.created_at < @release_at OR EXISTS (SELECT 1 FROM premium_subscription_keys k WHERE k.subscription_id = s.subscription_id AND k.created_at < @release_at));
-- ALTER TABLE premium_subscriptions ADD COLUMN charged_amount DECIMAL(10,2) NULL COMMENT 'The plan''s price before tax in the buyer''s own currency when Stripe bills it in one other than CAD, such as rupees in India; amount holds its CAD value at the day''s rate' AFTER currency, ADD COLUMN charged_currency VARCHAR(3) NULL COMMENT 'The currency of charged_amount, such as INR; NULL when the subscription is billed in CAD' AFTER charged_amount;
-- ALTER TABLE premium_subscriptions ADD COLUMN price_group VARCHAR(40) NULL COMMENT 'The price group of the Stripe price the subscription is on, such as eur_9_90_incl, from config/local_prices.php; NULL for a CAD price from before price groups' AFTER charged_currency;

-- Premium Subscription Payments table
CREATE TABLE IF NOT EXISTS premium_subscription_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subscription_id VARCHAR(50) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    charged_amount DECIMAL(10,2) NULL COMMENT 'What was collected before tax in the buyer''s own currency when it is not CAD, such as rupees in India; amount holds its CAD value at the day''s rate',
    charged_currency VARCHAR(3) NULL COMMENT 'The currency of charged_amount, such as INR; NULL for a payment in CAD',
    payment_method VARCHAR(50) NOT NULL,
    transaction_id VARCHAR(100),
    status ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    payment_type ENUM('initial', 'renewal', 'manual', 'credit', 'retry', 'cycle_change') DEFAULT 'initial' COMMENT 'Type of payment (credit = covered by credit balance, cycle_change = mid-cycle billing-cycle switch)',
    error_message TEXT NULL COMMENT 'Error message if payment failed',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'Which environment created this row (APP_ENV at insert time). Admin dashboards filter by current env so dev test data does not pollute prod stats.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_subscription_id (subscription_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    INDEX idx_payment_type (payment_type),
    INDEX idx_env_status_created (environment, status, created_at),
    -- Prevents a concurrent duplicate gateway/webhook delivery from recording
    -- the same transaction twice (and double-extending end_date). NULLs allowed
    -- (failed/credit rows use NULL), and MySQL permits multiple NULLs.
    UNIQUE KEY uq_transaction_id (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE premium_subscription_payments ADD COLUMN charged_amount DECIMAL(10,2) NULL COMMENT 'What was collected before tax in the buyer''s own currency when it is not CAD, such as rupees in India; amount holds its CAD value at the day''s rate' AFTER currency, ADD COLUMN charged_currency VARCHAR(3) NULL COMMENT 'The currency of charged_amount, such as INR; NULL for a payment in CAD' AFTER charged_amount;

-- Premium Subscription Keys table (free/promo keys)
CREATE TABLE IF NOT EXISTS premium_subscription_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subscription_key VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) DEFAULT NULL COMMENT 'Optional: restrict to specific email',
    duration_months INT NOT NULL DEFAULT 1 COMMENT 'Duration in months (0 = permanent)',
    plan_tier ENUM('premium','premium_payroll','premium_payroll_ca','accountant') NOT NULL DEFAULT 'premium' COMMENT 'The plan a redemption of this key creates.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    redeemed_at DATETIME DEFAULT NULL,
    device_id VARCHAR(255) DEFAULT NULL COMMENT 'Hashed machine identifier of redeeming device',
    subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'Link to created subscription',
    notes TEXT DEFAULT NULL COMMENT 'Admin notes about this key',
    customer_email VARCHAR(255) DEFAULT NULL COMMENT 'Buyer email captured in the app at redemption. Deliberately NOT the email column above: that one restricts who may redeem, this one is contact detail collected after the fact',
    customer_email_captured_at DATETIME DEFAULT NULL,
    customer_email_verified_at DATETIME DEFAULT NULL COMMENT 'Data quality flag only. Premium is never gated on this',
    customer_email_token CHAR(64) DEFAULT NULL COMMENT 'One-click verification link token',
    customer_email_source VARCHAR(30) DEFAULT NULL COMMENT 'Where the address came from, e.g. app_redemption',
    batch_label VARCHAR(60) DEFAULT NULL COMMENT 'Reseller batch this key was minted for, e.g. StackSocial Aug 2026. NULL for a hand-issued promo key',
    disabled_at DATETIME DEFAULT NULL COMMENT 'Set when an admin turns the key off, e.g. after a reseller refund. A disabled key cannot be redeemed or validated',
    disabled_reason VARCHAR(255) DEFAULT NULL,
    unsubscribe_token CHAR(48) DEFAULT NULL COMMENT 'One-click unsubscribe from emails sent to the StackSocial buyers list. Created the first time that buyer is emailed',
    redeem_by DATETIME DEFAULT NULL COMMENT 'An unredeemed key stops working after this, such as a bulk key 2 years after it was bought',
    INDEX idx_subscription_key (subscription_key),
    INDEX idx_email (email),
    INDEX idx_redeemed (redeemed_at),
    INDEX idx_psk_customer_email (customer_email),
    INDEX idx_psk_batch_label (batch_label),
    UNIQUE KEY uk_psk_customer_email_token (customer_email_token),
    UNIQUE KEY uk_psk_unsubscribe_token (unsubscribe_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE premium_subscription_keys ADD COLUMN redeem_by DATETIME DEFAULT NULL COMMENT 'An unredeemed key stops working after this, such as a bulk key 2 years after it was bought' AFTER unsubscribe_token;

-- One Premium trial per computer, started the first time a free copy of the app asks for it; it unlocks Insights, payroll, biometric sign-in and the API, not the AI limits.
CREATE TABLE IF NOT EXISTS premium_trials (
    id INT PRIMARY KEY AUTO_INCREMENT,
    device_hash CHAR(64) NOT NULL COMMENT 'sha256 of the desktop device id, the identity a free desktop has in api/sync and api_accounts',
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at DATETIME NOT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'Which environment created this row (APP_ENV at insert time).',
    UNIQUE KEY uk_premium_trials_device (device_hash, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Refer a friend links, one per copy of the app and, once its owner has Premium from an account, tied to that account.
CREATE TABLE IF NOT EXISTS refer_links (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code CHAR(6) NOT NULL COMMENT 'The six letters and digits after /f/ in the link',
    device_hash CHAR(64) NULL COMMENT 'sha256 of the desktop device id that made the link, the identity a free desktop has in premium_trials',
    user_id INT NULL COMMENT 'community_users.id once the owner has Premium from an account',
    subscription_id VARCHAR(50) NULL COMMENT 'The licence key the app last sent with the link',
    free_subscription_id VARCHAR(50) NULL COMMENT 'premium_subscriptions.subscription_id of the Premium a sharer on the Free plan gets from free months',
    merged_into_id INT NULL COMMENT 'The account link this computer link was folded into; its code opens that link',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'Which environment created this row (APP_ENV at insert time).',
    UNIQUE KEY uk_refer_links_code (code),
    UNIQUE KEY uk_refer_links_device (device_hash, environment),
    UNIQUE KEY uk_refer_links_user (user_id, environment),
    INDEX idx_refer_links_merged (merged_into_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Friends who started their free month of Premium through a Refer a friend link, and the free month each one earns the sharer.
CREATE TABLE IF NOT EXISTS refer_friends (
    id INT PRIMARY KEY AUTO_INCREMENT,
    link_id INT NOT NULL COMMENT 'refer_links.id the friend came through',
    friend_subscription_id VARCHAR(50) NOT NULL COMMENT 'premium_subscriptions.subscription_id of the friend''s Premium',
    friend_user_id INT NULL COMMENT 'community_users.id of the friend',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the friend started their free month through the link',
    free_month_ends_at DATETIME NULL COMMENT 'When the friend''s free month ends and their first payment is due',
    paid_at DATETIME NULL COMMENT 'The friend''s first payment, kept when the month is earned',
    earned_at DATETIME NULL COMMENT 'When the sharer earned the month: the friend''s first payment went the affiliate hold period without a refund',
    refused VARCHAR(30) NULL COMMENT 'Why no month is earned: self when the friend is the sharer',
    applied_at DATETIME NULL COMMENT 'When the month was given to the sharer',
    applied_to VARCHAR(20) NULL COMMENT 'stripe when the sharer''s next payment moved back, free when it switched Premium on with no card',
    applied_subscription_id VARCHAR(50) NULL COMMENT 'premium_subscriptions.subscription_id the month went to',
    moved_from DATETIME NULL COMMENT 'The sharer''s next payment before this month moved it',
    moved_to DATETIME NULL COMMENT 'The sharer''s next payment after this month moved it, saved before Stripe is asked so a run that stops halfway is finished rather than repeated',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'Which environment created this row (APP_ENV at insert time).',
    UNIQUE KEY uk_refer_friends_subscription (friend_subscription_id),
    INDEX idx_refer_friends_link (link_id),
    INDEX idx_refer_friends_due (environment, earned_at, refused)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add indexes for license_keys table
CREATE INDEX idx_license_keys_transaction_id ON license_keys(transaction_id);
CREATE INDEX idx_license_keys_email ON license_keys(email);
CREATE INDEX idx_license_keys_payment_intent ON license_keys(payment_intent);

-- Add indexes for community tables
CREATE INDEX idx_users_username ON community_users(username);
CREATE INDEX idx_users_email ON community_users(email);
CREATE INDEX idx_posts_user_id ON community_posts(user_id);
CREATE INDEX idx_posts_user_email ON community_posts(user_email);
CREATE INDEX idx_posts_post_type ON community_posts(post_type);
CREATE INDEX idx_posts_status ON community_posts(status);
CREATE INDEX idx_posts_created_at ON community_posts(created_at);
CREATE INDEX idx_comments_post_id ON community_comments(post_id);
CREATE INDEX idx_comments_user_id ON community_comments(user_id);
CREATE INDEX idx_comments_user_email ON community_comments(user_email);
CREATE INDEX idx_comments_created_at ON community_comments(created_at);
CREATE INDEX idx_votes_post_id ON community_votes(post_id);
CREATE INDEX idx_votes_user_id ON community_votes(user_id);
CREATE INDEX idx_votes_user_email ON community_votes(user_email);
CREATE INDEX idx_comment_votes_comment_id ON comment_votes(comment_id);
CREATE INDEX idx_comment_votes_user_id ON comment_votes(user_id);
CREATE INDEX idx_comment_votes_user_email ON comment_votes(user_email);
CREATE INDEX idx_post_edit_history_post_id ON post_edit_history(post_id);
CREATE INDEX idx_remember_tokens_token ON remember_tokens(token);
CREATE INDEX idx_remember_tokens_user_id ON remember_tokens(user_id);

-- Receipt scan usage tracking table (for rate limiting Premium tier: 500 scans/month)
-- environment is part of the unique key: the free-tier row key is device_<hash>
-- with no environment component, so without it a scan made while testing against
-- dev would eat the same monthly allowance as real production usage on that device.
CREATE TABLE IF NOT EXISTS receipt_scan_usage (
    id INT PRIMARY KEY AUTO_INCREMENT,
    license_key VARCHAR(255) NOT NULL,
    usage_month DATE NOT NULL COMMENT 'First day of the month (e.g., 2025-01-01)',
    scan_count INT NOT NULL DEFAULT 0,
    monthly_limit INT NOT NULL DEFAULT 500,
    environment VARCHAR(10) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_license_month_env (license_key, usage_month, environment),
    INDEX idx_license_key (license_key),
    INDEX idx_usage_month (usage_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI import usage tracking (api/ai-import/usage.php). One row per identity, per
-- month, per environment. license_key holds either a real key or device_<hash>
-- for free users; bank-statement imports use the same row shape with a "bank:"
-- prefix on the identifier so they get a counter separate from spreadsheet imports.
CREATE TABLE IF NOT EXISTS ai_import_usage (
    id INT PRIMARY KEY AUTO_INCREMENT,
    license_key VARCHAR(255) NOT NULL COMMENT 'License key, device_<hash>, or either prefixed with "bank:"',
    usage_month DATE NOT NULL COMMENT 'First day of the month (e.g., 2025-01-01)',
    scan_count INT NOT NULL DEFAULT 0,
    monthly_limit INT NOT NULL DEFAULT 100,
    environment VARCHAR(10) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_license_month_env (license_key, usage_month, environment),
    INDEX idx_license_key (license_key),
    INDEX idx_usage_month (usage_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Customer Payment Portal Tables
-- ============================================

-- Companies (Argo Books businesses) registered for the payment portal
CREATE TABLE IF NOT EXISTS portal_companies (
    id INT PRIMARY KEY AUTO_INCREMENT,
    api_key_hash VARCHAR(64) DEFAULT NULL COMMENT 'SHA-256 hash of the API key for secure lookup',
    company_name VARCHAR(255) NOT NULL,
    company_logo_url VARCHAR(500) DEFAULT NULL,
    -- Connected payment provider accounts (money goes to these, not to ArgoRobots)
    stripe_account_id VARCHAR(255) DEFAULT NULL COMMENT 'Stripe Connect account ID (set only once Express onboarding is complete)',
    stripe_pending_account_id VARCHAR(255) DEFAULT NULL COMMENT 'Stripe Express account created at Connect initiation; promoted to stripe_account_id when onboarding completes',
    stripe_email VARCHAR(255) DEFAULT NULL COMMENT 'Email on the connected Stripe account',
    paypal_merchant_id VARCHAR(255) DEFAULT NULL COMMENT 'PayPal merchant ID for marketplace',
    paypal_email VARCHAR(255) DEFAULT NULL COMMENT 'Email on the connected PayPal account',
    square_merchant_id VARCHAR(255) DEFAULT NULL COMMENT 'Square merchant ID',
    square_access_token VARCHAR(500) DEFAULT NULL COMMENT 'Square OAuth access token (encrypted at rest)',
    square_location_id VARCHAR(255) DEFAULT NULL COMMENT 'Square location ID',
    square_email VARCHAR(255) DEFAULT NULL COMMENT 'Email on the connected Square account',
    razorpay_account_id VARCHAR(64) DEFAULT NULL COMMENT 'Razorpay account (acc_...) that authorised Argo Books through partner OAuth; India only',
    razorpay_public_token VARCHAR(255) DEFAULT NULL COMMENT 'Razorpay public token (rzp_..._oauth_...) that Checkout opens with in place of a key id',
    razorpay_access_token TEXT DEFAULT NULL COMMENT 'Razorpay OAuth access token, 90 days (encrypted at rest)',
    razorpay_refresh_token TEXT DEFAULT NULL COMMENT 'Razorpay OAuth refresh token, 180 days and replaced on every refresh (encrypted at rest)',
    razorpay_token_expires_at DATETIME DEFAULT NULL COMMENT 'When the access token expires; cron/razorpay_token_refresh.php refreshes it before then',
    razorpay_mode VARCHAR(4) DEFAULT NULL COMMENT 'test or live, the Razorpay mode the tokens were issued for',
    razorpay_connect_error VARCHAR(32) DEFAULT NULL COMMENT 'Why the last Razorpay connection failed or ended (access_denied, merchant_rejected, disconnected, failed), read by Argo Books',
    -- Metadata
    owner_email VARCHAR(100) DEFAULT NULL,
    email_verified_at DATETIME DEFAULT NULL COMMENT 'Set when the owner verifies the registration code; required for refunds/email-change',
    environment VARCHAR(10) DEFAULT 'sandbox' COMMENT 'sandbox or production',
    is_active TINYINT(1) DEFAULT 1,
    locked TINYINT(1) DEFAULT 0 COMMENT 'Auto-locked by the refund velocity engine on hard-block; manual review required to unlock',
    lock_reason VARCHAR(255) DEFAULT NULL,
    locked_at DATETIME DEFAULT NULL,
    -- Email preferences (set from Argo Books via PUT /api/portal/preferences)
    reminders_enabled TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Merchant opted in to automatic overdue-invoice reminders to their customers. Opt-in: defaulting this on would start emailing every existing company''s customers on deploy day',
    reminders_enabled_at DATETIME DEFAULT NULL COMMENT 'Re-stamped to NOW() on EVERY 0->1 transition of reminders_enabled. Only invoices whose due_date falls after this are ever chased, so enabling (or re-enabling after a long pause) never releases a backlog of old overdue invoices',
    notify_owner_on_payment TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Email the owner when a customer pays a portal invoice. Defaults on, so existing rows inherit it without a backfill. Also requires a verified owner_email',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_api_key_hash (api_key_hash),
    INDEX idx_is_active (is_active),
    INDEX idx_environment (environment),
    INDEX idx_locked (locked),
    INDEX idx_reminders_enabled (reminders_enabled),
    INDEX idx_razorpay_account_id (razorpay_account_id),
    INDEX idx_razorpay_token_expires_at (razorpay_token_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For existing installs, add the email preference columns:
--   ALTER TABLE portal_companies
--     ADD COLUMN reminders_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER locked_at,
--     ADD COLUMN reminders_enabled_at DATETIME DEFAULT NULL AFTER reminders_enabled,
--     ADD COLUMN notify_owner_on_payment TINYINT(1) NOT NULL DEFAULT 1 AFTER reminders_enabled_at,
--     ADD INDEX idx_reminders_enabled (reminders_enabled);

-- For existing installs, add the Razorpay columns:
--   ALTER TABLE portal_companies
--     ADD COLUMN razorpay_account_id VARCHAR(64) DEFAULT NULL AFTER square_email,
--     ADD COLUMN razorpay_public_token VARCHAR(255) DEFAULT NULL AFTER razorpay_account_id,
--     ADD COLUMN razorpay_access_token TEXT DEFAULT NULL AFTER razorpay_public_token,
--     ADD COLUMN razorpay_refresh_token TEXT DEFAULT NULL AFTER razorpay_access_token,
--     ADD COLUMN razorpay_token_expires_at DATETIME DEFAULT NULL AFTER razorpay_refresh_token,
--     ADD COLUMN razorpay_mode VARCHAR(4) DEFAULT NULL AFTER razorpay_token_expires_at,
--     ADD COLUMN razorpay_connect_error VARCHAR(32) DEFAULT NULL AFTER razorpay_mode,
--     ADD INDEX idx_razorpay_account_id (razorpay_account_id),
--     ADD INDEX idx_razorpay_token_expires_at (razorpay_token_expires_at);

-- Google OAuth tokens (free feature, keyed by device ID)
CREATE TABLE IF NOT EXISTS google_oauth_tokens (
    id INT PRIMARY KEY AUTO_INCREMENT,
    device_id_hash VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 hash of the device ID',
    google_refresh_token TEXT DEFAULT NULL,
    google_access_token TEXT DEFAULT NULL,
    google_token_expires DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google OAuth state tokens for CSRF protection during Google auth flow
CREATE TABLE IF NOT EXISTS google_oauth_states (
    id INT PRIMARY KEY AUTO_INCREMENT,
    state_token VARCHAR(255) NOT NULL UNIQUE,
    device_id_hash VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_device_id_hash (device_id_hash),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- OAuth state tokens for CSRF protection during provider connect flows
CREATE TABLE IF NOT EXISTS portal_oauth_states (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    provider VARCHAR(20) NOT NULL COMMENT 'stripe, paypal, square or razorpay',
    state_token VARCHAR(64) NOT NULL UNIQUE COMMENT 'CSRF state parameter',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL COMMENT 'State tokens expire after 10 minutes',
    INDEX idx_state_token (state_token),
    INDEX idx_expires_at (expires_at),
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invoices published to the portal by Argo Books businesses
CREATE TABLE IF NOT EXISTS portal_invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    invoice_id VARCHAR(100) NOT NULL COMMENT 'Invoice number/ID from Argo Books (e.g., INV-0001)',
    invoice_token VARCHAR(48) NOT NULL UNIQUE COMMENT '48-char hex token for direct invoice access',
    customer_token VARCHAR(48) NOT NULL COMMENT '48-char hex token for customer portal access',
    customer_name VARCHAR(255) NOT NULL,
    customer_email VARCHAR(255) DEFAULT NULL,
    invoice_data JSON COMMENT 'Full invoice data (line items, addresses, tax, notes)',
    status ENUM('draft', 'sent', 'viewed', 'pending', 'partial', 'paid', 'overdue', 'cancelled') NOT NULL DEFAULT 'sent',
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(3) NOT NULL DEFAULT 'USD',
    due_date DATE DEFAULT NULL,
    pass_processing_fee TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Whether to add processing fee to online payments',
    free_plan TINYINT(1) DEFAULT NULL COMMENT 'Whether the business was on the free plan when it last published the invoice, which ends the portal emails about it with the Made with Argo Books line. NULL when the app named no plan. Written only while MADE_WITH_LINE_ENABLED is on',
    external_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Total paid against this invoice OUTSIDE the portal (cash/cheque/bank, recorded in Argo Books). As last sent to POST /api/portal/invoices/balance, which works balance_due out from it and the portal payments',
    environment VARCHAR(10) DEFAULT 'sandbox' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_company_invoice (company_id, invoice_id),
    INDEX idx_invoice_token (invoice_token),
    INDEX idx_customer_token (customer_token),
    INDEX idx_company_id (company_id),
    INDEX idx_status (status),
    INDEX idx_customer_email (customer_email),
    INDEX idx_due_date (due_date),
    INDEX idx_environment (environment),
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quotes published to the portal by Argo Books businesses.
-- Deliberately not rows in portal_invoices: a quote is not money owed, and the reminder
-- cron, the customer portal totals and the admin payment pages all read that table.
CREATE TABLE IF NOT EXISTS portal_quotes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    quote_id VARCHAR(100) NOT NULL COMMENT 'Quote ID from Argo Books (e.g., QUO-2026-00001)',
    quote_token VARCHAR(48) NOT NULL UNIQUE COMMENT '48-char hex token for the customer link',
    customer_name VARCHAR(255) NOT NULL,
    customer_email VARCHAR(255) DEFAULT NULL,
    quote_data JSON COMMENT 'Full quote data (line items, totals, notes, rendered HTML)',
    status ENUM('sent', 'accepted', 'declined', 'cancelled') NOT NULL DEFAULT 'sent',
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(3) NOT NULL DEFAULT 'USD',
    valid_until DATE DEFAULT NULL,
    responded_at DATETIME DEFAULT NULL COMMENT 'When the customer accepted or declined',
    response_note TEXT DEFAULT NULL COMMENT 'Optional reason the customer gave when declining',
    synced_to_argo TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Set to 0 on a customer answer, back to 1 once the desktop app confirms it',
    environment VARCHAR(10) DEFAULT 'sandbox' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_company_quote (company_id, quote_id),
    INDEX idx_quote_token (quote_token),
    INDEX idx_company_id (company_id),
    INDEX idx_status (status),
    INDEX idx_synced_to_argo (synced_to_argo),
    INDEX idx_environment (environment),
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Answers to the one-question survey shown when Argo Books is uninstalled.
-- Nothing identifies the person: no account, no licence, no device id, and the page asks for
-- none. The version and platform come from the uninstaller's link.
CREATE TABLE IF NOT EXISTS uninstall_feedback (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reason VARCHAR(40) NOT NULL COMMENT 'One of the offered choices',
    comment TEXT DEFAULT NULL COMMENT 'Optional free text, capped at 1000 characters',
    app_version VARCHAR(20) DEFAULT NULL COMMENT 'Version being uninstalled, from the link',
    platform VARCHAR(20) DEFAULT NULL COMMENT 'windows or mac, from the link',
    environment VARCHAR(10) DEFAULT 'sandbox' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at),
    INDEX idx_reason (reason),
    INDEX idx_environment (environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payments received through the portal
CREATE TABLE IF NOT EXISTS portal_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    invoice_id VARCHAR(100) NOT NULL COMMENT 'Invoice number/ID that was paid',
    customer_name VARCHAR(255) DEFAULT NULL,
    amount DECIMAL(12,2) NOT NULL,
    processing_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(3) NOT NULL DEFAULT 'USD',
    payment_method VARCHAR(50) NOT NULL COMMENT 'stripe, paypal, square or razorpay',
    provider_payment_id VARCHAR(255) DEFAULT NULL COMMENT 'Payment ID from the payment provider',
    provider_transaction_id VARCHAR(255) DEFAULT NULL COMMENT 'Transaction/charge ID from the provider',
    reference_number VARCHAR(50) NOT NULL COMMENT 'Human-readable reference (PAY-YYYYMMDD-XXXXXX)',
    status ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    synced_to_argo TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether Argo Books has pulled this payment',
    payment_environment VARCHAR(10) DEFAULT NULL COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_company_id (company_id),
    INDEX idx_invoice_id (invoice_id),
    INDEX idx_reference_number (reference_number),
    UNIQUE INDEX idx_provider_payment_id (provider_payment_id),
    INDEX idx_status (status),
    INDEX idx_synced (synced_to_argo),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Razorpay orders created by api/portal/checkout.php. A payment is accepted only against an order the server made for that invoice, as Razorpay's signature check requires.
CREATE TABLE IF NOT EXISTS portal_razorpay_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    invoice_id VARCHAR(100) NOT NULL COMMENT 'Invoice number/ID the order pays',
    razorpay_order_id VARCHAR(64) NOT NULL COMMENT 'order_... from Razorpay',
    amount_paise BIGINT NOT NULL COMMENT 'Order amount in paise, the processing fee included',
    currency VARCHAR(3) NOT NULL DEFAULT 'INR',
    processing_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Fee part of the amount, in rupees',
    environment VARCHAR(10) NOT NULL DEFAULT 'sandbox' COMMENT 'sandbox or production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_razorpay_order_id (razorpay_order_id),
    INDEX idx_company_invoice (company_id, invoice_id),
    INDEX idx_environment (environment),
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Overdue-invoice reminders sent to a merchant's customers by
-- cron/portal_invoice_reminders.php. Fixed cadence, three touches, then stop.
--
-- UNIQUE (portal_invoice_id, stage) IS the idempotency mechanism: the cron
-- claims a stage by INSERT IGNORE before sending, and a zero rowCount means
-- another run already owns it. A counter column on portal_invoices would need
-- read-modify-write plus a CAS guard and would still lose to an overlapping
-- run in the window between the send and the counter bump.
--
-- Rows are created lazily at send time, not pre-seeded when an invoice is
-- published: most invoices are paid on time and would never need their rows.
CREATE TABLE IF NOT EXISTS portal_invoice_reminders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    portal_invoice_id INT NOT NULL,
    company_id INT NOT NULL,
    stage TINYINT UNSIGNED NOT NULL COMMENT '1 = due+3 days, 2 = due+7, 3 = due+14. Fixed cadence, not user-configurable',
    status ENUM('sending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'sending' COMMENT 'Claimed as sending, then finalized. A failed row is never retried: the next stage still fires on schedule, so a transient SMTP failure costs one touch rather than the whole sequence',
    halt_reason VARCHAR(100) DEFAULT NULL COMMENT 'Why a claimed row was skipped at send time: paid, cancelled, zero_balance, no_email, suppressed',
    error_message VARCHAR(255) DEFAULT NULL,
    due_date_at_send DATE DEFAULT NULL COMMENT 'Frozen for support: what the customer was actually chased about',
    balance_at_send DECIMAL(12,2) DEFAULT NULL,
    recipient_email VARCHAR(255) DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_invoice_stage (portal_invoice_id, stage),
    INDEX idx_company_sent (company_id, sent_at),
    FOREIGN KEY (portal_invoice_id) REFERENCES portal_invoices(id) ON DELETE CASCADE,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For existing installs, add the external-payment column that the balance
-- reconciliation endpoint needs, then create the table above:
--   ALTER TABLE portal_invoices
--     ADD COLUMN external_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER pass_processing_fee;

-- For existing installs, add the plan column the Made with Argo Books line reads, before switching MADE_WITH_LINE_ENABLED on:
--   ALTER TABLE portal_invoices
--     ADD COLUMN free_plan TINYINT(1) DEFAULT NULL AFTER pass_processing_fee;

-- ============================================
-- Refund Flow Tables
-- ============================================

-- A refund a merchant has initiated through Argo Books. State machine:
--   pending_code → code_verified → (cooling_off →)? processing → completed | failed
--   any state → cancelled (by owner or admin)
-- Webhooks finalize completed/failed transitions when the provider call is
-- async; the synchronous path can also finalize completed/failed for
-- providers that return a terminal status inline.
CREATE TABLE IF NOT EXISTS refund_requests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    invoice_id VARCHAR(100) NOT NULL,
    invoice_number VARCHAR(100) NOT NULL,
    customer_name VARCHAR(255) DEFAULT NULL,
    provider VARCHAR(20) NOT NULL COMMENT 'stripe, paypal, or square',
    provider_payment_id VARCHAR(255) NOT NULL COMMENT 'Original payment ID being refunded',
    provider_refund_id VARCHAR(255) DEFAULT NULL COMMENT 'Provider-returned refund ID; set on processing/completed',
    amount_cents INT NOT NULL,
    currency VARCHAR(3) NOT NULL,
    line_items_json JSON DEFAULT NULL COMMENT 'Snapshot of which invoice items the merchant chose to refund',
    reason VARCHAR(500) DEFAULT NULL,
    state ENUM('pending_code','code_verified','cooling_off','processing','completed','failed','cancelled') NOT NULL DEFAULT 'pending_code',
    state_reason VARCHAR(100) DEFAULT NULL COMMENT 'Free-text reason for the current state (e.g. hard_block, too_many_code_attempts)',
    velocity_tier ENUM('normal','soft_warn','delayed','hard_block') DEFAULT NULL,
    cooling_off_until DATETIME DEFAULT NULL,
    cancel_token CHAR(64) DEFAULT NULL COMMENT 'Token for the public cancel link in the cooling-off email',
    completed_at DATETIME DEFAULT NULL,
    requested_ip VARCHAR(45) DEFAULT NULL,
    requested_user_agent VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    INDEX idx_refund_company (company_id),
    INDEX idx_refund_state (state),
    INDEX idx_refund_company_state (company_id, state),
    INDEX idx_refund_created (created_at),
    INDEX idx_refund_cooling_off (state, cooling_off_until),
    INDEX idx_refund_cancel_token (cancel_token),
    INDEX idx_refund_provider_refund_id (provider_refund_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6-digit verification codes emailed to the company owner before a refund
-- can advance past pending_code. Codes are hashed (HMAC keyed by request id)
-- and capped at 5 attempts + 10-minute expiry.
CREATE TABLE IF NOT EXISTS refund_email_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    refund_request_id INT NOT NULL,
    code_hash CHAR(64) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (refund_request_id) REFERENCES refund_requests(id) ON DELETE CASCADE,
    INDEX idx_refund_code_request (refund_request_id),
    INDEX idx_refund_code_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cached response bodies for Idempotency-Key replay on refund mutation
-- endpoints. Lookups are scoped per (company_id, idempotency_key); a match
-- with the same body_hash returns the cached response, a match with a
-- different body_hash returns 409. Rows expire 24h after creation
-- (enforced in the query, swept by the daily cron).
CREATE TABLE IF NOT EXISTS refund_idempotency_cache (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    idempotency_key VARCHAR(128) NOT NULL,
    body_hash CHAR(64) NOT NULL,
    response_status SMALLINT UNSIGNED NOT NULL,
    response_body LONGTEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_idempotency_company_key (company_id, idempotency_key),
    INDEX idx_idempotency_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-company (or global default with company_id IS NULL) thresholds for
-- the refund velocity engine. One row with company_id IS NULL provides
-- the global default; per-company rows override.
CREATE TABLE IF NOT EXISTS refund_velocity_config (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT DEFAULT NULL COMMENT 'NULL = global default',
    soft_warn_multiplier DECIMAL(6,2) NOT NULL DEFAULT 3.00 COMMENT 'Daily total >= multiplier * baseline daily avg → soft_warn',
    cooling_multiplier DECIMAL(6,2) NOT NULL DEFAULT 10.00 COMMENT 'Daily total >= multiplier * baseline daily avg → delayed',
    cooling_revenue_pct DECIMAL(6,4) NOT NULL DEFAULT 0.2500 COMMENT 'Daily total >= pct * 30d revenue → delayed',
    hard_revenue_pct DECIMAL(6,4) NOT NULL DEFAULT 0.5000 COMMENT 'Daily total >= pct * 30d revenue → hard_block',
    cooling_off_minutes INT NOT NULL DEFAULT 15 COMMENT 'Minutes the refund waits in cooling_off before promotion',
    new_account_floor_cents INT NOT NULL DEFAULT 500000 COMMENT 'First-week hard-block floor ($5000 default; must be > cooling)',
    new_account_soft_cents INT NOT NULL DEFAULT 50000 COMMENT 'First-week soft-warn floor ($500 default)',
    new_account_cooling_cents INT NOT NULL DEFAULT 100000 COMMENT 'First-week delayed floor ($1000 default; must be < hard)',
    young_account_floor_cents INT NOT NULL DEFAULT 1000000 COMMENT 'Days 7-30 hard-block floor ($10000 default; must be > cooling)',
    young_account_soft_cents INT NOT NULL DEFAULT 100000 COMMENT 'Days 7-30 soft-warn floor ($1000 default)',
    young_account_cooling_cents INT NOT NULL DEFAULT 300000 COMMENT 'Days 7-30 delayed floor ($3000 default; must be < hard)',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_velocity_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Materialized baseline stats per company that the velocity engine compares
-- against on established accounts (>30 days old). Refreshed nightly by cron.
CREATE TABLE IF NOT EXISTS refund_velocity_baselines (
    company_id INT PRIMARY KEY,
    daily_avg_refund_cents BIGINT NOT NULL DEFAULT 0 COMMENT 'Trailing-90d daily average refund amount in cents',
    revenue_30d_cents BIGINT NOT NULL DEFAULT 0 COMMENT 'Trailing-30d gross payment revenue in cents',
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only audit log for every state-mutating refund + email-change event.
-- Used by the admin payments page (recent activity), the refund cron
-- (stale-processing detection), and the customer-portal owner page (history).
CREATE TABLE IF NOT EXISTS refund_audit_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    refund_request_id INT DEFAULT NULL,
    email_change_request_id INT DEFAULT NULL,
    event_type VARCHAR(60) NOT NULL,
    payload_json JSON DEFAULT NULL,
    actor_type VARCHAR(20) NOT NULL COMMENT 'owner | admin | system | webhook',
    actor_id VARCHAR(64) DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    INDEX idx_audit_company (company_id),
    INDEX idx_audit_refund_request (refund_request_id),
    INDEX idx_audit_email_change (email_change_request_id),
    INDEX idx_audit_event_type (event_type),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Email-change requests for the portal owner. 4-step flow:
--   pending → (verify old email code) → old_verified
--          → (verify new email code) → completed (+ 30-day revert window)
--          → reverted (anytime within revert_until window)
-- Verification codes are stored on this row directly (one per leg) with
-- per-leg expiry + attempt counters that mirror the refund code flow.
CREATE TABLE IF NOT EXISTS email_change_requests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    old_email VARCHAR(255) NOT NULL,
    new_email VARCHAR(255) NOT NULL,
    password_verified TINYINT(1) NOT NULL DEFAULT 0,
    state ENUM('pending','old_verified','completed','cancelled','reverted') NOT NULL DEFAULT 'pending',
    old_email_code_hash CHAR(64) DEFAULT NULL,
    old_email_code_expires_at DATETIME DEFAULT NULL,
    old_email_code_attempts INT NOT NULL DEFAULT 0,
    old_email_verified_at DATETIME DEFAULT NULL,
    new_email_code_hash CHAR(64) DEFAULT NULL,
    new_email_code_expires_at DATETIME DEFAULT NULL,
    new_email_code_attempts INT NOT NULL DEFAULT 0,
    new_email_verified_at DATETIME DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    cancel_token CHAR(64) DEFAULT NULL COMMENT 'Revert token for the 30-day window after completion',
    revert_until DATETIME DEFAULT NULL,
    reverted_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    INDEX idx_echange_company (company_id),
    INDEX idx_echange_state (state),
    INDEX idx_echange_cancel_token (cancel_token),
    INDEX idx_echange_completed (completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the global default for the velocity engine on a fresh install.
INSERT IGNORE INTO refund_velocity_config
    (company_id, soft_warn_multiplier, cooling_multiplier, cooling_revenue_pct, hard_revenue_pct,
     cooling_off_minutes, new_account_floor_cents, new_account_soft_cents, new_account_cooling_cents,
     young_account_floor_cents, young_account_soft_cents, young_account_cooling_cents)
VALUES
    (NULL, 3.00, 10.00, 0.2500, 0.5000, 15, 500000, 50000, 100000, 1000000, 100000, 300000);

-- Verification codes used during portal registration and "set initial email" flows.
-- One-row-per-issued-code; the most-recent unconsumed row for a given
-- (company_id, purpose) is the active code. Capped at 5 attempts + 10-minute
-- expiry, with a rolling rate-limit enforced in PHP.
CREATE TABLE IF NOT EXISTS email_verifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    company_id INT NOT NULL,
    email VARCHAR(255) NOT NULL,
    purpose VARCHAR(40) NOT NULL DEFAULT 'registration',
    code_hash CHAR(64) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES portal_companies(id) ON DELETE CASCADE,
    INDEX idx_emailver_company_purpose (company_id, purpose),
    INDEX idx_emailver_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invoice send usage tracking for free-tier limits
-- environment is part of the unique key for the same reason as receipt_scan_usage
-- and ai_import_usage: the free-tier row key is device_<hash> with no environment
-- component, so without it a send made while testing against dev would eat the
-- same monthly allowance as real production usage on that device.
CREATE TABLE IF NOT EXISTS invoice_send_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(255) NOT NULL COMMENT 'License key or device_<hash> for free users',
    usage_month DATE NOT NULL,
    send_count INT NOT NULL DEFAULT 0,
    monthly_limit INT NOT NULL DEFAULT 5,
    environment VARCHAR(10) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_license_month_env (license_key, usage_month, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exchange rates cache (persistent: historical rates never change)
CREATE TABLE IF NOT EXISTS exchange_rates (
    rate_date DATE NOT NULL,
    rates JSON NOT NULL COMMENT 'All currency rates relative to USD for this date',
    source VARCHAR(20) NOT NULL DEFAULT 'openexchangerates' COMMENT 'frankfurter, openexchangerates or fawazahmed0; the Open Exchange Rates allowance counts openexchangerates rows',
    fetched_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rate_date),
    INDEX idx_source_fetched (source, fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Open Exchange Rates requests whose answer was not stored, counted against the allowance with the openexchangerates rows; a date here is left alone for a day.
-- No environment column, since like exchange_rates it serves both environments on one plan.
CREATE TABLE IF NOT EXISTS exchange_rate_oer_misses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rate_date DATE NOT NULL,
    missed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_missed (missed_at),
    INDEX idx_date_missed (rate_date, missed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Outreach CRM Tables
-- ============================================

-- Outreach leads and their outreach tracking
CREATE TABLE IF NOT EXISTS outreach_leads (
    id INT PRIMARY KEY AUTO_INCREMENT,
    business_name VARCHAR(255) NOT NULL,
    contact_name VARCHAR(255) DEFAULT NULL,
    email VARCHAR(255) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    website VARCHAR(500) DEFAULT NULL,
    address VARCHAR(500) DEFAULT NULL,
    category VARCHAR(100) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    source VARCHAR(100) DEFAULT 'manual',
    status ENUM('new','draft_generated','approved','contacted','replied','interested','not_interested','onboarded','email_bounced','disqualified') DEFAULT 'new',
    disqualified_reason VARCHAR(80) DEFAULT NULL,
    response_status ENUM('no_response','positive','neutral','negative') DEFAULT 'no_response',
    approval_status ENUM('not_drafted','draft_ready','needs_review','approved','sent') DEFAULT 'not_drafted',
    date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
    first_contact_date DATETIME DEFAULT NULL,
    last_contact_date DATETIME DEFAULT NULL,
    followup_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_followup_at DATETIME DEFAULT NULL,
    next_followup_due_at DATETIME DEFAULT NULL,
    original_message_id VARCHAR(255) DEFAULT NULL,
    offer_sent TINYINT(1) DEFAULT 0,
    notes TEXT DEFAULT NULL,
    feedback_summary TEXT DEFAULT NULL,
    draft_subject VARCHAR(500) DEFAULT NULL,
    draft_body TEXT DEFAULT NULL,
    drafted_at DATETIME DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    unsubscribe_token VARCHAR(64) UNIQUE DEFAULT NULL,
    contact_page_url VARCHAR(500) DEFAULT NULL,
    places_id VARCHAR(255) DEFAULT NULL,
    company_size ENUM('small','medium','large') DEFAULT NULL,
    country CHAR(2) DEFAULT 'CA',
    business_summary TEXT DEFAULT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_outreach_status (status),
    INDEX idx_outreach_city (city),
    INDEX idx_outreach_approval (approval_status),
    INDEX idx_outreach_company_size (company_size),
    INDEX idx_unsubscribe_token (unsubscribe_token),
    INDEX idx_outreach_followup_due (next_followup_due_at, status, followup_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- Existing installs also need 'email_bounced' added to the status ENUM
-- so the Resend webhook can flag bounced/complained recipients:
--   ALTER TABLE outreach_leads
--     MODIFY COLUMN status ENUM('new','draft_generated','approved','contacted','replied','interested','not_interested','onboarded','email_bounced') DEFAULT 'new';
--
-- For existing installs, add the auto-filter "disqualified" status + reason tag.
-- The outreach pipeline marks leads disqualified when a chain-domain / place-type
-- / role-mailbox / AI size-gate filter fires, so they never get drafted or sent:
--   ALTER TABLE outreach_leads
--     MODIFY COLUMN status ENUM('new','draft_generated','approved','contacted','replied','interested','not_interested','onboarded','email_bounced','disqualified') DEFAULT 'new',
--     ADD COLUMN disqualified_reason VARCHAR(80) DEFAULT NULL AFTER status;

-- Email suppression list (unsubscribes, opt-outs across all email contexts)
-- Known context values:
--   'outreach'           - cold outreach campaign
--   'reviews'            - review-request emails to license-key holders
--   'product_updates'    - release notes / feature announcements
--   'tips_onboarding'    - how-to / getting-started nudges
--   'promotions'         - discount codes / upsells
--   'community_digest'   - replies / activity digest
--   'newsletter'         - opt-in list for no-account subscribers (marketing_subscribers)
--   'onboarding'         - setup emails to an address typed into the app's Create Company wizard (marketing_subscribers)
--   'all_marketing'      - blanket suppression of all marketing contexts
--   'slowsunday_news'    - unsubscribed from Slow Sunday Games news (slowsunday_subscribers)
--   'portal'             - a merchant's customer, suppressed from overdue-invoice
--                          reminders (cron/portal_invoice_reminders.php). Read but
--                          not yet written: wiring the Resend webhook to record hard
--                          bounces here is the intended follow-up.
CREATE TABLE IF NOT EXISTS email_suppressions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL,
    context VARCHAR(50) NOT NULL DEFAULT 'outreach',
    reason VARCHAR(255) DEFAULT NULL,
    source_id INT DEFAULT NULL,
    suppressed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_email_context (email, context),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log of marketing emails actually sent (for debugging and de-duplication)
CREATE TABLE IF NOT EXISTS email_marketing_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL,
    context VARCHAR(50) NOT NULL,
    sent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    related_id INT DEFAULT NULL COMMENT 'license_keys.id for review emails, etc.',
    INDEX idx_email_context (email, context),
    INDEX idx_sent_at (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inbound, opt-in marketing subscribers WITHOUT a community account (e.g. people
-- who tick the "email me tips & updates" box on the free Profit Analyzer). Double
-- opt-in: a row starts 'pending' and only becomes 'confirmed' after the visitor
-- clicks the confirm link. Broadcasts go to 'confirmed' rows only. Community-user
-- marketing still lives in community_users.email_pref_* (this table is for people
-- with no account). The send-time gate (should_send_marketing_email) treats the
-- 'newsletter' context as: confirmed row here AND not in email_suppressions.
-- The 'onboarding' context is the app's Create Company email field: typing the
-- address there is express consent, so those rows start 'confirmed' and
-- cron/onboarding_emails.php sends the series to them (read-me/Cron-jobs.md).
CREATE TABLE IF NOT EXISTS marketing_subscribers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL,
    context VARCHAR(50) NOT NULL DEFAULT 'newsletter',
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production' COMMENT 'The environment whose app signed the address up; the onboarding cron sends only to its own.',
    status ENUM('pending','confirmed','unsubscribed') NOT NULL DEFAULT 'pending',
    source VARCHAR(50) NOT NULL DEFAULT 'profit_analyzer',
    confirm_token VARCHAR(64) DEFAULT NULL,
    unsubscribe_token VARCHAR(64) DEFAULT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    country CHAR(2) DEFAULT NULL COMMENT 'The company''s ISO country code from the app, which picks the onboarding payroll and sales tax emails.',
    language VARCHAR(10) DEFAULT NULL COMMENT 'The app language the address was given in, such as en or fr.',
    app_version VARCHAR(30) DEFAULT NULL,
    platform ENUM('windows','macos','linux') DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME DEFAULT NULL,
    unsubscribed_at DATETIME DEFAULT NULL,
    UNIQUE KEY unique_email_context (email, context),
    INDEX idx_confirm_token (confirm_token),
    INDEX idx_unsubscribe_token (unsubscribe_token),
    INDEX idx_status_context (status, context),
    INDEX idx_context_env_status (context, environment, status, confirmed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE marketing_subscribers ADD environment ENUM('production','sandbox') NOT NULL DEFAULT 'production' COMMENT 'The environment whose app signed the address up; the onboarding cron sends only to its own.' AFTER context, ADD country CHAR(2) DEFAULT NULL COMMENT 'The company''s ISO country code from the app, which picks the onboarding payroll and sales tax emails.' AFTER ip, ADD language VARCHAR(10) DEFAULT NULL COMMENT 'The app language the address was given in, such as en or fr.' AFTER country, ADD app_version VARCHAR(30) DEFAULT NULL AFTER language, ADD platform ENUM('windows','macos','linux') DEFAULT NULL AFTER app_version, ADD INDEX idx_context_env_status (context, environment, status, confirmed_at);

-- Admin-composed one-off broadcasts (the "email my list" tool). One row per send.
-- audience names which list this went to: 'newsletter' (marketing_subscribers), a
-- community context like 'product_updates' / 'promotions' / 'tips_onboarding'
-- (community_users.email_pref_*), or 'stacksocial' / 'stacksocial_active' /
-- 'stacksocial_inactive' (premium_subscription_keys). Recipients are snapshotted into
-- marketing_broadcast_recipients at queue time; a cron drains them in batches.
CREATE TABLE IF NOT EXISTS marketing_broadcasts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subject VARCHAR(500) NOT NULL,
    html_body MEDIUMTEXT NOT NULL,
    audience VARCHAR(50) NOT NULL,
    status ENUM('queued','sending','sent','canceled') NOT NULL DEFAULT 'queued',
    total_recipients INT NOT NULL DEFAULT 0,
    sent_count INT NOT NULL DEFAULT 0,
    failed_count INT NOT NULL DEFAULT 0,
    skipped_count INT NOT NULL DEFAULT 0,
    created_by VARCHAR(100) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    INDEX idx_broadcast_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-recipient rows for a broadcast. Snapshotted at queue time so the audience is
-- frozen even if the underlying lists change mid-send. The cron picks 'pending'
-- rows, re-checks the send-time gate (so a since-unsubscribed person is skipped),
-- sends, then marks the row. UNIQUE(broadcast_id,email) makes re-queues idempotent.
CREATE TABLE IF NOT EXISTS marketing_broadcast_recipients (
    id INT PRIMARY KEY AUTO_INCREMENT,
    broadcast_id INT NOT NULL,
    email VARCHAR(255) NOT NULL,
    status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
    error VARCHAR(255) DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    UNIQUE KEY unique_broadcast_email (broadcast_id, email),
    INDEX idx_recipient_pending (broadcast_id, status),
    FOREIGN KEY (broadcast_id) REFERENCES marketing_broadcasts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Activity log for outreach leads
CREATE TABLE IF NOT EXISTS outreach_activity_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    lead_id INT NOT NULL,
    action_type VARCHAR(50) NOT NULL,
    details TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES outreach_leads(id) ON DELETE CASCADE,
    INDEX idx_outreach_activity_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-event delivery / engagement records from the Resend webhook
-- (webhooks/resend.php). One row per (message_id, event_type); the unique key
-- gives idempotency on Svix retries.
CREATE TABLE IF NOT EXISTS outreach_email_events (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    lead_id INT NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    message_id VARCHAR(255) DEFAULT NULL,
    occurred_at DATETIME NOT NULL,
    raw_payload TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES outreach_leads(id) ON DELETE CASCADE,
    UNIQUE KEY unique_message_event (message_id, event_type),
    INDEX idx_email_events_lead_type (lead_id, event_type),
    INDEX idx_email_events_occurred (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────────────
-- outreach_followups
-- One row per scheduled follow-up touch (touch 1 = original first-touch
-- email, lives in outreach_leads). Created in bulk when first-touch send
-- succeeds (one row per configured touch in followup_sequence_config).
--
-- State machine:
--   scheduled  →  drafted  →  approved  →  sent
--      └─→ halted (replied/unsubscribed/bounced/manual/max_reached)
--      └─→ skipped (admin clicked skip on the drafted row)
--      └─→ failed  (Gemini call failed 3 times)
-- ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outreach_followups (
    id INT PRIMARY KEY AUTO_INCREMENT,
    lead_id INT NOT NULL,
    touch_number TINYINT UNSIGNED NOT NULL,
    scheduled_for DATETIME NOT NULL,
    draft_subject VARCHAR(500) DEFAULT NULL,
    draft_body TEXT DEFAULT NULL,
    drafted_at DATETIME DEFAULT NULL,
    draft_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('scheduled','drafted','approved','sent','halted','skipped','failed') NOT NULL DEFAULT 'scheduled',
    halt_reason VARCHAR(100) DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    message_id VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES outreach_leads(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_lead_touch (lead_id, touch_number),
    INDEX idx_status_scheduled (status, scheduled_for)
    -- (no separate idx_lead; uniq_lead_touch already covers lookups by lead_id
    -- via the leftmost-prefix rule, and InnoDB implements UNIQUE as a B-tree)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For existing installs (run alongside the ALTER above):
--   (the CREATE TABLE IF NOT EXISTS above is safe to re-run.)

-- Cache of email-scrape results keyed by website URL. The same business often
-- shows up under multiple search categories (e.g. "spa" and "massage
-- therapists"), and many sites have no scrape-able email at all. Without this
-- cache the cron re-downloads the same dead-ends every run. A NULL email is a
-- valid cached result meaning "we tried, found nothing"; entries refresh after
-- 30 days so sites that later add an email get re-checked.
CREATE TABLE IF NOT EXISTS outreach_scrape_cache (
    id INT PRIMARY KEY AUTO_INCREMENT,
    url VARCHAR(255) NOT NULL UNIQUE,
    email VARCHAR(255) DEFAULT NULL,
    last_attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_scrape_attempted (last_attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Key/value state for the outreach pipeline: master kill-switch
-- (outreach_enabled), auto-send mode, follow-up sequence config, and other
-- runtime flags. Read/written via getState/setState in cron/outreach_pipeline.php
-- and the admin Settings tab (admin/outreach/tabs/settings.php).
CREATE TABLE IF NOT EXISTS outreach_pipeline_state (
    id INT AUTO_INCREMENT PRIMARY KEY,
    state_key VARCHAR(100) NOT NULL UNIQUE,
    state_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Marketing agent
-- ============================================
-- A scheduled agent outside the site reads the numbers, proposes posts and outreach emails,
-- and records what it did. Everything it does goes through api/agent/. See
-- read-me/Marketing-agent.md. Every table is split by environment, because production and
-- dev share this database.

-- Switches, limits and platform sign-ins, one row per setting. A missing row means the
-- default in AGENT_DEFAULTS (api/agent/lib.php), where everything starts off.
CREATE TABLE IF NOT EXISTS agent_settings (
    environment ENUM('production', 'sandbox') NOT NULL,
    setting_key VARCHAR(60) NOT NULL,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (environment, setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per run. api_calls is counted against the run's allowance, and the number of rows
-- per day is what caps how often the agent can run.
CREATE TABLE IF NOT EXISTS agent_runs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production', 'sandbox') NOT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME DEFAULT NULL,
    api_calls INT NOT NULL DEFAULT 0,
    summary TEXT DEFAULT NULL COMMENT 'The agent''s own account of the run, emailed to the owner',
    emailed_at DATETIME DEFAULT NULL,
    INDEX idx_env_started (environment, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The site's own record of everything the agent did or was refused. Written by the site,
-- not the agent, so it is the record to trust.
CREATE TABLE IF NOT EXISTS agent_actions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production', 'sandbox') NOT NULL,
    run_id INT DEFAULT NULL,
    action VARCHAR(40) NOT NULL,
    status ENUM('ok', 'refused', 'failed') NOT NULL,
    detail TEXT COMMENT 'JSON',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_env_created (environment, created_at),
    INDEX idx_run (run_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The agent's dated log: what it saw, what it tried and expected, and what happened. A run
-- starts with no memory of the last, so this and agent_notes are its memory.
CREATE TABLE IF NOT EXISTS agent_journal (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production', 'sandbox') NOT NULL,
    run_id INT DEFAULT NULL,
    kind ENUM('observation', 'experiment', 'result', 'decision', 'note') NOT NULL,
    experiment_key VARCHAR(60) DEFAULT NULL COMMENT 'Ties an experiment to its later result',
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_env_created (environment, created_at),
    INDEX idx_experiment (experiment_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Named notes the agent keeps and rewrites, such as what has worked. The note called
-- 'from-the-owner' is written on the admin page and only read by the agent.
CREATE TABLE IF NOT EXISTS agent_notes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production', 'sandbox') NOT NULL,
    name VARCHAR(80) NOT NULL,
    body TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_env_name (environment, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every post and outreach email the agent wants to send. While approval is on, a row waits
-- as 'pending' for the owner. Approved rows are carried out and end as 'done' or 'failed'.
CREATE TABLE IF NOT EXISTS agent_proposals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production', 'sandbox') NOT NULL,
    run_id INT DEFAULT NULL,
    kind ENUM('post', 'email', 'reply') NOT NULL COMMENT 'reply: a Reddit reply the owner posts by hand',
    platform VARCHAR(20) DEFAULT NULL COMMENT 'For posts: bluesky or linkedin. For replies: reddit or youtube',
    payload TEXT NOT NULL COMMENT 'JSON: the text or the email, its sources, and what the agent first wrote if the owner changed it',
    text_hash CHAR(64) NOT NULL COMMENT 'To catch the same post, or an email to the same address, twice',
    status ENUM('pending', 'approved', 'rejected', 'done', 'failed') NOT NULL DEFAULT 'pending',
    edited TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The owner changed the wording before approving',
    owner_note VARCHAR(500) DEFAULT NULL COMMENT 'Why it was rejected or changed, shown to the agent',
    result TEXT DEFAULT NULL COMMENT 'JSON: the post id and its numbers, the lead id, or the error',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME DEFAULT NULL,
    told_agent_at DATETIME DEFAULT NULL COMMENT 'When the decision was shown to the agent, so it is shown once',
    INDEX idx_env_status (environment, status),
    INDEX idx_env_kind_created (environment, kind, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-run audit trail for every cron job. Each cron calls cron_run_start
-- at the top, increments named metrics throughout its work
-- (cron_metric_incr / cron_metric_set in cron/lib/run_tracker.php), then
-- calls cron_run_finish on exit. The /admin/crons page reads this table
-- to render a dashboard of cron activity over a chosen time range.
CREATE TABLE IF NOT EXISTS cron_runs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    cron_name VARCHAR(100) NOT NULL,
    started_at DATETIME NOT NULL,
    completed_at DATETIME DEFAULT NULL,
    status ENUM('running','ok','error') NOT NULL DEFAULT 'running',
    error_message TEXT DEFAULT NULL,
    metrics JSON DEFAULT NULL,
    INDEX idx_cron_started (cron_name, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which owner reminder emails have gone out, so each is sent once (mileage periods, expiry dates, the year-end checklist)
-- or no more often than its own limit (the cron problem alert). No environment column: only production sends these.
CREATE TABLE IF NOT EXISTS owner_reminders_sent (
    reminder_key VARCHAR(191) NOT NULL PRIMARY KEY,
    sent_at DATETIME NOT NULL,
    detail VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-visitor funnel event log. Captures every step of the referral funnel
-- (landing -> downloads_page -> download_click -> app_first_run ->
-- premium_signup -> premium_paid -> premium_churned). The argo_visitor_id
-- cookie ties events together across sessions; on Premium signup all prior
-- events for that visitor get backfilled with subscription_id + user_id so
-- attribution survives a logged-out browse-to-buy flow.
-- Files a user chose to send after an import failed, so the reason can be seen.
-- Held briefly and deleted by cron/purge_import_files.php whether or not anyone
-- looked. The file itself lives encrypted in storage/import-diagnostics/; only
-- its description is here. No original filename is kept: people name statements
-- after their business.
CREATE TABLE IF NOT EXISTS import_diagnostic_files (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    storage_name CHAR(64) NOT NULL UNIQUE COMMENT 'Random name on disk, derived from nothing about the file or the person.',
    device_hash VARCHAR(64) DEFAULT NULL COMMENT 'Ties the file to the telemetry device that failed, for the admin view only.',
    failure_reason VARCHAR(64) NOT NULL COMMENT 'The ImportFailed context that prompted the offer, e.g. bank-pdf:extract-empty.',
    file_kind VARCHAR(8) NOT NULL COMMENT 'PDF, CSV, XLSX or XLS.',
    file_bytes INT UNSIGNED NOT NULL COMMENT 'Size of the original file, before encryption.',
    page_count SMALLINT UNSIGNED DEFAULT NULL COMMENT 'PDFs only.',
    app_version VARCHAR(20) DEFAULT NULL,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    state ENUM('held','downloaded') NOT NULL DEFAULT 'held',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL COMMENT 'Purged at this time regardless of state.',
    downloaded_at DATETIME DEFAULT NULL,
    downloaded_by VARCHAR(100) DEFAULT NULL COMMENT 'Admin username, so every download is attributable.',
    INDEX idx_state_expires (state, expires_at),
    INDEX idx_environment_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS referral_events (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    visitor_id CHAR(36) DEFAULT NULL COMMENT 'UUID from argo_visitor_id cookie; NULL for unattributed app_first_run events',
    source_code VARCHAR(100) DEFAULT NULL,
    event_type ENUM(
        'landing','downloads_page','download_click','app_first_run',
        'premium_signup','premium_paid','premium_churned',
        'premium_buy_click','premium_checkout',
        'store_click','download_link_email'
    ) NOT NULL,
    event_data JSON DEFAULT NULL,
    subscription_id VARCHAR(50) DEFAULT NULL,
    user_id INT DEFAULT NULL,
    page_url VARCHAR(500) DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    country_code VARCHAR(2) DEFAULT NULL,
    region VARCHAR(100) DEFAULT NULL COMMENT 'Geo region/state resolved from IP via ipinfo.io (best-effort).',
    city VARCHAR(100) DEFAULT NULL COMMENT 'Geo city resolved from IP via ipinfo.io (best-effort).',
    keyword VARCHAR(150) DEFAULT NULL COMMENT 'Search/campaign keyword captured from ?utm_term on the landing event.',
    source_survey_answer VARCHAR(20) DEFAULT NULL COMMENT 'On app_first_run rows only: user answer to "Where did you hear about us?". A key from the options list in config/survey-options.json.',
    source_survey_other_text VARCHAR(300) DEFAULT NULL COMMENT 'Freeform user input when source_survey_answer is a freeform choice ("other", or "ai" with the assistant and what the person asked it).',
    source_survey_answered_at DATETIME DEFAULT NULL,
    survey_goal VARCHAR(40) DEFAULT NULL COMMENT 'On app_first_run rows only: answer to "What did you come to do?", asked beside the source question from app version 2.0.20. A key from the goals list in config/survey-options.json.',
    survey_goal_other_text VARCHAR(200) DEFAULT NULL COMMENT 'Freeform user input when survey_goal is a freeform choice.',
    exit_survey_answer VARCHAR(40) DEFAULT NULL COMMENT 'On app_first_run rows only: the goal picked when the app asked, on closing with nothing recorded, what the person was hoping to do. A key from the goals list. NULL when they only wrote a note.',
    exit_survey_text VARCHAR(500) DEFAULT NULL COMMENT 'What the person wrote when asked whether anything got in the way.',
    exit_survey_answered_at DATETIME DEFAULT NULL,
    js_confirmed TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Page-view events (landing, downloads_page) start 0 and are set to 1 by a client-side JS beacon (api/referral/confirm.php), which filters out headless bots that never run JS. Non-page-view events are inserted as 1.',
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_visitor (visitor_id),
    INDEX idx_source_event_created (source_code, event_type, created_at),
    INDEX idx_event_created (event_type, created_at),
    INDEX idx_visitor_confirm (visitor_id, event_type, js_confirmed),
    INDEX idx_subscription (subscription_id),
    INDEX idx_env_created (environment, created_at),
    INDEX idx_ip (ip_address),
    INDEX idx_survey_answer (source_survey_answer, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Manual monthly ad-spend entry per source. Used to compute Customer
-- Acquisition Cost (CAC) and LTV:CAC ratio in the admin funnel UI. Period
-- granularity is one calendar month; period_start is always YYYY-MM-01.
CREATE TABLE IF NOT EXISTS campaign_spend (
    id INT PRIMARY KEY AUTO_INCREMENT,
    source_code VARCHAR(100) NOT NULL,
    period_start DATE NOT NULL COMMENT 'First day of month (YYYY-MM-01)',
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    notes TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_source_period (source_code, period_start),
    INDEX idx_period (period_start),
    FOREIGN KEY (source_code) REFERENCES referral_links(source_code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- Affiliate program
-- ============================================================

-- Affiliates: an existing community_users member who owns a referral source_code
-- and earns commission on subscriptions attributed to it. The referral_links row
-- for source_code is created on approval, so the link is dead until approved.
CREATE TABLE IF NOT EXISTS affiliates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    source_code VARCHAR(100) NOT NULL UNIQUE COMMENT 'The referral_links.source_code this affiliate owns (e.g. aff-username)',
    status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    commission_rate DECIMAL(5,4) NOT NULL DEFAULT 0.5000 COMMENT '0.5000 = 50%. Per-affiliate so terms can be overridden later.',
    commission_window_months INT NOT NULL DEFAULT 12 COMMENT 'Months from each subscription''s first payment during which payments earn commission',
    payout_method VARCHAR(20) NOT NULL DEFAULT 'paypal',
    payout_email VARCHAR(255) DEFAULT NULL COMMENT 'PayPal (or other) email for external payout',
    payout_currency CHAR(3) DEFAULT NULL COMMENT 'Wise payout currency; NULL for PayPal',
    payout_details TEXT DEFAULT NULL COMMENT 'portal_encrypt() JSON of the details Wise needs where it cannot pay by email',
    payout_details_last4 VARCHAR(4) DEFAULT NULL COMMENT 'The only part of payout_details shown after saving',
    application_reason TEXT DEFAULT NULL COMMENT 'Why they want to join / audience info',
    promo_url VARCHAR(500) DEFAULT NULL COMMENT 'Where they will promote (channel/site)',
    applied_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME DEFAULT NULL,
    reviewed_by VARCHAR(50) DEFAULT NULL COMMENT 'admin username that approved or rejected',
    review_notes TEXT DEFAULT NULL,
    kind ENUM('creator', 'accountant') NOT NULL DEFAULT 'creator' COMMENT 'accountant is a member of Argo accountants: status approved means Verified, rejected means Declined',
    full_name VARCHAR(150) DEFAULT NULL,
    firm_name VARCHAR(200) DEFAULT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    country CHAR(2) DEFAULT NULL COMMENT 'ISO country code of the practice',
    region VARCHAR(100) DEFAULT NULL COMMENT 'Province or state',
    city VARCHAR(100) DEFAULT NULL,
    body_code VARCHAR(40) DEFAULT NULL COMMENT 'Key in config/accountant_bodies.php: other or bookkeeping-business when typed in',
    body_name VARCHAR(150) DEFAULT NULL COMMENT 'The body as typed, for a country config/accountant_bodies.php does not list',
    membership_number VARCHAR(100) DEFAULT NULL COMMENT 'Or the business registration number for a bookkeeping business',
    website VARCHAR(500) DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    directory_listed TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Shown in Find an Argo accountant once verified',
    directory_slug VARCHAR(120) DEFAULT NULL COMMENT 'The profile address under /accountants/find/',
    services VARCHAR(500) DEFAULT NULL COMMENT 'Comma separated, shown on the directory card',
    languages VARCHAR(255) DEFAULT NULL COMMENT 'Comma separated',
    bio TEXT DEFAULT NULL,
    reward_mode ENUM('payout', 'client_discount') NOT NULL DEFAULT 'payout' COMMENT 'payout: 50% of each payment to PayPal; client_discount: referred customers get half price for their first year instead',
    level ENUM('verified', 'silver', 'gold') DEFAULT NULL COMMENT 'Kept in step with paying clients by the dashboard, the status endpoint and the accountant_daily cron',
    licence_key VARCHAR(50) DEFAULT NULL COMMENT 'The premium_subscription_keys row with plan_tier accountant',
    terms_accepted_at DATETIME DEFAULT NULL,
    last_active_at DATETIME DEFAULT NULL COMMENT 'Last licence check or dashboard visit, for directory order',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env so sandbox test data does not pollute prod totals.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_env (user_id, environment),
    UNIQUE KEY uq_aff_directory_slug (directory_slug, environment),
    INDEX idx_status (status),
    INDEX idx_source_code (source_code),
    INDEX idx_aff_licence_key (licence_key),
    INDEX idx_aff_directory (environment, kind, status, directory_listed, level),
    FOREIGN KEY (user_id) REFERENCES community_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE affiliates ADD COLUMN kind ENUM('creator', 'accountant') NOT NULL DEFAULT 'creator' COMMENT 'accountant is a member of Argo accountants: status approved means Verified, rejected means Declined' AFTER review_notes, ADD COLUMN full_name VARCHAR(150) DEFAULT NULL AFTER kind, ADD COLUMN firm_name VARCHAR(200) DEFAULT NULL AFTER full_name, ADD COLUMN phone VARCHAR(40) DEFAULT NULL AFTER firm_name, ADD COLUMN country CHAR(2) DEFAULT NULL COMMENT 'ISO country code of the practice' AFTER phone, ADD COLUMN region VARCHAR(100) DEFAULT NULL COMMENT 'Province or state' AFTER country, ADD COLUMN city VARCHAR(100) DEFAULT NULL AFTER region, ADD COLUMN body_code VARCHAR(40) DEFAULT NULL COMMENT 'Key in config/accountant_bodies.php: other or bookkeeping-business when typed in' AFTER city, ADD COLUMN body_name VARCHAR(150) DEFAULT NULL COMMENT 'The body as typed, for a country config/accountant_bodies.php does not list' AFTER body_code, ADD COLUMN membership_number VARCHAR(100) DEFAULT NULL COMMENT 'Or the business registration number for a bookkeeping business' AFTER body_name, ADD COLUMN website VARCHAR(500) DEFAULT NULL AFTER membership_number, ADD COLUMN verified_at DATETIME DEFAULT NULL AFTER website, ADD COLUMN directory_listed TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Shown in Find an Argo accountant once verified' AFTER verified_at, ADD COLUMN directory_slug VARCHAR(120) DEFAULT NULL COMMENT 'The profile address under /accountants/find/' AFTER directory_listed, ADD COLUMN services VARCHAR(500) DEFAULT NULL COMMENT 'Comma separated, shown on the directory card' AFTER directory_slug, ADD COLUMN languages VARCHAR(255) DEFAULT NULL COMMENT 'Comma separated' AFTER services, ADD COLUMN bio TEXT DEFAULT NULL AFTER languages, ADD COLUMN reward_mode ENUM('payout', 'client_discount') NOT NULL DEFAULT 'payout' COMMENT 'payout: 50% of each payment to PayPal; client_discount: referred customers get half price for their first year instead' AFTER bio, ADD COLUMN level ENUM('verified', 'silver', 'gold') DEFAULT NULL COMMENT 'Kept in step with paying clients by the dashboard, the status endpoint and the accountant_daily cron' AFTER reward_mode, ADD COLUMN licence_key VARCHAR(50) DEFAULT NULL COMMENT 'The premium_subscription_keys row with plan_tier accountant' AFTER level, ADD COLUMN terms_accepted_at DATETIME DEFAULT NULL AFTER licence_key, ADD COLUMN last_active_at DATETIME DEFAULT NULL COMMENT 'Last licence check or dashboard visit, for directory order' AFTER terms_accepted_at, ADD UNIQUE KEY uq_aff_directory_slug (directory_slug, environment), ADD INDEX idx_aff_licence_key (licence_key), ADD INDEX idx_aff_directory (environment, kind, status, directory_listed, level);
-- ALTER TABLE premium_subscriptions MODIFY plan_tier ENUM('premium','premium_payroll','premium_payroll_ca','accountant') NOT NULL DEFAULT 'premium' COMMENT 'premium_payroll adds payroll for Canada and the US; premium_payroll_ca adds Canadian payroll only, for lifetime deals and Premium bought before payroll had its own plan; accountant is the free Argo accountants licence.';
-- ALTER TABLE premium_subscription_keys MODIFY plan_tier ENUM('premium','premium_payroll','premium_payroll_ca','accountant') NOT NULL DEFAULT 'premium' COMMENT 'The plan a redemption of this key creates.';

-- Affiliate payouts: manual ledger of money actually paid out to an affiliate.
-- Commission earned is computed on the fly from premium_subscription_payments;
-- owed = earned - SUM(affiliate_payouts.amount).
CREATE TABLE IF NOT EXISTS affiliate_payouts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    affiliate_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    paid_at DATE NOT NULL COMMENT 'Date the payout was actually sent externally',
    method VARCHAR(20) NOT NULL DEFAULT 'paypal',
    reference VARCHAR(255) DEFAULT NULL COMMENT 'External txn id / PayPal reference',
    notes TEXT DEFAULT NULL,
    recorded_by VARCHAR(50) DEFAULT NULL COMMENT 'admin username who recorded it',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_affiliate (affiliate_id),
    INDEX idx_paid_at (paid_at),
    FOREIGN KEY (affiliate_id) REFERENCES affiliates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- Argo accountants (read-me/Accountants.md)
-- ============================================================

-- Each client an accountant works for. Rows come from the referral link or code, an invite, a copy sent through Argo, or a client key the accountant attached to a file they keep.
CREATE TABLE IF NOT EXISTS accountant_clients (
    id INT PRIMARY KEY AUTO_INCREMENT,
    affiliate_id INT NOT NULL,
    company_hash CHAR(64) DEFAULT NULL COMMENT 'SHA-256 of the client company file ID; the ID itself is never stored',
    company_name VARCHAR(200) DEFAULT NULL,
    owner_name VARCHAR(150) DEFAULT NULL,
    linked_via ENUM('link', 'invite', 'copy', 'kept') NOT NULL COMMENT 'link covers the referral link and the code',
    linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'The client''s premium_subscriptions row, once known',
    credited TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when the client earns the accountant the reward: joined through the link or code, or subscribed within 30 days of linking',
    paying_before_link TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Already on Premium when linked, so counts toward the level but earns nothing',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_acl_company (affiliate_id, company_hash, environment),
    UNIQUE KEY uq_acl_subscription (affiliate_id, subscription_id, environment),
    INDEX idx_acl_company_hash (company_hash, environment),
    INDEX idx_acl_subscription_id (subscription_id, environment),
    FOREIGN KEY (affiliate_id) REFERENCES affiliates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A client asking their accountant to join. The code in the emailed link links the two once the accountant joins.
CREATE TABLE IF NOT EXISTS accountant_invites (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invite_code CHAR(16) NOT NULL,
    company_hash CHAR(64) NOT NULL,
    company_name VARCHAR(200) DEFAULT NULL,
    owner_name VARCHAR(150) DEFAULT NULL,
    accountant_name VARCHAR(150) DEFAULT NULL,
    accountant_email VARCHAR(255) NOT NULL,
    note TEXT DEFAULT NULL,
    client_email VARCHAR(255) DEFAULT NULL COMMENT 'From the client''s Premium key, for the note that the accountant is ready',
    client_subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'The client''s subscription when they already pay',
    affiliate_id INT DEFAULT NULL COMMENT 'The accountant once they accept',
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    accepted_at DATETIME DEFAULT NULL,
    reminded_at DATETIME DEFAULT NULL COMMENT 'When the accountant last told the client they are ready for the books',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production',
    UNIQUE KEY uq_aci_code (invite_code),
    INDEX idx_aci_email (accountant_email, environment),
    INDEX idx_aci_company (company_hash, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Locked accountant's copies and changes files sent through Argo. The server only holds the encrypted file; accountant_daily deletes it when it expires.
CREATE TABLE IF NOT EXISTS accountant_transfers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    public_id CHAR(32) NOT NULL COMMENT 'The transfer ID the app uses',
    kind ENUM('copy', 'changes', 'template', 'report') NOT NULL COMMENT 'template and report are the franchise pack''s files, used while FRANCHISE_ENABLED is on',
    affiliate_id INT DEFAULT NULL COMMENT 'The accountant, once known',
    accountant_email VARCHAR(255) DEFAULT NULL COMMENT 'Where a copy goes, which may be someone not yet in Argo accountants',
    company_hash CHAR(64) NOT NULL,
    company_name VARCHAR(200) DEFAULT NULL,
    owner_name VARCHAR(150) DEFAULT NULL,
    client_email VARCHAR(255) DEFAULT NULL COMMENT 'Where the notice of returned changes goes',
    client_subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'The client''s subscription that sent the copy, or that the changes go back to',
    copy_id VARCHAR(64) DEFAULT NULL COMMENT 'The copy''s own ID from the app, shared by a copy and its changes file',
    dividing_date DATE DEFAULT NULL COMMENT 'The last day the accountant may change, as the client chose it',
    file_name VARCHAR(255) NOT NULL COMMENT 'The name the download is saved under',
    stored_name CHAR(64) NOT NULL COMMENT 'Random file name under storage/accountant-transfers',
    size_bytes BIGINT NOT NULL,
    sha256 CHAR(64) NOT NULL,
    received_bytes BIGINT NOT NULL DEFAULT 0,
    state ENUM('uploading', 'ready', 'deleted') NOT NULL DEFAULT 'uploading',
    upload_token_hash CHAR(64) NOT NULL,
    download_token CHAR(48) DEFAULT NULL,
    note VARCHAR(1000) DEFAULT NULL COMMENT 'Short message shown in the email',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME DEFAULT NULL,
    expires_at DATETIME NOT NULL,
    downloaded_at DATETIME DEFAULT NULL,
    accepted_at DATETIME DEFAULT NULL COMMENT 'When the client accepted a changes file',
    accepted_by VARCHAR(150) DEFAULT NULL COMMENT 'Who accepted it, as the client''s app names them',
    deleted_at DATETIME DEFAULT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production',
    UNIQUE KEY uq_act_public_id (public_id),
    UNIQUE KEY uq_act_download_token (download_token),
    INDEX idx_act_affiliate (affiliate_id, environment, state),
    INDEX idx_act_company (company_hash, environment, state),
    INDEX idx_act_expires (state, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The computers an accountant licence is on, up to three. No environment column, because a licence key carries none: premium_subscription_keys is shared by both sites too.
CREATE TABLE IF NOT EXISTS accountant_licence_devices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subscription_key VARCHAR(50) NOT NULL,
    device_id VARCHAR(255) NOT NULL,
    device_name VARCHAR(100) DEFAULT NULL,
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ald_key_device (subscription_key, device_id),
    INDEX idx_ald_key_seen (subscription_key, last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every reward choice an accountant made, so each referred customer is judged by the choice in force when they subscribed.
CREATE TABLE IF NOT EXISTS accountant_reward_changes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    affiliate_id INT NOT NULL,
    reward_mode ENUM('payout', 'client_discount') NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production',
    INDEX idx_arc_affiliate (affiliate_id, environment, changed_at),
    FOREIGN KEY (affiliate_id) REFERENCES affiliates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-call timing of desktop AI operations (receipt scan, bank categorize, supplier
-- suggestion, spreadsheet analysis/processing via /api/ai/completions.php, and bank
-- PDF extraction via /api/bank/extract.php). elapsed_ms is the SERVER-measured Gemini
-- wall time, isolated from the user's network. The desktop app fetches aggregated
-- p50/p90 priors from /api/ai/timing-priors.php to drive accurate, smooth progress
-- bars. No user/device identity is stored (not needed for duration priors). Also
-- created lazily by api/ai/_timing.php so a fresh server works without a migration.
CREATE TABLE IF NOT EXISTS ai_call_timings (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    operation VARCHAR(40) NOT NULL COMMENT 'receipt_scan, bank_categorize, supplier_category, spreadsheet_analysis, spreadsheet_process, bank_pdf_extract, completion',
    model VARCHAR(50) NOT NULL,
    size_feature INT DEFAULT NULL COMMENT 'Op-specific size hint: image bytes, line count, column count, pdf bytes',
    page_count INT DEFAULT NULL COMMENT 'PDFs only',
    input_bytes INT DEFAULT NULL,
    mime VARCHAR(30) DEFAULT NULL,
    prompt_tokens INT DEFAULT NULL,
    output_tokens INT DEFAULT NULL,
    thought_tokens INT DEFAULT NULL COMMENT 'Hidden reasoning tokens, billed as output',
    max_output_tokens INT DEFAULT NULL,
    finish_reason VARCHAR(20) DEFAULT NULL COMMENT 'Non-STOP rows are excluded from priors',
    elapsed_ms INT NOT NULL COMMENT 'Server-measured Gemini generate wall time',
    poll_count INT DEFAULT NULL COMMENT 'PDF Files-API polls until ACTIVE',
    success TINYINT(1) NOT NULL DEFAULT 1,
    check_result VARCHAR(20) DEFAULT NULL COMMENT 'Bank statements: balanced, fixed, off or unchecked against the printed balances',
    check_gap DECIMAL(14,2) DEFAULT NULL COMMENT 'Closing balance minus what the rows come to',
    app_platform VARCHAR(20) DEFAULT NULL,
    caller VARCHAR(16) DEFAULT NULL COMMENT 'Start of the license key hash or device id hash, as the AI rate limit uses',
    tier ENUM('free','premium') DEFAULT NULL,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_op_model_created (operation, model, created_at),
    INDEX idx_created (created_at),
    INDEX idx_env_caller_created (environment, caller, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Mobile sync (phone pairing + E2E-encrypted snapshot/queue) =====

-- Short-lived pairing tokens shown in the desktop QR, redeemed once by the phone.
-- Also supports the short-code pairing flow: a phone-entered code (short_code) claims
-- the row, uploads its public key, and the desktop delivers the RSA-encrypted sync key
-- back down (phone_public_key / encrypted_sync_key are opaque ciphertext to the server).
CREATE TABLE IF NOT EXISTS mobile_sync_pairings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production, which share this table',
    pairing_token VARCHAR(64) NOT NULL UNIQUE COMMENT 'bin2hex(random_bytes(16))',
    short_code VARCHAR(16) NULL COMMENT '8 chars from 23456789ABCDEFGHJKMNPQRSTVWXYZ, entered manually by the phone',
    owner_identity_hash VARCHAR(64) NOT NULL COMMENT 'sha256 license key hash (premium) or device id hash (free)',
    company_uid VARCHAR(64) NOT NULL COMMENT 'opaque per-company id generated by the desktop',
    company_label VARCHAR(255) NOT NULL DEFAULT '',
    phone_public_key TEXT NULL COMMENT 'ephemeral RSA public key uploaded by the phone on claim',
    encrypted_sync_key TEXT NULL COMMENT 'RSA-OAEP ciphertext of the sync key, opaque to the server',
    device_token_hash VARCHAR(64) NULL COMMENT 'sha256 of the device token minted on claim',
    device_label VARCHAR(255) NOT NULL DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'pending' COMMENT 'pending -> claimed -> delivered by short code, or pending -> redeemed by QR code',
    claimed_at DATETIME NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_expires_at (expires_at),
    UNIQUE KEY uq_short_code (short_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paired phones. One row per phone per company.
CREATE TABLE IF NOT EXISTS mobile_sync_devices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production, which share this table',
    device_token_hash VARCHAR(64) NOT NULL UNIQUE COMMENT 'sha256 of the long-lived device token',
    owner_identity_hash VARCHAR(64) NOT NULL,
    company_uid VARCHAR(64) NOT NULL,
    device_label VARCHAR(255) NOT NULL DEFAULT '',
    last_seen_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_company_uid (company_uid),
    INDEX idx_owner_identity_hash (owner_identity_hash),
    INDEX idx_env_company (environment, company_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One current encrypted read-model snapshot per company. Ciphertext is opaque to the server.
CREATE TABLE IF NOT EXISTS mobile_sync_snapshots (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production, which share this table',
    company_uid VARCHAR(64) NOT NULL,
    owner_identity_hash VARCHAR(64) NOT NULL,
    ciphertext LONGTEXT NOT NULL COMMENT 'opaque base64 blob, encrypted on the desktop',
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_env_owner_company (environment, owner_identity_hash, company_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pending phone-scanned transactions waiting for the desktop to ingest. Ciphertext is opaque.
CREATE TABLE IF NOT EXISTS mobile_sync_queue (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL DEFAULT 'production' COMMENT 'sandbox or production, which share this table',
    company_uid VARCHAR(64) NOT NULL,
    owner_identity_hash VARCHAR(64) NOT NULL,
    from_device_id INT NOT NULL,
    op_id VARCHAR(64) NULL COMMENT 'the phone op id, so a retried push is stored once',
    ciphertext LONGTEXT NOT NULL COMMENT 'opaque base64 blob (scanned transaction + image), encrypted on the phone',
    taken_by VARCHAR(64) NULL COMMENT 'receiver_key of the company file that last pulled it',
    taken_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_company_uid (company_uid),
    INDEX idx_env_company (environment, company_uid),
    UNIQUE KEY uq_env_owner_company_op (environment, owner_identity_hash, company_uid, op_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The one company file that books what the phones send, per sync owner and company. The label is opaque to the server.
CREATE TABLE IF NOT EXISTS mobile_sync_receivers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL COMMENT 'sandbox or production, which share this table',
    owner_identity_hash VARCHAR(64) NOT NULL,
    company_uid VARCHAR(64) NOT NULL,
    receiver_key VARCHAR(64) NOT NULL COMMENT 'sha256 of the desktop install id and the company file path, made by the desktop',
    receiver_label TEXT NOT NULL COMMENT 'file name and computer name, sealed with the sync key on the desktop',
    license_key_enc TEXT NULL COMMENT 'portal_encrypt of the license key the receiving desktop last sent, for the phone''s receipt reads',
    desktop_device_hash VARCHAR(64) NULL COMMENT 'sha256 of the device id the receiving desktop last sent',
    claimed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_pull_at DATETIME NULL,
    UNIQUE KEY uq_env_owner_company (environment, owner_identity_hash, company_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invoice emails sent for a phone op, so a retry within 30 days answers the first result and emails nobody again.
CREATE TABLE IF NOT EXISTS portal_email_sends (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment VARCHAR(16) NOT NULL,
    company_id INT NOT NULL,
    send_key VARCHAR(64) NOT NULL COMMENT 'the phone op id the desktop sends as emailKey',
    invoice_id VARCHAR(100) NOT NULL,
    email_sent TINYINT(1) NULL COMMENT 'NULL while the email is being sent',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_env_company_key (environment, company_id, send_key),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Argo Books public API (v1)
--
-- An ingest store, NOT a mirror of anyone's books. Third-party developers push
-- objects here with a merchant-issued key; the desktop app pulls them, shows the
-- merchant a preview, and imports the approved ones into the local company file
-- as a single undoable action (the same shape as the Stripe importer).
--
-- Consequences baked into these tables:
--   * Every resource row carries an import lifecycle. A row is a proposal
--     until the desktop says otherwise.
--   * Public ids (cus_, exp_, ...) are API ids. They are NOT the ids the desktop
--     assigns; local_ref carries that back once known.
--   * Money is stored in integer minor units, like Stripe, so nothing rounds.
--   * environment is the deploy split (sandbox = dev.argorobots.com), not a
--     user-facing test mode. Every query MUST filter on it.
-- ============================================================================

-- One row per Argo Books company that has turned the API on.
CREATE TABLE IF NOT EXISTS api_accounts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    public_id VARCHAR(40) NOT NULL COMMENT 'acct_<24 hex>, returned to callers',
    owner_identity_hash CHAR(64) NOT NULL COMMENT 'Same identity as api/sync: sha256 of license key (premium) or device id (free)',
    company_uid VARCHAR(64) NOT NULL COMMENT 'Which company file on the desktop this account feeds',
    subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'The Premium subscription that pays for it. The API is Premium only, so /v1 refuses keys once this lapses',
    display_name VARCHAR(255) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_api_accounts_public_id (public_id),
    UNIQUE KEY uk_api_accounts_owner_company (owner_identity_hash, company_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Merchant-issued credentials. Multiple live keys per account so a merchant can
-- hand a distinct one to each developer and revoke them independently.
CREATE TABLE IF NOT EXISTS api_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'key_<24 hex>',
    key_hash CHAR(64) NOT NULL COMMENT 'sha256 of the secret. The secret itself is shown once at creation and never stored',
    key_hint VARCHAR(24) NOT NULL COMMENT 'ab_1a2b...wxyz, safe to display in Settings and logs',
    label VARCHAR(100) NOT NULL DEFAULT '',
    scopes VARCHAR(255) NOT NULL DEFAULT 'read,write' COMMENT 'Comma-separated: read, write',
    last_used_at DATETIME DEFAULT NULL,
    revoked_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_keys_hash (key_hash),
    UNIQUE KEY uk_api_keys_public_id (public_id),
    INDEX idx_api_keys_account (account_id, revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A desktop import run. Groups the objects the merchant approved together so the
-- app can undo the whole thing, and so a developer can see when their data landed.
CREATE TABLE IF NOT EXISTS api_import_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'imb_<24 hex>',
    status ENUM('open','completed','reverted') NOT NULL DEFAULT 'open',
    object_counts JSON DEFAULT NULL COMMENT 'Per-resource counts, e.g. {"expense":4,"customer":2}',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_batches_public_id (public_id),
    INDEX idx_api_batches_account (account_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'cus_<24 hex>',
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    company VARCHAR(255) DEFAULT NULL,
    tax_number VARCHAR(60) DEFAULT NULL,
    address_line1 VARCHAR(255) DEFAULT NULL,
    address_line2 VARCHAR(255) DEFAULT NULL,
    city VARCHAR(120) DEFAULT NULL,
    state VARCHAR(120) DEFAULT NULL,
    postal_code VARCHAR(30) DEFAULT NULL,
    country CHAR(2) DEFAULT NULL COMMENT 'ISO 3166-1 alpha-2',
    notes TEXT DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL COMMENT 'Id the desktop assigned after import. NULL until then',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_customers_public_id (public_id),
    INDEX idx_api_customers_list (account_id, deleted_at, id),
    INDEX idx_api_customers_pending (account_id, import_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_suppliers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'sup_<24 hex>',
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    website VARCHAR(255) DEFAULT NULL,
    tax_number VARCHAR(60) DEFAULT NULL,
    address_line1 VARCHAR(255) DEFAULT NULL,
    address_line2 VARCHAR(255) DEFAULT NULL,
    city VARCHAR(120) DEFAULT NULL,
    state VARCHAR(120) DEFAULT NULL,
    postal_code VARCHAR(30) DEFAULT NULL,
    country CHAR(2) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_suppliers_public_id (public_id),
    INDEX idx_api_suppliers_list (account_id, deleted_at, id),
    INDEX idx_api_suppliers_pending (account_id, import_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'cat_<24 hex>',
    name VARCHAR(255) NOT NULL,
    kind ENUM('expense','revenue') NOT NULL,
    parent VARCHAR(40) DEFAULT NULL COMMENT 'public_id of another api_categories row',
    description TEXT DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_categories_public_id (public_id),
    INDEX idx_api_categories_list (account_id, deleted_at, id),
    INDEX idx_api_categories_pending (account_id, import_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'prd_<24 hex>',
    name VARCHAR(255) NOT NULL,
    sku VARCHAR(120) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    unit VARCHAR(40) DEFAULT NULL COMMENT 'each, hour, kg, ...',
    unit_amount BIGINT DEFAULT NULL COMMENT 'Minor units of currency, like Stripe. 1999 = 19.99 USD',
    currency CHAR(3) DEFAULT NULL,
    tax_rate DECIMAL(7,4) DEFAULT NULL COMMENT 'Percent, e.g. 13.0000',
    category VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_categories row',
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_products_public_id (public_id),
    INDEX idx_api_products_list (account_id, deleted_at, id),
    INDEX idx_api_products_pending (account_id, import_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_expenses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'exp_<24 hex>',
    description VARCHAR(500) NOT NULL,
    amount BIGINT NOT NULL COMMENT 'Total including tax, in minor units',
    currency CHAR(3) NOT NULL,
    tax_amount BIGINT NOT NULL DEFAULT 0,
    occurred_on DATE NOT NULL,
    supplier VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_suppliers row',
    category VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_categories row',
    payment_method VARCHAR(40) DEFAULT NULL,
    reference VARCHAR(120) DEFAULT NULL COMMENT 'Developer-side document number, shown to the merchant during review',
    notes TEXT DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_expenses_public_id (public_id),
    INDEX idx_api_expenses_list (account_id, deleted_at, id),
    INDEX idx_api_expenses_pending (account_id, import_status, id),
    INDEX idx_api_expenses_occurred (account_id, occurred_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_revenue (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'rev_<24 hex>',
    description VARCHAR(500) NOT NULL,
    amount BIGINT NOT NULL COMMENT 'Gross including tax, in minor units',
    currency CHAR(3) NOT NULL,
    tax_amount BIGINT NOT NULL DEFAULT 0,
    discount_amount BIGINT NOT NULL DEFAULT 0,
    fee_amount BIGINT NOT NULL DEFAULT 0 COMMENT 'Processing fee withheld upstream, so the desktop can book it as an expense',
    occurred_on DATE NOT NULL,
    customer VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_customers row',
    category VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_categories row',
    payment_method VARCHAR(40) DEFAULT NULL,
    reference VARCHAR(120) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_revenue_public_id (public_id),
    INDEX idx_api_revenue_list (account_id, deleted_at, id),
    INDEX idx_api_revenue_pending (account_id, import_status, id),
    INDEX idx_api_revenue_occurred (account_id, occurred_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A refund always points at a revenue row, so the desktop can book it as a return
-- against the original sale rather than a free-floating negative amount.
CREATE TABLE IF NOT EXISTS api_refunds (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 're_<24 hex>',
    revenue VARCHAR(40) NOT NULL COMMENT 'public_id of the api_revenue row being refunded',
    amount BIGINT NOT NULL COMMENT 'Positive minor units. The desktop applies the sign',
    currency CHAR(3) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    occurred_on DATE NOT NULL,
    reference VARCHAR(120) DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    import_status ENUM('pending','imported','rejected') NOT NULL DEFAULT 'pending',
    import_batch_id INT DEFAULT NULL,
    imported_at DATETIME DEFAULT NULL,
    local_ref VARCHAR(120) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_refunds_public_id (public_id),
    INDEX idx_api_refunds_list (account_id, deleted_at, id),
    INDEX idx_api_refunds_pending (account_id, import_status, id),
    INDEX idx_api_refunds_revenue (account_id, revenue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Line detail for expenses and revenue. Separate table rather than a JSON column
-- so it can be listed and expanded like any other sub-resource.
CREATE TABLE IF NOT EXISTS api_line_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'li_<24 hex>',
    parent_type ENUM('expense','revenue') NOT NULL,
    parent_public_id VARCHAR(40) NOT NULL,
    product VARCHAR(40) DEFAULT NULL COMMENT 'public_id of an api_products row',
    description VARCHAR(500) NOT NULL,
    quantity DECIMAL(15,4) NOT NULL DEFAULT 1.0000,
    unit_amount BIGINT NOT NULL COMMENT 'Minor units, excluding tax',
    tax_amount BIGINT NOT NULL DEFAULT 0,
    discount_amount BIGINT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_line_items_public_id (public_id),
    INDEX idx_api_line_items_parent (account_id, parent_type, parent_public_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotency-Key cache, same claim-then-run contract as refund_idempotency_cache
-- but keyed on api_accounts instead of portal_companies.
CREATE TABLE IF NOT EXISTS api_idempotency_cache (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    idempotency_key VARCHAR(128) NOT NULL,
    body_hash CHAR(64) NOT NULL,
    response_status SMALLINT UNSIGNED NOT NULL COMMENT '0 = claimed, handler still running',
    response_body LONGTEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_idem_account_key (account_id, idempotency_key),
    INDEX idx_api_idem_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed-window rate limit counters, one row per (key, minute).
CREATE TABLE IF NOT EXISTS api_rate_limits (
    id INT PRIMARY KEY AUTO_INCREMENT,
    api_key_id INT NOT NULL,
    window_started_at DATETIME NOT NULL,
    request_count INT NOT NULL DEFAULT 0,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_rate_key_window (api_key_id, window_started_at),
    INDEX idx_api_rate_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Site-wide rate limit counters (rate_limit_helper.php)
--
-- Backs every anonymous, IP-keyed limit on the site: admin and community
-- login, portal token lookups, license validate/redeem, the paid AI and OCR
-- endpoints, outbound email, sync pairing. Replaced a flat JSON file, which
-- forced every rate-limited request across the whole site to queue behind one
-- exclusive file lock. One row per bucket means requests only contend when
-- they are the same bucket.
--
-- Distinct from api_rate_limits, which keys off a real API key. This one keys
-- off whatever the caller has, usually an IP with no account behind it (or a
-- community user id for posting limits), so there is no foreign key to hang it on.
--
-- bucket_key is '<environment>:<prefix>_<sha256(identifier)>'. The identifier
-- is normally an IP but can be any opaque string (a license key, a browser
-- fingerprint, the literal 'GLOBAL' for a site-wide cap). ascii_bin because
-- the value is hex plus an ASCII prefix, which keeps the primary key narrow
-- and the comparison exact.
--
-- Windows are anchored at first_attempt_at rather than clock-aligned, so a
-- bucket stays tripped until its own window elapses. Rows are deleted
-- opportunistically once they are over two days old; stale rows are harmless
-- before then because reads filter on the window.
CREATE TABLE IF NOT EXISTS rate_limit_counters (
    bucket_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    first_attempt_at DATETIME NOT NULL COMMENT 'UTC. Start of the current window for this bucket',
    PRIMARY KEY (bucket_key),
    INDEX idx_rlc_first_attempt (first_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Argo Books public API: webhooks
--
-- Events describe what the MERCHANT did, not what the developer did. A
-- developer already knows they created an expense; what they cannot see is the
-- moment a human accepted, declined, or undid it. That is the whole value here,
-- and it is why there is no <object>.created event.
-- ============================================================================

CREATE TABLE IF NOT EXISTS api_webhook_endpoints (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'whe_<24 hex>',
    url VARCHAR(500) NOT NULL,
    signing_secret VARCHAR(80) NOT NULL COMMENT 'whsec_..., shown once at creation and used to sign every delivery',
    enabled_events JSON DEFAULT NULL COMMENT 'Array of event types, or NULL for all',
    description VARCHAR(255) NOT NULL DEFAULT '',
    status ENUM('enabled','disabled') NOT NULL DEFAULT 'enabled',
    disabled_reason VARCHAR(255) DEFAULT NULL COMMENT 'Set when auto-disabled after sustained failure',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_whe_public_id (public_id),
    INDEX idx_api_whe_account (account_id, status, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The event log. Readable through GET /v1/events so a developer whose endpoint
-- was down can catch up without needing us to replay anything.
CREATE TABLE IF NOT EXISTS api_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'evt_<24 hex>',
    type VARCHAR(60) NOT NULL COMMENT 'e.g. revenue.imported, import_batch.reverted',
    object_id VARCHAR(40) DEFAULT NULL COMMENT 'The object the event is about',
    data JSON NOT NULL COMMENT 'The serialized object at the time of the event',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES api_accounts(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_events_public_id (public_id),
    INDEX idx_api_events_account (account_id, id),
    INDEX idx_api_events_type (account_id, type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per (event, endpoint). Separate from api_events because the same
-- event fans out to every matching endpoint and each retries independently.
CREATE TABLE IF NOT EXISTS api_webhook_deliveries (
    id INT PRIMARY KEY AUTO_INCREMENT,
    endpoint_id INT NOT NULL,
    event_id INT NOT NULL,
    status ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    last_status_code SMALLINT UNSIGNED DEFAULT NULL,
    last_error VARCHAR(500) DEFAULT NULL,
    delivered_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (endpoint_id) REFERENCES api_webhook_endpoints(id) ON DELETE CASCADE,
    FOREIGN KEY (event_id) REFERENCES api_events(id) ON DELETE CASCADE,
    UNIQUE KEY uk_api_delivery_endpoint_event (endpoint_id, event_id),
    INDEX idx_api_delivery_due (status, next_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remembers which API object each local row was sent as, so cron/argo_books_sync.php
-- can tell a row it has never sent from one that has merely changed. Without it the
-- sync could only ever create, and a corrected amount would arrive as a second entry
-- beside the wrong one rather than replacing it.
--
-- content_hash is the payload as it was last accepted. An unchanged row is skipped
-- without a request at all, which is what keeps a daily run over years of history down
-- to the few rows that actually moved.
CREATE TABLE IF NOT EXISTS argo_books_sync_map (
    id INT PRIMARY KEY AUTO_INCREMENT,
    source_type VARCHAR(40) NOT NULL COMMENT 'category, customer, supplier, revenue, expense, refund',
    source_key VARCHAR(191) NOT NULL COMMENT 'Stable local identity, e.g. payment:1234 or email:someone@example.com',
    api_object_id VARCHAR(64) NOT NULL COMMENT 'The cus_/rev_/exp_ id the API returned',
    content_hash CHAR(64) DEFAULT NULL COMMENT 'sha256 of the payload last accepted, so unchanged rows cost no request',
    status ENUM('sent', 'rejected') NOT NULL DEFAULT 'sent' COMMENT 'rejected means the owner declined it in the app. Without this third state a refusal is indistinguishable from never having sent it, so the row would either be posted again or vanish silently',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_abs_source (source_type, source_key),
    INDEX idx_abs_api_object (api_object_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    steam_id VARCHAR(64) NOT NULL COMMENT 'Steam ID, or for the website copy the SHA-256 of its secret key.',
    status ENUM('checked','paying','paid','drawing','drawn','animating','ready','delivered','failed','expired') NOT NULL DEFAULT 'checked',
    species VARCHAR(20) NOT NULL,
    short_name VARCHAR(80) NOT NULL,
    description TEXT NOT NULL,
    photo_file CHAR(64) DEFAULT NULL COMMENT 'Random name of the photo under storage/pixeltwin.',
    tries_left TINYINT NOT NULL DEFAULT 0,
    tries_used TINYINT NOT NULL DEFAULT 0,
    currency CHAR(3) DEFAULT NULL,
    amount_cents INT DEFAULT NULL,
    steam_transid VARCHAR(32) DEFAULT NULL,
    steam_order_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Fresh per InitTxn, because Steam rejects a reused orderid.',
    stripe_session_id VARCHAR(255) DEFAULT NULL COMMENT 'Stripe Checkout Session of a website purchase.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email of a website purchase, for getting photo pets back.',
    paid_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL COMMENT 'When Stripe fully refunded a website purchase.',
    character_id VARCHAR(64) DEFAULT NULL,
    note VARCHAR(200) DEFAULT NULL,
    error_code VARCHAR(40) DEFAULT NULL,
    last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pto_env_steam (environment, steam_id),
    INDEX idx_pto_env_email (environment, email),
    UNIQUE KEY uq_pto_steam_order (steam_order_id),
    INDEX idx_pto_status_used (status, last_used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_jobs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    order_id BIGINT NOT NULL,
    kind VARCHAR(20) NOT NULL COMMENT 'character, or the name of an animation clip.',
    depends_on VARCHAR(20) DEFAULT NULL,
    pixellab_job_id VARCHAR(64) DEFAULT NULL,
    character_id VARCHAR(64) DEFAULT NULL,
    status ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
    attempts TINYINT NOT NULL DEFAULT 0,
    frames TINYINT DEFAULT NULL,
    error VARCHAR(400) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ptj_status (status),
    INDEX idx_ptj_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_credits (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    steam_id VARCHAR(64) NOT NULL COMMENT 'The website player who can spend it: the SHA-256 of their key.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email the pack was paid with, for moving it to another computer. NULL for a gift.',
    pack_order_id BIGINT DEFAULT NULL COMMENT 'The order whose payment bought the pack, or NULL for a gift.',
    gift_id BIGINT DEFAULT NULL COMMENT 'The gift the pet came from, or NULL for a pack.',
    slot TINYINT NOT NULL COMMENT 'Which pet of the pack or gift this is, so recording it twice adds none.',
    used_by_order_id BIGINT DEFAULT NULL COMMENT 'The order it paid for.',
    used_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL COMMENT 'When a full refund of the pack cancelled it unused.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ptcr_pack_slot (pack_order_id, slot),
    UNIQUE KEY uq_ptcr_gift_slot (gift_id, slot),
    UNIQUE KEY uq_ptcr_used_by (used_by_order_id),
    INDEX idx_ptcr_env_steam (environment, steam_id),
    INDEX idx_ptcr_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_gifts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    status ENUM('open','paid','expired') NOT NULL DEFAULT 'open',
    pets TINYINT NOT NULL COMMENT 'How many photo pets the gift gives: 1 or 3.',
    stripe_session_id VARCHAR(255) DEFAULT NULL,
    code CHAR(12) DEFAULT NULL COMMENT 'The gift code without its dashes, made when the payment is recorded.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email of the buyer, who is sent the code.',
    currency CHAR(3) DEFAULT NULL,
    amount_cents INT DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    email_sent_at DATETIME DEFAULT NULL,
    redeemed_by VARCHAR(64) DEFAULT NULL COMMENT 'The website player who holds the gift now: the SHA-256 of their key.',
    redeemed_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ptg_code (code),
    UNIQUE KEY uq_ptg_session (stripe_session_id),
    INDEX idx_ptg_env_status (environment, status),
    INDEX idx_ptg_env_paid (environment, paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_checks (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    reason VARCHAR(30) DEFAULT NULL COMMENT 'Why the photo was rejected. NULL means it passed.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ptc_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_checkouts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    session_id VARCHAR(255) NOT NULL COMMENT 'Stripe Checkout Session id.',
    game VARCHAR(20) NOT NULL,
    install_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the install secret of the copy that opened the checkout.',
    status ENUM('open','paid','expired') NOT NULL DEFAULT 'open',
    buy_token CHAR(32) DEFAULT NULL COMMENT 'Names the checkout in a buy link that is opened on the website before Stripe.',
    stripe_url TEXT DEFAULT NULL COMMENT 'Stripe Checkout page the buy link leads on to.',
    affiliate_id INT DEFAULT NULL COMMENT 'The slowsunday_affiliates row whose link brought the buyer.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssc_session (session_id),
    UNIQUE KEY uq_ssc_buy_token (buy_token),
    INDEX idx_ssc_env_install (environment, install_hash, game, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE slowsunday_checkouts ADD buy_token CHAR(32) NULL COMMENT 'Names the checkout in a buy link that is opened on the website before Stripe.' AFTER status, ADD stripe_url TEXT NULL COMMENT 'Stripe Checkout page the buy link leads on to.' AFTER buy_token, ADD affiliate_id INT NULL COMMENT 'The slowsunday_affiliates row whose link brought the buyer.' AFTER stripe_url, ADD UNIQUE KEY uq_ssc_buy_token (buy_token);

CREATE TABLE IF NOT EXISTS slowsunday_purchases (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    session_id VARCHAR(255) NOT NULL,
    payment_intent VARCHAR(255) DEFAULT NULL,
    amount_minor INT NOT NULL COMMENT 'What the buyer paid, in the smallest unit of currency, as Stripe gives it.',
    currency CHAR(3) NOT NULL,
    status ENUM('paid','refunded') NOT NULL DEFAULT 'paid',
    kind ENUM('sale','free') NOT NULL DEFAULT 'sale',
    note VARCHAR(255) DEFAULT NULL,
    receipt_sent_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssp_session_game (session_id, game) COMMENT 'One purchase per game per Checkout Session; a Maximus Bundle session holds one of each of its games.',
    INDEX idx_ssp_env_email (environment, email),
    INDEX idx_ssp_env_intent (environment, payment_intent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE slowsunday_purchases ADD COLUMN kind ENUM('sale','free') NOT NULL DEFAULT 'sale' AFTER status;
-- ALTER TABLE slowsunday_purchases ADD COLUMN note VARCHAR(255) DEFAULT NULL AFTER kind;
-- ALTER TABLE slowsunday_purchases DROP INDEX uq_ssp_session, ADD UNIQUE KEY uq_ssp_session_game (session_id, game) COMMENT 'One purchase per game per Checkout Session; a Maximus Bundle session holds one of each of its games.';

CREATE TABLE IF NOT EXISTS slowsunday_unlocks (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    purchase_id BIGINT NOT NULL,
    install_hash CHAR(64) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssu_purchase_install (purchase_id, install_hash),
    INDEX idx_ssu_env_install (environment, install_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_restore_codes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    email VARCHAR(255) NOT NULL,
    scope VARCHAR(20) NOT NULL DEFAULT 'games' COMMENT 'games for the store, pixeltwin for photo pets.',
    code_hash CHAR(64) NOT NULL,
    tries TINYINT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssr_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS slowsunday_visitor_salts (
    day DATE PRIMARY KEY,
    salt CHAR(64) NOT NULL COMMENT 'Mixed into the day''s visitor hashes, and deleted the next day so a hash cannot be traced back to an address.'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_visits (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    visitor CHAR(64) NOT NULL COMMENT 'Hash of the address and browser with the day''s salt, so it changes every day.',
    page VARCHAR(80) NOT NULL,
    source VARCHAR(40) NOT NULL COMMENT 'The ?from= tag, the site that sent the visit, direct, or internal for a click between pages.',
    device ENUM('phone','tablet','computer') NOT NULL,
    country CHAR(2) DEFAULT NULL COMMENT 'Looked up on the landing only.',
    landing TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 on the visitor''s first page of the day.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssv_env_visitor (environment, visitor),
    INDEX idx_ssv_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_downloads (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    os ENUM('windows','mac','linux') NOT NULL,
    visitor CHAR(64) NOT NULL,
    source VARCHAR(40) NOT NULL COMMENT 'From the visitor''s landing that day when there is one.',
    device ENUM('phone','tablet','computer') NOT NULL,
    country CHAR(2) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssd_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_players (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    install_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the install secret, as in slowsunday_checkouts.',
    first_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (environment, game, install_hash),
    INDEX idx_sspl_env_first (environment, first_seen),
    INDEX idx_sspl_env_last (environment, last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_play_days (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    channel VARCHAR(20) NOT NULL COMMENT 'website, itch, steam or steam_demo, as the day''s last report gave it.',
    player CHAR(64) NOT NULL COMMENT 'SHA-256 of a random key the copy keeps for play stats alone, never the store''s install id.',
    day DATE NOT NULL,
    seconds INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Seconds the game ran that day.',
    focused INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of those, the seconds its window had focus.',
    sessions SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Times the game started that day.',
    version VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'The game version in the day''s last report.',
    PRIMARY KEY (environment, game, player, day),
    INDEX idx_sspd_env_day (environment, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_play_milestones (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    channel VARCHAR(20) NOT NULL COMMENT 'Where the copy came from when it first reported the milestone.',
    player CHAR(64) NOT NULL COMMENT 'As in slowsunday_play_days.',
    milestone VARCHAR(60) NOT NULL COMMENT 'ach:<id>, stage:NN-<slug>, trial_end, demo_end or bought.',
    reached_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the server first heard of it.',
    PRIMARY KEY (environment, game, player, milestone),
    INDEX idx_sspm_env_game_milestone (environment, game, milestone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_scores (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    board VARCHAR(64) NOT NULL COMMENT '<province>:<endless|decimatio>:<easy|medium|hard> or daily:<YYYY-MM-DD>.',
    player CHAR(64) NOT NULL COMMENT 'SHA-256 of a random key the copy keeps for leaderboards alone.',
    name VARCHAR(16) NOT NULL COMMENT 'The name shown on the board, as the player last sent it.',
    score INT UNSIGNED NOT NULL COMMENT 'The player''s best score on the board.',
    kills INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of the run that made the best score.',
    seconds INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of the run that made the best score.',
    vows VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Comma separated vow ids of the run that made the best score.',
    channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'website, itch, steam or steam_demo, as the best run gave it.',
    version VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'The game version of the best run.',
    hidden TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set from the admin page to leave a row off the board and out of ranks.',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ssscore_player (environment, game, board, player),
    INDEX idx_ssscore_board (environment, game, board, hidden, score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creators (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    name VARCHAR(120) NOT NULL,
    email VARCHAR(255) NOT NULL,
    channel_url VARCHAR(255) DEFAULT NULL,
    game VARCHAR(20) NOT NULL,
    audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Who the creator is, which picks the first email: a gaming or Roman history channel, a study streamer, a productivity writer or a classics teacher.',
    note TEXT DEFAULT NULL,
    status ENUM('new','drafted','sent','followed_up','replied','not_interested','bounced','unsubscribed') NOT NULL DEFAULT 'new',
    draft_subject VARCHAR(255) DEFAULT NULL,
    draft_body TEXT DEFAULT NULL,
    followup_subject VARCHAR(255) DEFAULT NULL,
    followup_body TEXT DEFAULT NULL,
    message_id VARCHAR(255) DEFAULT NULL,
    purchase_id BIGINT DEFAULT NULL,
    unsubscribe_token CHAR(64) NOT NULL,
    sent_at DATETIME DEFAULT NULL,
    followed_up_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ssc_env_email (environment, email),
    UNIQUE KEY uniq_ssc_token (unsubscribe_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creator_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    creator_id INT NOT NULL,
    action VARCHAR(40) NOT NULL,
    details TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sscl_env_creator (environment, creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creator_candidates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    channel_id VARCHAR(40) NOT NULL,
    title VARCHAR(255) NOT NULL,
    handle VARCHAR(100) DEFAULT NULL,
    subscribers INT NOT NULL,
    game VARCHAR(20) NOT NULL,
    audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Which kind of search found the channel: a gaming one, a Roman history one or a study stream.',
    video_id VARCHAR(20) NOT NULL,
    video_title VARCHAR(255) NOT NULL,
    video_published_at DATETIME DEFAULT NULL,
    email VARCHAR(255) DEFAULT NULL,
    status ENUM('new','hidden','added') NOT NULL DEFAULT 'new',
    creator_id INT DEFAULT NULL,
    found_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_sscc_env_channel (environment, channel_id),
    INDEX idx_sscc_env_status (environment, status, game)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE slowsunday_creators ADD COLUMN audience ENUM('games','history') NOT NULL DEFAULT 'games' AFTER game;
-- ALTER TABLE slowsunday_creator_candidates ADD COLUMN audience ENUM('games','history') NOT NULL DEFAULT 'games' AFTER game;
-- ALTER TABLE slowsunday_creators MODIFY COLUMN audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Who the creator is, which picks the first email: a gaming or Roman history channel, a study streamer, a productivity writer or a classics teacher.';
-- ALTER TABLE slowsunday_creator_candidates MODIFY COLUMN audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Which kind of search found the channel: a gaming one, a Roman history one or a study stream.';

-- Codes a creator gives their viewers. Each is a free copy with no email, so only the code unlocks it, and the computers it unlocked are its slowsunday_unlocks rows.
CREATE TABLE IF NOT EXISTS slowsunday_giveaway_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    code CHAR(12) NOT NULL COMMENT 'The code in capitals without its dashes.',
    game VARCHAR(20) NOT NULL,
    creator_id INT NOT NULL COMMENT 'Kept when the creator is deleted, since their viewers may already hold the code.',
    purchase_id BIGINT NOT NULL COMMENT 'The free copy in slowsunday_purchases that the code unlocks.',
    max_installs SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'How many computers the code unlocks: 3 for a viewer giveaway, 30 for a classroom.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssgc_env_code (environment, code),
    INDEX idx_ssgc_env_creator (environment, creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- For existing installs:
-- ALTER TABLE slowsunday_giveaway_codes ADD COLUMN max_installs SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'How many computers the code unlocks: 3 for a viewer giveaway, 30 for a classroom.' AFTER purchase_id;

-- People who asked to hear when a new game comes out, by double opt-in. Unsubscribing also adds the address to email_suppressions as slowsunday_news.
CREATE TABLE IF NOT EXISTS slowsunday_subscribers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    source VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'The signup form''s from tag, or empty.',
    status ENUM('pending','confirmed','unsubscribed') NOT NULL DEFAULT 'pending' COMMENT 'Only confirmed addresses gave express consent and may be sent news.',
    confirm_token CHAR(64) NOT NULL,
    unsubscribe_token CHAR(64) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME DEFAULT NULL,
    unsubscribed_at DATETIME DEFAULT NULL,
    UNIQUE KEY uniq_sss_env_email (environment, email),
    UNIQUE KEY uniq_sss_confirm (confirm_token),
    UNIQUE KEY uniq_sss_unsubscribe (unsubscribe_token),
    INDEX idx_sss_env_status (environment, status, confirmed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shopify app (read-me/Shopify-app.md). The server keeps order totals, tax lines and the destination region, never customer names or addresses.
CREATE TABLE IF NOT EXISTS shopify_shops (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_domain VARCHAR(255) NOT NULL COMMENT 'The store''s myshopify.com address, such as maple.myshopify.com.',
    shop_gid VARCHAR(64) DEFAULT NULL,
    shop_name VARCHAR(255) DEFAULT NULL,
    currency CHAR(3) DEFAULT NULL COMMENT 'The shop''s own currency; every amount for the shop is in it.',
    iana_timezone VARCHAR(64) DEFAULT NULL COMMENT 'Shop.ianaTimezone, which decides the day and month an order belongs to.',
    country CHAR(2) DEFAULT NULL,
    partner_development TINYINT(1) NULL COMMENT 'Shop.plan.partnerDevelopment: 1 for a Partner development store, which never pays for a plan; NULL until it is read.',
    access_token_enc TEXT NULL COMMENT 'portal_encrypt() of the expiring offline access token.',
    access_expires_at DATETIME NULL,
    refresh_token_enc TEXT NULL COMMENT 'portal_encrypt() of the refresh token.',
    refresh_expires_at DATETIME NULL,
    token_exchanged_at DATETIME NULL COMMENT 'When a session token last exchanged for this shop''s tokens; an app/uninstalled triggered before it belongs to an earlier install.',
    scopes VARCHAR(255) DEFAULT NULL,
    plan_handle VARCHAR(40) NOT NULL DEFAULT 'free' COMMENT 'free, premium or premium-payroll, as the Partner API last reported it.',
    plan_checked_at DATETIME DEFAULT NULL,
    plan_cycle_end_at DATETIME DEFAULT NULL,
    trial_ends_at DATETIME DEFAULT NULL,
    cancel_at_cycle_end TINYINT(1) NOT NULL DEFAULT 0,
    subscription_id VARCHAR(50) NULL COMMENT 'The premium_subscriptions.subscription_id this shop''s paid plan owns.',
    import_from DATE NULL COMMENT 'The first day the merchant chose to bring into the books.',
    indexed_from DATE NULL COMMENT 'The first day the order index covers.',
    bulk_operation_id VARCHAR(100) NULL,
    bulk_status VARCHAR(20) NULL,
    bulk_from DATE NULL COMMENT 'The first day the running backfill reads; indexed_from moves to it once the backfill is done.',
    bulk_started_at DATETIME NULL,
    bulk_failures INT NOT NULL DEFAULT 0 COMMENT 'Failed downloads or reads of the backfill''s results; the backfill is given up after 5.',
    bulk_retries INT NOT NULL DEFAULT 0 COMMENT 'Times a failed backfill was started again for the same days; it is not started again after 3.',
    bulk_cursor VARCHAR(1024) NULL COMMENT 'The page a backfill read a page at a time carries on from, when Shopify refuses a bulk read.',
    payouts_checked_at DATETIME NULL,
    setup_dismissed TINYINT(1) NOT NULL DEFAULT 0,
    installed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    uninstalled_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssh_domain_env (shop_domain, environment),
    INDEX idx_ssh_env_uninstalled (environment, uninstalled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_connections (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the connection token the desktop holds.',
    owner_identity_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the desktop''s raw X-Device-Id, as authenticate_device_request() returns it.',
    company_uid VARCHAR(64) NOT NULL,
    company_label VARCHAR(255) NOT NULL DEFAULT '',
    device_id VARCHAR(255) NOT NULL COMMENT 'The desktop''s raw X-Device-Id, the value premium_subscription_keys.device_id holds.',
    app_version VARCHAR(20) DEFAULT NULL,
    last_seen_at DATETIME DEFAULT NULL,
    ended_at DATETIME NULL,
    ended_reason ENUM('replaced','disconnected','uninstalled') NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssc_token (token_hash),
    INDEX idx_ssc_shop_ended (shop_id, ended_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_pairing_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    code CHAR(6) NOT NULL COMMENT 'Without its dash, from 23456789ABCDEFGHJKMNPQRSTVWXYZ.',
    expires_at DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    connection_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sspc_code_env (code, environment),
    INDEX idx_sspc_shop (shop_id),
    INDEX idx_sspc_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_gid VARCHAR(64) NOT NULL,
    name VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'The order name, such as #1001.',
    processed_at DATETIME NOT NULL COMMENT 'UTC.',
    processed_on DATE NOT NULL COMMENT 'The day in the shop''s time zone.',
    financial_status VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'Shopify''s displayFinancialStatus.',
    counts TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when the order counts toward totals and is offered to the desktop.',
    test TINYINT(1) NOT NULL DEFAULT 0,
    cancelled_at DATETIME NULL,
    currency CHAR(3) NOT NULL,
    subtotal BIGINT NOT NULL DEFAULT 0 COMMENT 'Every amount is in minor units of the shop''s currency.',
    discounts BIGINT NOT NULL DEFAULT 0,
    shipping BIGINT NOT NULL DEFAULT 0,
    tax BIGINT NOT NULL DEFAULT 0,
    total BIGINT NOT NULL DEFAULT 0,
    refunded BIGINT NOT NULL DEFAULT 0,
    fees BIGINT NULL DEFAULT 0 COMMENT 'Shopify Payments fees on the order''s transactions; NULL when a fee is in another currency.',
    fee_tax BIGINT NULL DEFAULT 0,
    country CHAR(2) NULL COMMENT 'Where the sale was supplied; cleared by customers/redact.',
    region VARCHAR(10) NULL,
    tax_charged TINYINT(1) NOT NULL DEFAULT 0,
    shopify_updated_at DATETIME NOT NULL COMMENT 'The order''s updatedAt, so an older copy never replaces a newer one.',
    import_status ENUM('pending','imported','unreadable') NOT NULL DEFAULT 'pending' COMMENT 'unreadable: Shopify returned nothing for the order when the desktop asked, until the next copy of the order from Shopify makes it pending again.',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sso_shop_order (shop_id, order_gid),
    INDEX idx_sso_shop_processed (shop_id, processed_on),
    INDEX idx_sso_shop_import (shop_id, import_status, processed_on),
    INDEX idx_sso_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_order_taxes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_id BIGINT NOT NULL COMMENT 'shopify_orders.id.',
    title VARCHAR(100) NOT NULL COMMENT 'Shopify''s tax name, such as HST.',
    rate_percent DECIMAL(7,4) NOT NULL DEFAULT 0,
    amount BIGINT NOT NULL DEFAULT 0,
    INDEX idx_ssot_order (order_id),
    INDEX idx_ssot_shop (shop_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_refunds (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    refund_gid VARCHAR(64) NOT NULL,
    order_id BIGINT NOT NULL COMMENT 'shopify_orders.id.',
    created_on DATE NOT NULL COMMENT 'The day in the shop''s time zone.',
    amount BIGINT NOT NULL DEFAULT 0,
    tax BIGINT NULL DEFAULT NULL COMMENT 'NULL until the refund''s tax is read.',
    currency CHAR(3) NOT NULL,
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssr_shop_refund (shop_id, refund_gid),
    INDEX idx_ssr_order (order_id),
    INDEX idx_ssr_shop_import (shop_id, import_status),
    INDEX idx_ssr_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_payouts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    payout_gid VARCHAR(64) NOT NULL,
    legacy_id BIGINT NULL,
    issued_at DATETIME NULL COMMENT 'UTC.',
    issued_on DATE NULL COMMENT 'The day in the shop''s time zone.',
    status VARCHAR(20) NOT NULL COMMENT 'scheduled, paid, failed or canceled.',
    net BIGINT NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL,
    order_count INT NOT NULL DEFAULT 0,
    matched_in_books TINYINT(1) NOT NULL DEFAULT 0,
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssp_shop_payout (shop_id, payout_gid),
    INDEX idx_ssp_shop_issued (shop_id, issued_on),
    INDEX idx_ssp_shop_import (shop_id, import_status),
    INDEX idx_ssp_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_import_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    connection_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'sib_ and 24 hex characters, the id the desktop sees.',
    idempotency_key VARCHAR(64) NOT NULL,
    status ENUM('completed','reverted') NOT NULL DEFAULT 'completed',
    object_counts JSON NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssib_public (public_id),
    UNIQUE KEY uq_ssib_idempotency (connection_id, idempotency_key),
    INDEX idx_ssib_shop (shop_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_refresh_queue (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    gid VARCHAR(100) NOT NULL COMMENT 'The order to read again from Shopify.',
    queued_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    attempts INT NOT NULL DEFAULT 0,
    claim_token CHAR(32) NULL COMMENT 'The drain reading the order now; cleared when the order is queued again meanwhile.',
    claimed_at DATETIME NULL COMMENT 'When a drain took the row; a claim older than 10 minutes is abandoned and taken over.',
    from_backfill TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when only the backfill queued the order, so changes from webhooks are read first.',
    UNIQUE KEY uq_ssrq_shop_gid (shop_id, gid),
    INDEX idx_ssrq_env_queued (environment, queued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_redacted_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_gid VARCHAR(64) NOT NULL COMMENT 'An order customers/redact named, whose place is never stored, even if it is first read later.',
    redacted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssro_shop_order (shop_id, order_gid, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_webhook_seen (
    webhook_id VARCHAR(100) NOT NULL COMMENT 'X-Shopify-Webhook-Id, which Shopify keeps on every retry.',
    environment ENUM('production','sandbox') NOT NULL,
    topic VARCHAR(60) NOT NULL,
    shop_domain VARCHAR(255) NOT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (webhook_id, environment),
    INDEX idx_ssws_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_data_access_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL COMMENT 'Kept after shop/redact, since the row holds no customer data.',
    source ENUM('order_sync','desktop_import') NOT NULL COMMENT 'order_sync read an order''s address region; desktop_import read names and regions for the paired desktop.',
    order_count INT NOT NULL,
    accessed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssdal_env_accessed (environment, accessed_at),
    INDEX idx_ssdal_shop (shop_id, accessed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_books_summaries (
    shop_id INT NOT NULL,
    environment ENUM('production','sandbox') NOT NULL,
    summary JSON NOT NULL COMMENT 'The latest books summary the paired desktop sent.',
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (shop_id, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Salla app (read-me/Salla-app.md). The server keeps each order's id, date, status and total, never customer names or addresses, which it reads from Salla only while the desktop syncs.
CREATE TABLE IF NOT EXISTS salla_stores (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    merchant_id BIGINT NOT NULL COMMENT 'Salla''s store id, sent as merchant in every event.',
    store_name VARCHAR(255) DEFAULT NULL,
    store_domain VARCHAR(255) DEFAULT NULL,
    email VARCHAR(255) DEFAULT NULL COMMENT 'The store''s email from /store/info, where the pairing code goes.',
    access_token_enc TEXT NULL COMMENT 'portal_encrypt() of the access token from app.store.authorize or the last refresh.',
    access_expires_at DATETIME NULL COMMENT 'UTC.',
    refresh_token_enc TEXT NULL COMMENT 'portal_encrypt() of the single-use refresh token.',
    refresh_expires_at DATETIME NULL COMMENT 'UTC.',
    scopes VARCHAR(500) DEFAULT NULL,
    import_from DATE NOT NULL COMMENT 'The first day of orders offered to the desktop: the first of the month the app was installed.',
    backfill_done TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 once the orders from before the install are indexed; webhooks index the rest.',
    backfill_page INT NOT NULL DEFAULT 0,
    backfill_started_at DATETIME NULL COMMENT 'Salla caches a run of order pages for 15 minutes, so a backfill older than that starts again.',
    installed_at DATETIME DEFAULT NULL,
    uninstalled_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sls_merchant_env (merchant_id, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_connections (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    store_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the connection token the desktop holds.',
    owner_identity_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the desktop''s raw X-Device-Id, as authenticate_device_request() returns it.',
    company_uid VARCHAR(64) NOT NULL,
    company_label VARCHAR(255) NOT NULL DEFAULT '',
    device_id VARCHAR(255) NOT NULL,
    app_version VARCHAR(20) DEFAULT NULL,
    last_seen_at DATETIME DEFAULT NULL,
    ended_at DATETIME NULL,
    ended_reason ENUM('replaced','disconnected','uninstalled') NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slc_token (token_hash),
    INDEX idx_slc_store_ended (store_id, ended_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_pairing_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    store_id INT NOT NULL,
    code CHAR(6) NOT NULL COMMENT 'Without its dash, from 23456789ABCDEFGHJKMNPQRSTVWXYZ.',
    expires_at DATETIME NOT NULL COMMENT 'UTC, 72 hours after the code is emailed.',
    claimed_at DATETIME NULL,
    connection_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slpc_code_env (code, environment),
    INDEX idx_slpc_store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    store_id INT NOT NULL,
    order_id VARCHAR(32) NOT NULL COMMENT 'Salla''s order id.',
    reference_id VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'The order number the merchant sees.',
    order_date DATETIME NOT NULL COMMENT 'In Saudi time, as the store keeps it.',
    status_slug VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'Salla''s own status behind any custom one.',
    counts TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 once the order is completed, when Salla issues its ZATCA invoice, and it is offered to the desktop.',
    total BIGINT NOT NULL DEFAULT 0 COMMENT 'Halalas.',
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slo_order (environment, store_id, order_id),
    INDEX idx_slo_store_pending (store_id, environment, counts, import_status),
    INDEX idx_slo_store_batch (store_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_refunds (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    store_id INT NOT NULL,
    refund_key VARCHAR(64) NOT NULL COMMENT 'The order id and the total refunded once this refund was made, so a repeated order.refunded adds nothing.',
    order_id VARCHAR(32) NOT NULL,
    reference_id VARCHAR(40) NOT NULL DEFAULT '',
    amount BIGINT NOT NULL COMMENT 'Halalas refunded by this refund alone.',
    refunded_at DATETIME NOT NULL COMMENT 'UTC.',
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slr_key (environment, store_id, refund_key),
    INDEX idx_slr_store_pending (store_id, environment, import_status),
    INDEX idx_slr_store_batch (store_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_import_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    store_id INT NOT NULL,
    connection_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'slb_ and 24 hex characters, the id the desktop sees.',
    idempotency_key VARCHAR(64) NOT NULL,
    status ENUM('completed','reverted') NOT NULL DEFAULT 'completed',
    object_counts JSON NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slib_public (public_id),
    UNIQUE KEY uq_slib_idempotency (connection_id, idempotency_key),
    INDEX idx_slib_store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salla_webhook_events (
    environment ENUM('production','sandbox') NOT NULL,
    event_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the raw body, which Salla sends unchanged on each retry.',
    event VARCHAR(60) NOT NULL,
    merchant_id BIGINT NOT NULL,
    received_at DATETIME NOT NULL,
    PRIMARY KEY (environment, event_hash),
    INDEX idx_slwe_received (environment, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_itch_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    download_key VARCHAR(128) NOT NULL COMMENT 'An itch.io download key, from a bundle or a purchase there, that has unlocked a game once.',
    game VARCHAR(20) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased. The free copy in slowsunday_purchases is on this email.',
    redeemed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssik_env_key (environment, download_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Creators in the affiliate program, who earn a share of the website sales their ?ref= link brings.
CREATE TABLE IF NOT EXISTS slowsunday_affiliates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    code VARCHAR(24) NOT NULL COMMENT 'The ?ref= value in the creator''s link.',
    name VARCHAR(120) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    channel_url VARCHAR(255) DEFAULT NULL,
    pitch TEXT DEFAULT NULL COMMENT 'What the creator wrote when applying.',
    creator_id INT DEFAULT NULL COMMENT 'The slowsunday_creators row, when the creator came from outreach.',
    status ENUM('pending','active','declined') NOT NULL DEFAULT 'pending' COMMENT 'Only an active affiliate''s link earns.',
    paypal_email VARCHAR(255) DEFAULT NULL COMMENT 'Where payouts are sent.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_ssa_env_code (environment, code),
    UNIQUE KEY uq_ssa_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What an affiliate earns on one website sale, at most one per Checkout Session.
CREATE TABLE IF NOT EXISTS slowsunday_commissions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    affiliate_id INT NOT NULL,
    session_id VARCHAR(255) NOT NULL COMMENT 'Stripe Checkout Session id.',
    product VARCHAR(20) NOT NULL COMMENT 'A game id, or maximus for the bundle.',
    amount_cents INT NOT NULL COMMENT 'CAD cents.',
    status ENUM('earned','void','paid') NOT NULL DEFAULT 'earned',
    payout_id INT DEFAULT NULL COMMENT 'The slowsunday_payouts row that paid it.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sscm_env_session (environment, session_id),
    INDEX idx_sscm_env_affiliate (environment, affiliate_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money sent to an affiliate, recorded by hand after it is sent.
CREATE TABLE IF NOT EXISTS slowsunday_payouts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    affiliate_id INT NOT NULL,
    amount_cents INT NOT NULL COMMENT 'CAD cents.',
    paid_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    note VARCHAR(255) DEFAULT NULL,
    INDEX idx_sspo_env_affiliate (environment, affiliate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AppSumo lifetime deals. Each AppSumo license unlocks one Argo Books Premium key; the webhook keeps it in step.
CREATE TABLE IF NOT EXISTS appsumo_licenses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    license_key VARCHAR(64) NOT NULL UNIQUE COMMENT 'AppSumo license UUID',
    subscription_key VARCHAR(50) DEFAULT NULL UNIQUE COMMENT 'Premium key in premium_subscription_keys that this license unlocks. Moves to the new license on an upgrade or downgrade',
    tier TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'AppSumo tier, which sets the monthly scan and import limit (appsumo/appsumo_limits.php)',
    partner_plan_name VARCHAR(200) DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'inactive' COMMENT 'inactive, active or deactivated, as AppSumo reports it',
    replaced_by VARCHAR(64) DEFAULT NULL COMMENT 'License that took over the Premium key on an upgrade or downgrade',
    is_test TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Created by an AppSumo test webhook',
    last_event VARCHAR(20) DEFAULT NULL,
    last_event_created_at BIGINT DEFAULT NULL COMMENT 'created_at in ms of the last applied event; older events are skipped',
    last_event_rank TINYINT DEFAULT NULL COMMENT 'Orders events created in the same ms: purchase 0, activate/upgrade/downgrade/migrate 1, deactivate 2',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appsumo_license_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    license_key VARCHAR(64) NOT NULL,
    event VARCHAR(20) NOT NULL,
    event_created_at BIGINT NOT NULL COMMENT 'created_at in ms, the same on every retry',
    payload JSON NOT NULL,
    received_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_appsumo_event (license_key, event, event_created_at),
    INDEX idx_appsumo_event_license (license_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catch-up bookkeeping (/catch-up-bookkeeping/). One job is one visitor's upload: the transactions read from their files and whether the finished books were paid for.
CREATE TABLE IF NOT EXISTS catchup_jobs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the secret in the link the visitor keeps. The secret itself is never stored.',
    audience ENUM('owner','accountant') NOT NULL DEFAULT 'owner' COMMENT 'Which page the job started on, which sets the price.',
    status ENUM('uploading','building','ready') NOT NULL DEFAULT 'uploading',
    business TEXT DEFAULT NULL COMMENT 'What the visitor said the business does, encrypted with portal_encrypt().',
    books MEDIUMTEXT DEFAULT NULL COMMENT 'The finished books as compressed JSON, encrypted with portal_encrypt().',
    line_count INT NOT NULL DEFAULT 0,
    currency CHAR(3) DEFAULT NULL,
    chosen_currency CHAR(3) DEFAULT NULL COMMENT 'The currency the owner picked on the books page, for files that print none.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Where the link to the books was sent, from the visitor or from Stripe.',
    ip_hash CHAR(64) NOT NULL,
    source_code VARCHAR(64) DEFAULT NULL COMMENT 'Referral code the visitor arrived with.',
    stripe_session_id VARCHAR(255) DEFAULT NULL COMMENT 'The payment page opened for the job, or once paid the one that paid for it.',
    stripe_payment_intent VARCHAR(255) DEFAULT NULL COMMENT 'The payment that unlocked the books. Only its refund locks them again.',
    amount_cents INT DEFAULT NULL,
    paid_currency CHAR(3) DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL COMMENT 'When the job and everything read from its files is deleted.',
    UNIQUE KEY uq_cuj_token (token_hash),
    INDEX idx_cuj_env_created (environment, created_at),
    INDEX idx_cuj_env_expires (environment, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per file of a catch-up bookkeeping job. The uploaded file itself is deleted as soon as it is read.
CREATE TABLE IF NOT EXISTS catchup_files (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    job_id BIGINT NOT NULL,
    name VARCHAR(200) NOT NULL,
    bytes INT NOT NULL,
    content_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the file, so the same file is not read twice in one job.',
    kind ENUM('statement','receipt','sheet','other') NOT NULL,
    status ENUM('done','failed','skipped') NOT NULL,
    line_count INT NOT NULL DEFAULT 0,
    check_status VARCHAR(20) DEFAULT NULL COMMENT 'balanced, off or unchecked: whether a statement adds up to the balances it prints.',
    message VARCHAR(255) DEFAULT NULL,
    detail MEDIUMTEXT DEFAULT NULL COMMENT 'What was read from the file as compressed JSON, encrypted with portal_encrypt().',
    paid_for TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set when a payment covers this file. A paid file cannot be removed, and only files for the same accounts can join it.',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cuf_job_hash (job_id, content_hash),
    CONSTRAINT fk_cuf_job FOREIGN KEY (job_id) REFERENCES catchup_jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Partner kit: organisations such as chambers and associations whose members get an Argo Books offer
-- ============================================================

-- A partner organisation and its member offer, published at argorobots.com/partners/<slug>/.
CREATE TABLE IF NOT EXISTS partners (
    id INT PRIMARY KEY AUTO_INCREMENT,
    slug VARCHAR(40) NOT NULL COMMENT 'The partner page address, argorobots.com/partners/<slug>/',
    name VARCHAR(150) NOT NULL,
    badge_text VARCHAR(6) NOT NULL DEFAULT '' COMMENT 'The letters in the badge that stands in for a logo, such as PBA',
    badge_color VARCHAR(20) NOT NULL DEFAULT 'emerald' COMMENT 'A key from partner_badge_colors()',
    source_code VARCHAR(100) NOT NULL COMMENT 'The ?source= code of the partner''s tracking link, also a referral_links row',
    offer ENUM('free_year','code') NOT NULL DEFAULT 'free_year' COMMENT 'free_year: members claim a Premium key; code: members use a checkout code',
    discount_id INT DEFAULT NULL COMMENT 'The checkout_discounts row a code offer uses',
    status ENUM('draft','live','ended') NOT NULL DEFAULT 'draft' COMMENT 'Only a live partner''s page and claim form are open',
    offer_months TINYINT UNSIGNED NOT NULL DEFAULT 12 COMMENT 'Months of Premium in each member key',
    plan_tier ENUM('premium','premium_payroll') NOT NULL DEFAULT 'premium' COMMENT 'The plan a member key gives',
    check_list TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'A claim passes when its email or membership number is on the member list',
    check_number TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The claim form asks for a membership number',
    check_domain TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'A claim passes when its email is at one of email_domains',
    email_domains VARCHAR(500) DEFAULT NULL COMMENT 'Comma-separated domains for the email domain check, such as prairiebookkeepers.ca',
    number_label VARCHAR(60) NOT NULL DEFAULT 'Membership number',
    number_example VARCHAR(40) DEFAULT NULL COMMENT 'A sample number for the claim form placeholder, such as PBA-04127',
    report_name VARCHAR(100) DEFAULT NULL COMMENT 'Who gets the monthly report',
    report_email VARCHAR(255) DEFAULT NULL,
    report_enabled TINYINT(1) NOT NULL DEFAULT 1,
    launched_at DATETIME DEFAULT NULL COMMENT 'When the page went live; the dashboard counts from here',
    ended_at DATETIME DEFAULT NULL COMMENT 'When the partnership ended; the member list is deleted within 30 days of it',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_partner_slug (slug, environment),
    UNIQUE KEY uq_partner_source (source_code, environment),
    INDEX idx_partner_status (environment, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Argo accounts that may open a partner's dashboard.
CREATE TABLE IF NOT EXISTS partner_users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT NOT NULL,
    user_id INT NOT NULL COMMENT 'community_users.id',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_partner_user (partner_id, user_id),
    INDEX idx_partner_users_user (user_id),
    CONSTRAINT fk_pu_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A partner's member list: membership numbers and emails only, encrypted, with keyed hashes to match claims against.
CREATE TABLE IF NOT EXISTS partner_members (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT NOT NULL,
    number_hash CHAR(64) DEFAULT NULL COMMENT 'partner_member_hash() of the normalised membership number',
    email_hash CHAR(64) DEFAULT NULL COMMENT 'partner_member_hash() of the lower-cased email',
    number_enc TEXT DEFAULT NULL COMMENT 'portal_encrypt() of the membership number, for the partner''s own download',
    email_enc TEXT DEFAULT NULL COMMENT 'portal_encrypt() of the email',
    upload_id INT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pm_number (partner_id, number_hash),
    INDEX idx_pm_email (partner_id, email_hash),
    CONSTRAINT fk_pm_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each member list a partner saved, for "uploaded 3 May 2027 by Dana Whitfield".
CREATE TABLE IF NOT EXISTS partner_member_uploads (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    uploaded_by VARCHAR(100) DEFAULT NULL COMMENT 'The name shown as who uploaded it',
    file_name VARCHAR(255) DEFAULT NULL,
    mode ENUM('replace','add') NOT NULL,
    rows_read INT NOT NULL DEFAULT 0,
    rows_ready INT NOT NULL DEFAULT 0,
    rows_skipped INT NOT NULL DEFAULT 0,
    members_after INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pmu_partner (partner_id, created_at),
    CONSTRAINT fk_pmu_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A member's claim of the free year: a key sent to their practice email, or for a member who already pays, their next 12 months free.
CREATE TABLE IF NOT EXISTS partner_claims (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Where the key went; never shown to the partner',
    email_hash CHAR(64) NOT NULL COMMENT 'partner_member_hash() of email',
    list_email_hash CHAR(64) DEFAULT NULL COMMENT 'The email on the member list row the claim matched, when it differs',
    number_hash CHAR(64) DEFAULT NULL COMMENT 'partner_member_hash() of the membership number, typed or from the matched row',
    number_enc TEXT DEFAULT NULL COMMENT 'portal_encrypt() of the membership number, shown to the partner',
    matched_by ENUM('list_email','list_number','domain','number') NOT NULL,
    subscription_key VARCHAR(50) DEFAULT NULL COMMENT 'The Premium key sent, a premium_subscription_keys row',
    premium_subscription_id VARCHAR(50) DEFAULT NULL COMMENT 'For a member who already pays: the premium_subscriptions.subscription_id whose next 12 months are free',
    free_year_status ENUM('key_sent','credit_applied','credit_pending') NOT NULL DEFAULT 'key_sent',
    free_year_ends_at DATETIME DEFAULT NULL COMMENT 'For a credit, when the free months end',
    sent_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
    last_sent_at DATETIME DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_claim_email (partner_id, email_hash),
    UNIQUE KEY uq_claim_number (partner_id, number_hash),
    INDEX idx_claim_list_email (partner_id, list_email_hash),
    INDEX idx_claim_key (subscription_key),
    INDEX idx_claim_subscription (premium_subscription_id),
    INDEX idx_claim_created (partner_id, created_at),
    CONSTRAINT fk_pc_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each monthly report emailed to a partner, so a month is sent once and the dashboard shows when.
CREATE TABLE IF NOT EXISTS partner_report_sends (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT NOT NULL,
    report_month DATE NOT NULL COMMENT 'First day of the month the report covers',
    sent_to VARCHAR(255) NOT NULL,
    sent_at DATETIME NOT NULL,
    UNIQUE KEY uq_report_month (partner_id, report_month),
    CONSTRAINT fk_prs_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data processing agreements signed online at legal/dpa.php; the signed PDF is rebuilt from this row and matches pdf_sha256.
CREATE TABLE IF NOT EXISTS partner_dpa_signatures (
    id INT PRIMARY KEY AUTO_INCREMENT,
    partner_id INT DEFAULT NULL,
    organisation VARCHAR(150) NOT NULL,
    signer_name VARCHAR(100) NOT NULL,
    signer_role VARCHAR(100) NOT NULL,
    signer_email VARCHAR(255) NOT NULL,
    agreement_version VARCHAR(20) NOT NULL COMMENT 'The agreement''s Last updated date, such as 2027-01-15',
    pdf_sha256 CHAR(64) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    signed_at DATETIME NOT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    INDEX idx_dpa_env_signed (environment, signed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Checkout codes: a partner's member price now, and other code types such as accountants' clients later (checkout_discount_types()).
CREATE TABLE IF NOT EXISTS checkout_discounts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(40) NOT NULL COMMENT 'What the buyer types, in capitals',
    code_type VARCHAR(30) NOT NULL DEFAULT 'partner' COMMENT 'A key from checkout_discount_types()',
    partner_id INT DEFAULT NULL,
    owner_ref VARCHAR(100) DEFAULT NULL COMMENT 'Who owns a code that has no partner, such as an accountant',
    label VARCHAR(150) NOT NULL COMMENT 'Whose offer it is, shown at checkout as "<label> offer applied"',
    free_months TINYINT UNSIGNED NOT NULL DEFAULT 0,
    percent_off DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    percent_off_months TINYINT UNSIGNED DEFAULT NULL COMMENT 'Months from checkout the percent applies, free months included; NULL for as long as they subscribe',
    plans VARCHAR(60) NOT NULL DEFAULT 'premium,premium_payroll' COMMENT 'Comma-separated plans the code works on',
    new_customers_only TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Refused to anyone who has had Premium before',
    active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATETIME DEFAULT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discount_code (code, environment),
    INDEX idx_discount_partner (partner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each trip to Stripe with a code applied; the subscription it became is the buyer's next premium_subscriptions row.
CREATE TABLE IF NOT EXISTS checkout_discount_uses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    discount_id INT NOT NULL,
    user_id INT NOT NULL,
    plan VARCHAR(30) NOT NULL,
    billing_cycle ENUM('monthly','yearly') NOT NULL,
    first_payment_at DATETIME DEFAULT NULL COMMENT 'When the free months end and the first payment is taken; NULL with no free months',
    first_payment_amount DECIMAL(10,2) DEFAULT NULL COMMENT 'Before tax, in first_payment_currency',
    first_payment_currency VARCHAR(3) DEFAULT NULL,
    reminder_sent_at DATETIME DEFAULT NULL COMMENT 'When the email 7 days before the first payment went out',
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cdu_discount (discount_id),
    INDEX idx_cdu_user (user_id),
    INDEX idx_cdu_reminder (environment, first_payment_at, reminder_sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A bulk purchase of 12-month Premium keys by any signed-in organisation, at pricing/keys/.
CREATE TABLE IF NOT EXISTS key_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL COMMENT 'The community_users.id that bought them',
    organisation VARCHAR(150) NOT NULL COMMENT 'Shown in the app as Premium through <organisation>',
    partner_id INT DEFAULT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL COMMENT 'CAD per key before tax',
    total DECIMAL(10,2) NOT NULL COMMENT 'CAD before tax',
    stripe_session_id VARCHAR(255) DEFAULT NULL,
    stripe_payment_intent VARCHAR(255) DEFAULT NULL,
    status ENUM('open','paid','refunded') NOT NULL DEFAULT 'open',
    paid_at DATETIME DEFAULT NULL,
    environment ENUM('production', 'sandbox') NOT NULL DEFAULT 'production' COMMENT 'APP_ENV at insert time; reads filter by current env.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_key_order_session (stripe_session_id),
    INDEX idx_key_orders_user (user_id, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The keys a paid key order made, and who each was sent to.
CREATE TABLE IF NOT EXISTS key_order_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL,
    subscription_key VARCHAR(50) NOT NULL COMMENT 'A premium_subscription_keys row',
    sent_to VARCHAR(255) DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    sent_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_kok_key (subscription_key),
    INDEX idx_kok_order (order_id),
    CONSTRAINT fk_kok_order FOREIGN KEY (order_id) REFERENCES key_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A company's connection to its own Square or Qonto account: the website keeps the OAuth tokens and passes the desktop's reads through (read-me/Bank-and-sales-feeds.md).
CREATE TABLE IF NOT EXISTS feed_connections (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    provider ENUM('square','qonto') NOT NULL,
    status ENUM('pending','connected','denied','cancelled','revoked','expired','disconnected') NOT NULL DEFAULT 'pending',
    state_hash CHAR(64) NULL COMMENT 'SHA-256 of the OAuth state sent to the provider.',
    poll_token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the fp_ token the desktop polls status.php with.',
    device_hash CHAR(64) NULL COMMENT 'SHA-256 of the X-Device-Id the desktop started the sign-in with, when it sent one.',
    connection_token_hash CHAR(64) NULL COMMENT 'SHA-256 of the fc_ token the desktop reads with; NULL until connected.',
    connection_token_enc TEXT NULL COMMENT 'portal_encrypt() of the fc_ token, until status.php hands it over once.',
    connection_token_claimed_at DATETIME NULL,
    access_token_enc TEXT NULL COMMENT 'portal_encrypt() of the provider access token.',
    refresh_token_enc TEXT NULL COMMENT 'portal_encrypt() of the provider refresh token.',
    access_expires_at DATETIME NULL,
    refresh_expires_at DATETIME NULL COMMENT 'Qonto only: each refresh token lasts 90 days. Square''s never expire.',
    token_refreshed_at DATETIME NULL,
    scopes VARCHAR(255) NULL,
    account_id VARCHAR(64) NULL COMMENT 'The Square merchant id or the Qonto organization id.',
    account_name VARCHAR(255) NULL,
    provider_webhook_id VARCHAR(64) NULL COMMENT 'Qonto only: the v1/consent-revocations webhook subscription id.',
    webhook_secret_enc TEXT NULL COMMENT 'portal_encrypt() of that subscription''s signing secret.',
    error_code VARCHAR(64) NULL COMMENT 'Why a sign-in was denied, such as access_denied or exchange_failed.',
    ended_reason ENUM('revoked','expired','disconnected') NULL,
    ended_at DATETIME NULL,
    last_read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fc_poll (poll_token_hash),
    UNIQUE KEY uq_fc_connection (connection_token_hash),
    INDEX idx_fc_account (environment, provider, account_id),
    INDEX idx_fc_state (state_hash),
    INDEX idx_fc_webhook (provider_webhook_id),
    INDEX idx_fc_env_status (environment, status, provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
