<?php
/**
 * CFCP_WooCommerce
 *
 * Connects WooCommerce purchases to the CFC license system.
 *
 * HOW IT WORKS:
 * 1. Admin maps WooCommerce Product IDs → CFC Plans in WP Admin → CFC Licenses → WooCommerce Settings
 * 2. When a customer completes a WooCommerce order, we check if any ordered products map to a CFC plan
 * 3. If yes, we call CFCP_License::grant() for that customer automatically
 * 4. If the customer already has a license, we upgrade/update it to the new plan
 *
 * SUPPORTED PLAN TYPES:
 *   starter → max 1 project
 *   pro     → max 5 projects
 *   agency  → unlimited projects
 */
defined( 'ABSPATH' ) || exit;

class CFCP_WooCommerce {

    public function __construct() {
        if ( ! class_exists( 'WooCommerce' ) ) return;

        // Grant license when order completes
        add_action( 'woocommerce_order_status_completed',  [ $this, 'on_order_complete' ], 10, 1 );

        // Also handle subscription renewals (WooCommerce Subscriptions)
        add_action( 'woocommerce_subscription_renewal_payment_complete', [ $this, 'on_subscription_renewal' ], 10, 1 );

        // Revoke/suspend when order is refunded or cancelled
        add_action( 'woocommerce_order_status_refunded',   [ $this, 'on_order_refunded' ], 10, 1 );
        add_action( 'woocommerce_order_status_cancelled',  [ $this, 'on_order_refunded' ], 10, 1 );

        // Admin settings page tab
        add_filter( 'cfcp_admin_tabs', [ $this, 'add_woo_tab' ] );
        add_action( 'admin_post_cfcp_save_woo_settings', [ $this, 'save_woo_settings' ] );
    }

    // ── Order completed ───────────────────────────────────────────────────────

    public function on_order_complete( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $user_id = $order->get_customer_id();
        if ( ! $user_id ) {
            // Guest checkout — try to find or create a WP user by email
            $email = $order->get_billing_email();
            $user  = get_user_by( 'email', $email );

            if ( ! $user ) {
                // Create a WP account automatically
                $username = sanitize_user( strstr( $email, '@', true ), true );
                if ( username_exists( $username ) ) $username .= '_' . wp_rand(100,999);

                $user_id = wp_insert_user([
                    'user_login'   => $username,
                    'user_email'   => $email,
                    'user_pass'    => wp_generate_password(),
                    'first_name'   => $order->get_billing_first_name(),
                    'last_name'    => $order->get_billing_last_name(),
                    'display_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ?: $username,
                    'role'         => 'subscriber',
                ]);

                if ( is_wp_error( $user_id ) ) return;

                // Send login details to guest
                wp_new_user_notification( $user_id, null, 'user' );
            } else {
                $user_id = $user->ID;
            }

            // Link order to user
            $order->set_customer_id( $user_id );
            $order->save();
        }

        // Find the best plan in this order
        $plan = $this->get_plan_from_order( $order );
        if ( ! $plan ) return;

        // Grant the license
        $plan_map = self::get_plan_settings();
        CFCP_License::grant( $user_id, [
            'plan'        => $plan,
            'status'      => 'active',
            'license_key' => 'WC-' . $order_id,
        ]);

        // Add order note
        $order->add_order_note(
            sprintf( 'CFC License granted: %s plan (user #%d)', CFCP_License::plan_label($plan), $user_id )
        );

        // Email the customer their dashboard link
        $this->send_activation_email( $user_id, $plan, $order );
    }

    // ── Subscription renewal ──────────────────────────────────────────────────

    public function on_subscription_renewal( $subscription ): void {
        $user_id = $subscription->get_user_id();
        if ( ! $user_id ) return;

        $license = CFCP_License::get( $user_id );
        if ( ! $license ) return;

        // Re-activate if it was expired/suspended
        if ( in_array( $license['status'], [ 'expired', 'suspended' ] ) ) {
            CFCP_License::grant( $user_id, [
                'plan'   => $license['plan'],
                'status' => 'active',
            ]);
        }
    }

    // ── Order refunded/cancelled ──────────────────────────────────────────────

