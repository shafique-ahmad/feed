<?php
/**
 * CFCP_Admin
 *
 * Adds a "CFC Licenses" admin menu page where you (feedl.nl admin) can:
 *   - See all customers and their license status
 *   - Grant / edit / suspend licenses
 *   - See how many projects each customer has used
 *
 * Also hooks into the WP Users list table to show a "License" column.
 */
defined( 'ABSPATH' ) || exit;

class CFCP_Admin {

    public function __construct() {
        add_action( 'admin_menu',                [ $this, 'add_menu' ] );
        add_action( 'admin_post_cfcp_save_license', [ $this, 'handle_save_license' ] );
        add_filter( 'manage_users_columns',      [ $this, 'add_user_column' ] );
        add_filter( 'manage_users_custom_column',[ $this, 'render_user_column' ], 10, 3 );
    }

    // ── Menu ─────────────────────────────────────────────────────────────────

    public function add_menu(): void {
        add_menu_page(
            'CFC Licenses',
            'CFC Licenses',
            'manage_options',
            'cfcp-licenses',
            [ $this, 'page_licenses' ],
            'dashicons-groups',
            31
        );

        add_submenu_page(
            'cfcp-licenses',
            'Grant / Edit License',
            'Grant License',
            'manage_options',
            'cfcp-grant-license',
            [ $this, 'page_grant' ]
        );

        add_submenu_page(
            'cfcp-licenses',
            'WooCommerce Settings',
            'WooCommerce',
            'manage_options',
            'cfcp-woocommerce',
            [ $this, 'page_woocommerce' ]
        );
    }

    // ── License list page ─────────────────────────────────────────────────────

