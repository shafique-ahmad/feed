<?php
/**
 * CFCP_Portal — singleton that boots the entire customer portal.
 *
 * Responsibilities:
 *   - Boot admin panel
 *   - Register [cfc_customer_portal] shortcode (renders the customer dashboard)
 *   - Hook into the existing CFC REST API to enforce license limits
 *     (blocks project creation if the customer is over their limit)
 *   - Enqueue portal CSS/JS only when the shortcode page is loaded
 */
defined( 'ABSPATH' ) || exit;

class CFCP_Portal {

    private static ?self $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Admin panel
        if ( is_admin() ) {
            new CFCP_Admin();
        }

        // Auth shortcodes (login / register)
        new CFCP_Auth();

        // WooCommerce integration (auto-grant license on purchase)
        new CFCP_WooCommerce();

        // Sync capabilities for the currently logged-in user on every request.
        // This is lightweight — only runs if user is logged in, reads one row from DB.
        add_action( 'init', [ $this, 'sync_current_user_caps' ] );

        // Shortcode for the customer-facing portal page
        add_shortcode( 'cfc_customer_portal', [ $this, 'render_portal' ] );

        // Enforce license on project creation via REST API
        add_filter( 'rest_pre_dispatch', [ $this, 'enforce_license_on_create' ], 10, 3 );

        // Enqueue assets
        add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue_assets' ] );
    }

    // ── License enforcement on REST project creation ───────────────────────────
    // Intercepts POST /wp-json/cfc/v1/projects and blocks it if the user is over limit.

    public function enforce_license_on_create( mixed $result, WP_REST_Server $server, WP_REST_Request $request ): mixed {
        // Only intercept POST to the projects endpoint
        if ( $request->get_method() !== 'POST' ) return $result;
        if ( $request->get_route() !== '/cfc/v1/projects' ) return $result;

        $user_id = get_current_user_id();
        if ( ! $user_id ) return $result; // WP REST auth will handle unauthenticated

        $error = '';
        if ( ! CFCP_License::can_add_project( $user_id, $error ) ) {
            $messages = [
                'no_license'       => 'You do not have an active license. Please contact support.',
                'license_suspended'=> 'Your license has been suspended. Please contact support.',
                'license_expired'  => 'Your license has expired. Please renew to add more projects.',
                'license_cancelled'=> 'Your license has been cancelled. Please contact support.',
                'limit_reached'    => sprintf(
                    'You have reached your project limit. Upgrade your plan to add more projects.',
                ),
            ];

            return new WP_Error(
                'cfcp_license_limit',
                $messages[ $error ] ?? 'License check failed.',
                [ 'status' => 403 ]
            );
        }

        return $result;
    }

    // ── Shortcode: [cfc_customer_portal] ─────────────────────────────────────

    public function render_portal( array $atts ): string {
        // Must be logged in
        if ( ! is_user_logged_in() ) {
            $login_url = wp_login_url( get_permalink() );
            return '<div class="cfcp-notice cfcp-notice--warning">
                        <p>Please <a href="' . esc_url( $login_url ) . '">log in</a> to access your project dashboard.</p>
                    </div>';
        }

        $user_id = get_current_user_id();
        $summary = CFCP_License::summary( $user_id );

        ob_start();
        require CFCP_DIR . 'templates/dashboard.php';
        return ob_get_clean();
    }

    // ── Assets ────────────────────────────────────────────────────────────────

    public function maybe_enqueue_assets(): void {
        global $post;
        if ( ! $post ) return;

        $content = $post->post_content;
        $needs_assets = has_shortcode( $content, 'cfc_customer_portal' )
                     || has_shortcode( $content, 'cfc_login' )
                     || has_shortcode( $content, 'cfc_register' );

        if ( ! $needs_assets ) return;

        // Override Elementor container constraints and prevent horizontal scroll
        add_action( 'wp_head', function() {
            echo '<style>
html, body { overflow-x: hidden; }

/* Target the Elementor page wrapper on the dashboard page */
.cfcp-app-wrap,
.elementor-shortcode .cfcp-app-wrap {
    width: 100% !important;
    max-width: 100% !important;
}

/* Widen the Elementor widget + all its parent containers */
.elementor-widget-shortcode:has(.cfcp-app-wrap) { width:100% !important; max-width:100% !important; padding:0 !important; }
.e-con-inner:has(.cfcp-app-wrap)                { width:100% !important; max-width:100% !important; padding:0 !important; }
.e-con-box:has(.cfcp-app-wrap)                  { width:100% !important; max-width:100% !important; padding:0 !important; }
.e-con:has(.cfcp-app-wrap)                      { width:100% !important; max-width:100% !important; padding:0 !important; }
.elementor-section:has(.cfcp-app-wrap)          { width:100% !important; max-width:100% !important; padding:0 !important; }
.elementor-container:has(.cfcp-app-wrap)        { width:100% !important; max-width:none !important; }
</style>';
        } );

        wp_enqueue_style(
            'cfcp-portal',
            CFCP_URL . 'assets/css/portal.css',
            [],
            CFCP_VERSION
        );

        wp_enqueue_script(
            'cfcp-portal',
            CFCP_URL . 'assets/js/portal.js',
            [ 'jquery' ],
            CFCP_VERSION,
            true
        );

        // Pass data to JS
        wp_localize_script( 'cfcp-portal', 'CFCP', [
            'restUrl' => esc_url_raw( rest_url( 'cfc/v1' ) ),
            'nonce'   => wp_create_nonce( 'wp_rest' ),
            'userId'  => get_current_user_id(),
        ] );
    }

    /**
     * On every request, ensure the logged-in user's capabilities match their license status.
     * Runs on 'init' so it covers REST API requests too.
     */
    public function sync_current_user_caps(): void {
        if ( ! is_user_logged_in() ) return;

        $user_id = get_current_user_id();
        $license = CFCP_License::get( $user_id );

        if ( ! $license ) return;

        CFCP_License::sync_capabilities( $user_id, $license['status'] );
    }
}