    public function on_order_refunded( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $user_id = $order->get_customer_id();
        if ( ! $user_id ) return;

        // Only suspend if this was a CFC order
        $plan = $this->get_plan_from_order( $order );
        if ( ! $plan ) return;

        CFCP_License::suspend( $user_id, 'suspended' );

        $order->add_order_note( 'CFC License suspended due to refund/cancellation.' );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Find the highest-tier CFC plan in the order's items.
     * Returns plan slug or null if no CFC products found.
     */
    private function get_plan_from_order( WC_Order $order ): ?string {
        $product_map = self::get_plan_settings();
        $plan_priority = [ 'agency' => 3, 'pro' => 2, 'starter' => 1 ];
        $best_plan  = null;
        $best_score = 0;

        foreach ( $order->get_items() as $item ) {
            $product_id = $item->get_product_id();
            $variation_id = $item->get_variation_id();

            // Check product ID and variation ID
            foreach ( [ $product_id, $variation_id ] as $pid ) {
                if ( ! $pid ) continue;
                if ( isset( $product_map[ $pid ] ) ) {
                    $plan  = $product_map[ $pid ];
                    $score = $plan_priority[ $plan ] ?? 0;
                    if ( $score > $best_score ) {
                        $best_score = $score;
                        $best_plan  = $plan;
                    }
                }
            }
        }

        return $best_plan;
    }

    /**
     * Get the saved product ID → plan mapping from options.
     * Returns [ product_id => plan_slug, ... ]
     */
    public static function get_plan_settings(): array {
        return get_option( 'cfcp_woo_plan_map', [] );
    }

    /**
     * Send a welcome email with dashboard link after purchase.
     */
    private function send_activation_email( int $user_id, string $plan, WC_Order $order ): void {
        $user  = get_user_by( 'id', $user_id );
        if ( ! $user ) return;

        $dashboard_url = home_url( '/dashboard' );
        $plan_label    = CFCP_License::plan_label( $plan );

        $subject = sprintf( 'Your Feedl %s plan is now active!', $plan_label );

        $message = sprintf(
            "Hi %s,\n\nThank you for your purchase! Your Feedl %s plan is now active.\n\nAccess your dashboard here:\n%s\n\nIf you have any questions, reply to this email.\n\nThe Feedl Team",
            $user->display_name,
            $plan_label,
            $dashboard_url
        );

        wp_mail( $user->user_email, $subject, $message, [
            'Content-Type: text/plain; charset=UTF-8',
            'From: Feedl <noreply@feedl.nl>',
        ]);
    }

    // ── Admin WooCommerce settings tab ────────────────────────────────────────

    public function add_woo_tab( array $tabs ): array {
        $tabs['woocommerce'] = 'WooCommerce';
        return $tabs;
    }

    public function render_woo_settings_page(): void {
        $plan_map = self::get_plan_settings();

        // Get all WooCommerce products
        $products = wc_get_products( [ 'limit' => -1, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ] );

        $plans = [
            ''        => '— Not a CFC product —',
            'starter' => 'Starter (1 project)',
            'pro'     => 'Pro (5 projects)',
            'agency'  => 'Agency (Unlimited)',
        ];
        ?>
        <div class="wrap" style="max-width:800px">
            <h1>CFC ↔ WooCommerce Settings</h1>
            <p>Map WooCommerce products to CFC license plans. When a customer purchases a mapped product, their license is automatically activated.</p>

            <?php
            if ( ! empty( $_GET['cfcp_notice'] ) && $_GET['cfcp_notice'] === 'woo_saved' ) {
                echo '<div class="notice notice-success is-dismissible"><p>✓ WooCommerce settings saved.</p></div>';
            }
            ?>

            <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
                <?php wp_nonce_field('cfcp_woo_settings'); ?>
                <input type="hidden" name="action" value="cfcp_save_woo_settings">

                <table class="widefat" style="margin-top:16px">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price</th>
                            <th>CFC Plan</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $products as $product ) :
                        $pid          = $product->get_id();
                        $current_plan = $plan_map[ $pid ] ?? '';
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( $product->get_name() ); ?></strong>
                                <br><small style="color:#94a3b8">#<?php echo (int)$pid; ?> · <?php echo esc_html( ucfirst($product->get_type()) ); ?></small>
                            </td>
                            <td><?php echo wp_kses_post( $product->get_price_html() ); ?></td>
                            <td>
                                <select name="plan_map[<?php echo (int)$pid; ?>]" style="min-width:200px">
                                    <?php foreach ( $plans as $val => $label ) : ?>
                                        <option value="<?php echo esc_attr($val); ?>" <?php selected($current_plan, $val); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>

                        <?php // Also show variations for variable products
                        if ( $product->is_type('variable') ) :
                            foreach ( $product->get_children() as $variation_id ) :
                                $variation     = wc_get_product( $variation_id );
                                if ( ! $variation ) continue;
                                $current_plan_v = $plan_map[ $variation_id ] ?? '';
                        ?>
                        <tr style="background:#f8fafc">
                            <td style="padding-left:32px">
                                ↳ <?php echo esc_html( implode(', ', $variation->get_variation_attributes()) ?: 'Variation' ); ?>
                                <small style="color:#94a3b8"> #<?php echo (int)$variation_id; ?></small>
                            </td>
                            <td><?php echo wp_kses_post( $variation->get_price_html() ); ?></td>
                            <td>
                                <select name="plan_map[<?php echo (int)$variation_id; ?>]" style="min-width:200px">
                                    <?php foreach ( $plans as $val => $label ) : ?>
                                        <option value="<?php echo esc_attr($val); ?>" <?php selected($current_plan_v, $val); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>

                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php submit_button('Save Settings'); ?>
            </form>
        </div>
        <?php
    }

    public function save_woo_settings(): void {
        check_admin_referer('cfcp_woo_settings');
        if ( ! current_user_can('manage_options') ) wp_die('Forbidden', 403);

        $raw = $_POST['plan_map'] ?? [];
        $clean = [];

        foreach ( $raw as $pid => $plan ) {
            $pid  = absint($pid);
            $plan = sanitize_key($plan);
            if ( $pid && $plan ) {
                $clean[$pid] = $plan;
            }
        }

        update_option('cfcp_woo_plan_map', $clean);
        wp_redirect( admin_url('admin.php?page=cfcp-licenses&tab=woocommerce&cfcp_notice=woo_saved') );
        exit;
    }
}