    public function page_licenses(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cfc_customer_licenses';

        $licenses = $wpdb->get_results(
            "SELECT l.*, u.display_name, u.user_email
             FROM $table l
             LEFT JOIN {$wpdb->users} u ON l.wp_user_id = u.ID
             ORDER BY l.created_at DESC",
            ARRAY_A
        ) ?: [];

        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">CFC Customer Licenses</h1>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=cfcp-grant-license' ) ); ?>" class="page-title-action">+ Grant New License</a>
            <hr class="wp-header-end">

            <?php $this->show_notices(); ?>

            <table class="widefat striped" style="margin-top:16px">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Plan</th>
                        <th>Projects used</th>
                        <th>Limit</th>
                        <th>Status</th>
                        <th>Expires</th>
                        <th>License key</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $licenses ) ) : ?>
                    <tr><td colspan="8" style="text-align:center;color:#94a3b8;padding:24px">No licenses yet. Click "+ Grant New License" to add one.</td></tr>
                <?php else : ?>
                    <?php foreach ( $licenses as $l ) :
                        $used   = CFCP_License::count_projects( (int) $l['wp_user_id'] );
                        $max    = (int) $l['max_projects'];
                        $status = $l['status'];
                        $status_color = match( $status ) {
                            'active'    => '#22c55e',
                            'suspended' => '#f97316',
                            'expired'   => '#94a3b8',
                            'cancelled' => '#ef4444',
                            default     => '#94a3b8',
                        };
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $l['display_name'] ); ?></strong><br>
                            <small style="color:#94a3b8"><?php echo esc_html( $l['user_email'] ); ?></small>
                        </td>
                        <td><?php echo esc_html( CFCP_License::plan_label( $l['plan'] ) ); ?></td>
                        <td><?php echo (int) $used; ?></td>
                        <td><?php echo CFCP_License::limit_label( $max ); ?></td>
                        <td>
                            <span style="color:<?php echo esc_attr( $status_color ); ?>;font-weight:600">
                                <?php echo esc_html( ucfirst( $status ) ); ?>
                            </span>
                        </td>
                        <td>
                            <?php echo $l['expires_at']
                                ? esc_html( date( 'd M Y', strtotime( $l['expires_at'] ) ) )
                                : '<span style="color:#22c55e">Lifetime</span>'; ?>
                        </td>
                        <td>
                            <?php if ( $l['license_key'] ) : ?>
                                <code style="font-size:11px"><?php echo esc_html( substr( $l['license_key'], 0, 20 ) ); ?>…</code>
                            <?php else : ?>
                                <span style="color:#94a3b8">—</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=cfcp-grant-license&user_id=' . $l['wp_user_id'] ) ); ?>"
                               class="button button-small">Edit</a>

                            <?php if ( $status === 'active' ) : ?>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                                <?php wp_nonce_field( 'cfcp_save_license' ); ?>
                                <input type="hidden" name="action"      value="cfcp_save_license">
                                <input type="hidden" name="wp_user_id"  value="<?php echo (int) $l['wp_user_id']; ?>">
                                <input type="hidden" name="cfcp_action" value="suspend">
                                <button class="button button-small" onclick="return confirm('Suspend this license?')">Suspend</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    // ── Grant / edit license page ─────────────────────────────────────────────

    public function page_grant(): void {
        $user_id = absint( $_GET['user_id'] ?? 0 );
        $license = $user_id ? CFCP_License::get( $user_id ) : null;
        $user    = $user_id ? get_userdata( $user_id ) : null;

        $plans = [
            'starter' => 'Starter — 1 project',
            'pro'     => 'Pro — 5 projects',
            'agency'  => 'Agency — Unlimited',
            'manual'  => 'Manual (custom limit)',
        ];

        $selected_plan = $license['plan'] ?? 'starter';
        $current_max   = $license['max_projects'] ?? 1;
        $current_key   = $license['license_key'] ?? '';
        $current_exp   = $license['expires_at'] ? date( 'Y-m-d', strtotime( $license['expires_at'] ) ) : '';
        $current_notes = $license['notes'] ?? '';
        ?>
        <div class="wrap" style="max-width:700px">
            <h1><?php echo $license ? 'Edit License — ' . esc_html( $user->display_name ) : 'Grant New License'; ?></h1>

            <?php $this->show_notices(); ?>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'cfcp_save_license' ); ?>
                <input type="hidden" name="action"      value="cfcp_save_license">
                <input type="hidden" name="cfcp_action" value="grant">

                <table class="form-table">

                    <!-- User picker (only when creating new) -->
                    <?php if ( ! $license ) : ?>
                    <tr>
                        <th><label for="cfcp_user_id">WordPress User</label></th>
                        <td>
                            <?php
                            wp_dropdown_users( [
                                'name'             => 'wp_user_id',
                                'id'               => 'cfcp_user_id',
                                'show_option_none' => '— Select a user —',
                                'selected'         => $user_id,
                                'class'            => 'regular-text',
                            ] );
                            ?>
                            <p class="description">The customer must already have a WP account on feedl.nl.</p>
                        </td>
                    </tr>
                    <?php else : ?>
                        <input type="hidden" name="wp_user_id" value="<?php echo (int) $user_id; ?>">
                    <?php endif; ?>

                    <tr>
                        <th><label for="cfcp_plan">Plan</label></th>
                        <td>
                            <select name="plan" id="cfcp_plan" onchange="cfcpToggleManual(this.value)">
                                <?php foreach ( $plans as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected_plan, $key ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr id="cfcp_manual_row" style="<?php echo $selected_plan !== 'manual' ? 'display:none' : ''; ?>">
                        <th><label for="cfcp_max">Custom project limit</label></th>
                        <td>
                            <input type="number" name="max_projects" id="cfcp_max"
                                   value="<?php echo (int) $current_max; ?>" min="1" style="width:80px">
                            <p class="description">Only used when plan is "Manual". Use -1 for unlimited.</p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="cfcp_key">License key</label></th>
                        <td>
                            <input type="text" name="license_key" id="cfcp_key"
                                   value="<?php echo esc_attr( $current_key ); ?>" class="regular-text"
                                   placeholder="CFC-XXXX-XXXX-XXXX">
                            <p class="description">Optional. From the CFC License Server plugin. Stored for reference only.</p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="cfcp_expires">Expires</label></th>
                        <td>
                            <input type="date" name="expires_at" id="cfcp_expires"
                                   value="<?php echo esc_attr( $current_exp ); ?>">
                            <p class="description">Leave blank for lifetime license.</p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="cfcp_notes">Admin notes</label></th>
                        <td>
                            <textarea name="notes" id="cfcp_notes" rows="3" class="large-text"><?php echo esc_textarea( $current_notes ); ?></textarea>
                        </td>
                    </tr>

                </table>

                <?php submit_button( $license ? 'Update License' : 'Grant License', 'primary', 'cfcp_submit' ); ?>
            </form>
        </div>

        <script>
        function cfcpToggleManual(plan) {
            document.getElementById('cfcp_manual_row').style.display = plan === 'manual' ? '' : 'none';
        }
        </script>
        <?php
    }

    // ── Form handler ──────────────────────────────────────────────────────────

    public function handle_save_license(): void {
        check_admin_referer( 'cfcp_save_license' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Forbidden', 403 );
        }

        $cfcp_action = sanitize_key( $_POST['cfcp_action'] ?? 'grant' );
        $wp_user_id  = absint( $_POST['wp_user_id'] ?? 0 );

        if ( ! $wp_user_id ) {
            wp_redirect( admin_url( 'admin.php?page=cfcp-grant-license&cfcp_error=no_user' ) );
            exit;
        }

        if ( $cfcp_action === 'suspend' ) {
            CFCP_License::suspend( $wp_user_id );
            wp_redirect( admin_url( 'admin.php?page=cfcp-licenses&cfcp_notice=suspended' ) );
            exit;
        }

        // Grant / update
        $plan        = sanitize_key( $_POST['plan'] ?? 'starter' );
        $max         = isset( $_POST['max_projects'] ) ? (int) $_POST['max_projects'] : null;
        $license_key = sanitize_text_field( $_POST['license_key'] ?? '' );
        $expires_raw = sanitize_text_field( $_POST['expires_at'] ?? '' );
        $expires_at  = $expires_raw ? date( 'Y-m-d 23:59:59', strtotime( $expires_raw ) ) : null;
        $notes       = sanitize_textarea_field( $_POST['notes'] ?? '' );

        // Auto-fill max from plan if not manual
        if ( $plan !== 'manual' || $max === null ) {
            $max = CFCP_License::PLAN_LIMITS[ $plan ] ?? 1;
        }

        CFCP_License::grant( $wp_user_id, [
            'plan'         => $plan,
            'max_projects' => $max,
            'license_key'  => $license_key,
            'expires_at'   => $expires_at,
            'status'       => 'active',
        ] );

        // Save notes separately
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cfc_customer_licenses',
            [ 'notes' => $notes ],
            [ 'wp_user_id' => $wp_user_id ]
        );

        wp_redirect( admin_url( 'admin.php?page=cfcp-licenses&cfcp_notice=saved&user_id=' . $wp_user_id ) );
        exit;
    }

    // ── Users list column ─────────────────────────────────────────────────────

    public function add_user_column( array $columns ): array {
        $columns['cfcp_license'] = 'CFC License';
        return $columns;
    }

    public function render_user_column( string $output, string $column, int $user_id ): string {
        if ( $column !== 'cfcp_license' ) return $output;

        $s = CFCP_License::summary( $user_id );

        if ( ! $s['has_license'] ) {
            return '<span style="color:#94a3b8">None</span>';
        }

        $color = $s['status'] === 'active' ? '#22c55e' : '#ef4444';
        return sprintf(
            '<span style="color:%s;font-weight:600">%s</span> &nbsp;<small>%d/%s projects</small>',
            esc_attr( $color ),
            esc_html( $s['plan_label'] ),
            $s['used_projects'],
            esc_html( CFCP_License::limit_label( $s['max_projects'] ) )
        );
    }

    // ── WooCommerce page ──────────────────────────────────────────────────────

    public function page_woocommerce(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            echo '<div class="wrap"><h1>WooCommerce Settings</h1><div class="notice notice-warning"><p>WooCommerce is not active. Please install and activate WooCommerce to use this feature.</p></div></div>';
            return;
        }

        $woo = new CFCP_WooCommerce();
        $woo->render_woo_settings_page();
    }

    // ── Notices ───────────────────────────────────────────────────────────────

    private function show_notices(): void {
        $notice = sanitize_key( $_GET['cfcp_notice'] ?? '' );
        if ( ! $notice ) return;

        $messages = [
            'saved'     => [ 'success', '✓ License saved successfully.' ],
            'suspended' => [ 'warning', '⚠ License suspended.' ],
        ];

        if ( ! isset( $messages[ $notice ] ) ) return;
        [ $type, $msg ] = $messages[ $notice ];

        echo "<div class='notice notice-{$type} is-dismissible'><p>{$msg}</p></div>";
    }
}
