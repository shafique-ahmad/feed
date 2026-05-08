<?php
/**
 * Plugin Name:       CFC Customer Portal
 * Plugin URI:        https://feedl.nl
 * Description:       Customer-facing portal for the Client Feedback & Collaboration system. Handles license enforcement, project management per customer, and the customer dashboard UI.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Feedl
 * License:           GPL v2 or later
 * Text Domain:       cfc-portal
 *
 * INSTALL ON: feedl.nl ONLY — alongside the main CFC System plugin.
 * DO NOT install on client sites.
 */

defined( 'ABSPATH' ) || exit;

define( 'CFCP_VERSION',    '1.0.3' );
define( 'CFCP_FILE',       __FILE__ );
define( 'CFCP_DIR',        plugin_dir_path( __FILE__ ) );
define( 'CFCP_URL',        plugin_dir_url( __FILE__ ) );

// ── Autoload classes ─────────────────────────────────────────────────────────
// Class CFCP_Installer → includes/class-cfcp-installer.php
// Class CFCP_License   → includes/class-cfcp-license.php
// (prefix stays in filename — only underscores become dashes)
spl_autoload_register( function ( string $class ) {
    if ( strncmp( 'CFCP_', $class, 5 ) !== 0 ) return;
    $file = CFCP_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
    if ( file_exists( $file ) ) require_once $file;
} );

// ── Activation ───────────────────────────────────────────────────────────────
register_activation_hook( __FILE__, function () {
    CFCP_Installer::install();
} );

// ── Boot ─────────────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', function () {

    // Bail if the main CFC System plugin is not active
    if ( ! class_exists( 'CFC_System' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>CFC Customer Portal</strong> requires the <strong>Client Feedback &amp; Collaboration System</strong> plugin to be active on this site.</p></div>';
        } );
        return;
    }

    CFCP_Portal::instance();
} );
