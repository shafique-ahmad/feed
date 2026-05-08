<?php
/**
 * CFCP_Auth
 *
 * Handles:
 *   [cfc_login]    — login form shortcode
 *   [cfc_register] — registration form shortcode
 *
 * After login → redirects to /dashboard (or ?redirect_to param)
 * After register → auto-logs in and redirects to /dashboard
 */
defined( 'ABSPATH' ) || exit;

class CFCP_Auth {

    public function __construct() {
        add_shortcode( 'cfc_login',    [ $this, 'render_login' ] );
        add_shortcode( 'cfc_register', [ $this, 'render_register' ] );

        // Process forms early (before any output)
        add_action( 'template_redirect', [ $this, 'handle_forms' ] );

        // Redirect logged-in users away from login/register pages
        add_action( 'template_redirect', [ $this, 'redirect_logged_in' ] );
    }

    // ── Redirect if already logged in ────────────────────────────────────────

    public function redirect_logged_in(): void {
        if ( ! is_user_logged_in() ) return;

        global $post;
        if ( ! $post ) return;

        $content = $post->post_content;
        if ( has_shortcode( $content, 'cfc_login' ) || has_shortcode( $content, 'cfc_register' ) ) {
            wp_safe_redirect( home_url( '/dashboard' ) );
            exit;
        }
    }

    // ── Form processing ───────────────────────────────────────────────────────

    public function handle_forms(): void {
        if ( empty( $_POST['cfcp_action'] ) ) return;

        $action = sanitize_key( $_POST['cfcp_action'] );

        if ( $action === 'login' )    $this->process_login();
        if ( $action === 'register' ) $this->process_register();
    }

    private function process_login(): void {
        if ( ! check_admin_referer( 'cfcp_login' ) ) return;

        $log      = sanitize_user( wp_unslash( $_POST['log'] ?? '' ) );
        $pwd      = wp_unslash( $_POST['pwd'] ?? '' );
        $remember = ! empty( $_POST['rememberme'] );
        $redirect = esc_url_raw( wp_unslash( $_POST['redirect_to'] ?? home_url('/dashboard') ) );

        // Allow login with email
        if ( is_email( $log ) ) {
            $user_obj = get_user_by( 'email', $log );
            if ( $user_obj ) $log = $user_obj->user_login;
        }

        $result = wp_signon( [
            'user_login'    => $log,
            'user_password' => $pwd,
            'remember'      => $remember,
        ], is_ssl() );

        if ( is_wp_error( $result ) ) {
            // Store error in transient keyed to session
            set_transient( 'cfcp_login_error_' . md5( $log ), $result->get_error_message(), 60 );
            wp_safe_redirect( add_query_arg( 'login_error', '1', wp_get_referer() ) );
            exit;
        }

        wp_safe_redirect( $redirect );
        exit;
    }

    private function process_register(): void {
        if ( ! check_admin_referer( 'cfcp_register' ) ) return;

        $first_name = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last_name  = sanitize_text_field( wp_unslash( $_POST['last_name']  ?? '' ) );
        $email      = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $pass       = wp_unslash( $_POST['user_pass']  ?? '' );
        $pass2      = wp_unslash( $_POST['user_pass2'] ?? '' );

        $error = '';

        if ( ! $email )                     $error = 'Please enter a valid email address.';
        elseif ( email_exists( $email ) )   $error = 'That email is already registered. Please log in.';
        elseif ( strlen( $pass ) < 8 )      $error = 'Password must be at least 8 characters.';
        elseif ( $pass !== $pass2 )         $error = 'Passwords do not match.';
        elseif ( ! get_option('users_can_register') ) $error = 'Registration is currently disabled.';

        if ( $error ) {
            set_transient( 'cfcp_reg_error_' . md5( $email ), $error, 60 );
            wp_safe_redirect( add_query_arg( 'reg_error', '1', wp_get_referer() ) );
            exit;
        }

        // Build username from email
        $username = sanitize_user( strstr( $email, '@', true ), true );
        if ( username_exists( $username ) ) {
            $username = $username . '_' . wp_rand( 100, 999 );
        }

        $user_id = wp_insert_user( [
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $pass,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => trim( "$first_name $last_name" ) ?: $username,
            'role'         => 'subscriber',
        ] );

        if ( is_wp_error( $user_id ) ) {
            set_transient( 'cfcp_reg_error_' . md5( $email ), $user_id->get_error_message(), 60 );
            wp_safe_redirect( add_query_arg( 'reg_error', '1', wp_get_referer() ) );
            exit;
        }

        // Send WP welcome email
        wp_new_user_notification( $user_id, null, 'user' );

        // Auto login
        wp_set_current_user( $user_id );
        wp_set_auth_cookie( $user_id, false );

        // Store success so dashboard can show welcome message
        set_transient( 'cfcp_new_user_' . $user_id, 1, 300 );

        wp_safe_redirect( home_url( '/dashboard' ) );
        exit;
    }

    // ── Shortcodes ────────────────────────────────────────────────────────────

    public function render_login(): string {
        if ( is_user_logged_in() ) return '';

        $error    = '';
        $redirect = esc_url_raw( $_GET['redirect_to'] ?? home_url('/dashboard') );

        if ( ! empty( $_GET['login_error'] ) ) {
            // Try to get the stored error (we don't have the login to key it by, show generic)
            $error = 'Invalid email or password. Please try again.';
        }

        ob_start();
        require CFCP_DIR . 'templates/login.php';
        return ob_get_clean();
    }

    public function render_register(): string {
        if ( is_user_logged_in() ) return '';

        $error   = '';
        $success = '';

        if ( ! empty( $_GET['reg_error'] ) ) {
            $error = 'Registration failed. Please check your details and try again.';
        }

        ob_start();
        require CFCP_DIR . 'templates/register.php';
        return ob_get_clean();
    }
}
