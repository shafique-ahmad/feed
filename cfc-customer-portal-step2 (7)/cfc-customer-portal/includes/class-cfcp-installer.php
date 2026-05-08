<?php
/**
 * CFCP_Installer
 *
 * Runs on plugin activation.
 * Creates:
 *   wp_cfc_customer_licenses  — one row per WP user who has a license
 *
 * We intentionally reuse the existing wp_cfc_projects table from the main
 * CFC System plugin (created by CFC_Activator). We just scope projects to
 * a WP user via the existing `created_by` column — no schema duplication.
 *
 * License plans and their project limits:
 *   starter  → 1 project
 *   pro      → 5 projects
 *   agency   → unlimited (-1)
 *   manual   → custom limit set per-user by admin
 */
defined( 'ABSPATH' ) || exit;

class CFCP_Installer {

    public static function install(): void {
        global $wpdb;

        $collate = $wpdb->get_charset_collate();

        // ── Customer licenses table ───────────────────────────────────────────
        // One row per customer. Linked to a WP user account.
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cfc_customer_licenses (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            wp_user_id      BIGINT UNSIGNED NOT NULL,          -- matches wp_users.ID
            license_key     VARCHAR(64)     NOT NULL DEFAULT '',-- the key they purchased with (from cfc_license_server)
            plan            ENUM('starter','pro','agency','manual') NOT NULL DEFAULT 'starter',
            max_projects    INT             NOT NULL DEFAULT 1, -- -1 = unlimited
            status          ENUM('active','suspended','expired','cancelled') NOT NULL DEFAULT 'active',
            expires_at      DATETIME        DEFAULT NULL,       -- NULL = lifetime
            notes           TEXT            DEFAULT NULL,       -- admin notes
            created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY     (id),
            UNIQUE KEY      wp_user_id (wp_user_id),            -- one license per user
            KEY             license_key (license_key),
            KEY             status (status),
            KEY             plan (plan)
        ) $collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // Store DB version for future migrations
        update_option( 'cfcp_db_version', CFCP_VERSION );

        // ── Flush rewrite rules so the portal page slug works ────────────────
        flush_rewrite_rules();
    }
}
