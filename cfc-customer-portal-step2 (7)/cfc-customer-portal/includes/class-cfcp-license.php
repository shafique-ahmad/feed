<?php
/**
 * CFCP_License
 *
 * All license logic lives here:
 *   - Get a customer's license
 *   - Check if they can add more projects
 *   - Count how many active projects they already have
 *   - Grant / update / suspend a license (called from admin or WooCommerce hooks)
 *
 * Plans and limits:
 *   starter  → max_projects = 1
 *   pro      → max_projects = 5
 *   agency   → max_projects = -1 (unlimited)
 *   manual   → max_projects = whatever admin set
 */
defined( 'ABSPATH' ) || exit;

class CFCP_License {

    // Default project caps per plan — used when creating a license record
    const PLAN_LIMITS = [
        'starter' => 1,
        'pro'     => 5,
        'agency'  => -1,   // -1 = unlimited
        'manual'  => 1,    // admin overrides this manually
    ];

    // ── Read ─────────────────────────────────────────────────────────────────

    /**
     * Get the license row for a WP user.
     * Returns null if no license exists.
     */
    public static function get( int $wp_user_id ): ?array {
        global $wpdb;
        $table = $wpdb->prefix . 'cfc_customer_licenses';

        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM $table WHERE wp_user_id = %d", $wp_user_id ),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * How many active (non-archived) projects does this user own?
     */
    public static function count_projects( int $wp_user_id ): int {
        global $wpdb;
        $projects_table = $wpdb->prefix . 'cfc_projects';

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $projects_table
                 WHERE created_by = %d AND status != 'archived'",
                $wp_user_id
            )
        );
    }

    /**
     * Can this user create one more project?
     * Returns true/false. Also returns reason on failure via $error reference.
     */
    public static function can_add_project( int $wp_user_id, string &$error = '' ): bool {
        $license = self::get( $wp_user_id );

        if ( ! $license ) {
            $error = 'no_license';
            return false;
        }

        if ( $license['status'] !== 'active' ) {
            $error = 'license_' . $license['status']; // e.g. "license_suspended"
            return false;
        }

        // Check expiry
        if ( ! empty( $license['expires_at'] ) ) {
            // Add end-of-day buffer: expires_at date is inclusive (expires at end of that day)
            $expiry = strtotime( $license['expires_at'] );
            // If expires_at has no time component, treat as end of that day
            if ( date( 'H:i:s', $expiry ) === '00:00:00' ) {
                $expiry = strtotime( date( 'Y-m-d', $expiry ) . ' 23:59:59' );
            }
            if ( $expiry < time() ) {
                $error = 'license_expired';
                return false;
            }
        }

        $max = (int) $license['max_projects'];

        // Unlimited
        if ( $max === -1 ) return true;

        $current = self::count_projects( $wp_user_id );

        if ( $current >= $max ) {
            $error = 'limit_reached'; // caller can use max_projects to show the number
            return false;
        }

        return true;
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * Grant a license to a WP user.
     * If the user already has a license row, it updates it.
     *
     * $args = [
     *   'plan'         => 'starter'|'pro'|'agency'|'manual',
     *   'max_projects' => int (optional — defaults to plan limit),
     *   'license_key'  => string (optional),
     *   'expires_at'   => 'Y-m-d H:i:s' or null (optional),
     *   'status'       => 'active' (optional),
     * ]
     */
    public static function grant( int $wp_user_id, array $args ): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cfc_customer_licenses';

        $plan        = sanitize_key( $args['plan'] ?? 'starter' );
        $max         = isset( $args['max_projects'] )
                        ? (int) $args['max_projects']
                        : ( self::PLAN_LIMITS[ $plan ] ?? 1 );
        $license_key = sanitize_text_field( $args['license_key'] ?? '' );
        $expires_at  = ! empty( $args['expires_at'] ) ? $args['expires_at'] : null;
        $status      = sanitize_key( $args['status'] ?? 'active' );

        $existing = self::get( $wp_user_id );

        if ( $existing ) {
            // Update
            $result = (bool) $wpdb->update(
                $table,
                [
                    'plan'         => $plan,
                    'max_projects' => $max,
                    'license_key'  => $license_key,
                    'expires_at'   => $expires_at,
                    'status'       => $status,
                ],
                [ 'wp_user_id' => $wp_user_id ],
                [ '%s', '%d', '%s', '%s', '%s' ],
                [ '%d' ]
            );

            if ( $result ) {
                self::sync_capabilities( $wp_user_id, $status );
            }

            return $result;
        }

        // Insert
        $result = (bool) $wpdb->insert(
            $table,
            [
                'wp_user_id'   => $wp_user_id,
                'plan'         => $plan,
                'max_projects' => $max,
                'license_key'  => $license_key,
                'expires_at'   => $expires_at,
                'status'       => $status,
            ],
            [ '%d', '%s', '%d', '%s', '%s', '%s' ]
        );

        if ( $result ) {
            self::sync_capabilities( $wp_user_id, 'active' );
        }

        return $result;
    }

    /**
     * Grant or revoke the cfc_manage_projects capability based on license status.
     * Called whenever a license is granted, updated, or suspended.
     */
    public static function sync_capabilities( int $wp_user_id, string $status ): void {
        $user = get_user_by( 'id', $wp_user_id );
        if ( ! $user ) return;

        if ( $status === 'active' ) {
            // Grant capabilities needed to use the CFC REST API as a customer
            $user->add_cap( 'cfc_manage_projects' );
            $user->add_cap( 'cfc_view_all_projects', false ); // can NOT see other users' projects
        } else {
            // Suspended / cancelled / expired — remove access
            $user->remove_cap( 'cfc_manage_projects' );
        }
    }

    /**
     * Suspend or cancel a license. Projects stay intact; customer just can't add new ones.
     */
    public static function suspend( int $wp_user_id, string $status = 'suspended' ): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cfc_customer_licenses';

        $result = (bool) $wpdb->update(
            $table,
            [ 'status' => $status ],
            [ 'wp_user_id' => $wp_user_id ],
            [ '%s' ],
            [ '%d' ]
        );

        if ( $result ) {
            self::sync_capabilities( $wp_user_id, $status );
        }

        return $result;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Human-readable plan label.
     */
    public static function plan_label( string $plan ): string {
        return match( $plan ) {
            'starter' => 'Starter',
            'pro'     => 'Pro',
            'agency'  => 'Agency',
            'manual'  => 'Custom',
            default   => ucfirst( $plan ),
        };
    }

    /**
     * Human-readable project limit.
     */
    public static function limit_label( int $max ): string {
        return $max === -1 ? 'Unlimited' : (string) $max;
    }

    /**
     * Full status summary for a user — used in dashboard and admin column.
     */
    public static function summary( int $wp_user_id ): array {
        $license = self::get( $wp_user_id );

        if ( ! $license ) {
            return [
                'has_license'   => false,
                'plan'          => '',
                'plan_label'    => 'No license',
                'status'        => 'none',
                'max_projects'  => 0,
                'used_projects' => 0,
                'can_add'       => false,
                'expires_at'    => null,
            ];
        }

        $used = self::count_projects( $wp_user_id );
        $error = '';
        $can   = self::can_add_project( $wp_user_id, $error );

        return [
            'has_license'   => true,
            'plan'          => $license['plan'],
            'plan_label'    => self::plan_label( $license['plan'] ),
            'status'        => $license['status'],
            'max_projects'  => (int) $license['max_projects'],
            'used_projects' => $used,
            'can_add'       => $can,
            'limit_error'   => $error,
            'expires_at'    => $license['expires_at'],
        ];
    }
}
