<?php
/**
 * Customer portal dashboard template — full advanced version.
 * Variables: $user_id (int), $summary (array from CFCP_License::summary())
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'cfcp_limit_error_message' ) ) {
    function cfcp_limit_error_message( array $summary ): string {
        return match( $summary['limit_error'] ?? '' ) {
            'limit_reached'     => "You've used all {$summary['max_projects']} of your allowed projects.",
            'license_suspended' => 'Your license is suspended.',
            'license_expired'   => 'Your license has expired.',
            'no_license'        => 'No active license found.',
            default             => 'Cannot add more projects.',
        };
    }
}

$user       = wp_get_current_user();
$plan_label = $summary['plan_label'];
$status     = $summary['status'];
$used       = $summary['used_projects'];
$max        = $summary['max_projects'];
$can_add    = $summary['can_add'];
$expires    = $summary['expires_at'];
$avatar_url = get_avatar_url( $user_id, [ 'size' => 80 ] );

$orders = [];
if ( function_exists( 'wc_get_orders' ) ) {
    $orders = wc_get_orders( [ 'customer' => $user_id, 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC' ] );
}
?>
<div class="cfcp-app-wrap">
<div class="cfcp-app" id="cfcp-app">

  <!-- SIDEBAR -->
  <aside class="cfcp-sidebar" id="cfcp-sidebar">
    <div class="cfcp-sidebar__brand">
      <span class="cfcp-sidebar__logo">⚡</span>
      <span class="cfcp-sidebar__name">Feedl</span>
    </div>
    <nav class="cfcp-nav">
      <a class="cfcp-nav__item cfcp-nav__item--active" data-view="projects" href="#projects">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
        Projects
      </a>
      <a class="cfcp-nav__item" data-view="orders" href="#orders">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2"/></svg>
        Orders
      </a>
      <a class="cfcp-nav__item" data-view="account" href="#account">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        Account
      </a>
    </nav>
    <div class="cfcp-sidebar__license">
      <span class="cfcp-badge cfcp-badge--<?php echo esc_attr( $summary['plan'] ); ?>"><?php echo esc_html( $plan_label ); ?></span>
      <span class="cfcp-sidebar__license-used"><?php echo $used; ?>/<?php echo $max === -1 ? '∞' : $max; ?> projects</span>
    </div>
    <div class="cfcp-sidebar__user">
      <img class="cfcp-sidebar__avatar" src="<?php echo esc_url( $avatar_url ); ?>" alt="">
      <div class="cfcp-sidebar__user-info">
        <span class="cfcp-sidebar__user-name"><?php echo esc_html( $user->display_name ); ?></span>
        <a class="cfcp-sidebar__logout" href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>">Log out</a>
      </div>
    </div>
  </aside>

  <!-- MAIN -->
  <main class="cfcp-main" id="cfcp-main">

    <!-- Mobile topbar -->
    <div class="cfcp-topbar">
      <button class="cfcp-topbar__menu" id="cfcp-menu-toggle">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <span class="cfcp-topbar__title" id="cfcp-page-title">Projects</span>
    </div>

    <!-- ── VIEW: PROJECTS ─────────────────────────────────────── -->
    <div class="cfcp-view cfcp-view--active" id="view-projects">
      <div class="cfcp-view__header">
        <div>
          <h2 class="cfcp-view__title">My Projects</h2>
          <p class="cfcp-view__sub">Manage your client feedback projects</p>
        </div>
        <?php if ( $can_add ) : ?>
          <button class="cfcp-btn cfcp-btn--primary" id="cfcp-add-project-btn">+ Add Project</button>
        <?php else : ?>
          <button class="cfcp-btn cfcp-btn--primary cfcp-btn--disabled" disabled title="<?php echo esc_attr( cfcp_limit_error_message( $summary ) ); ?>">+ Add Project</button>
        <?php endif; ?>
      </div>

      <!-- License bar -->
      <?php if ( $summary['has_license'] ) : ?>
      <div class="cfcp-license-bar">
        <div class="cfcp-license-bar__left">
          <span class="cfcp-badge cfcp-badge--<?php echo esc_attr( $summary['plan'] ); ?>"><?php echo esc_html( $plan_label ); ?></span>
          <span class="cfcp-license-bar__status cfcp-license-bar__status--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span>
        </div>
        <div class="cfcp-license-bar__usage">
          <span class="cfcp-license-bar__label">Projects:</span>
          <div class="cfcp-usage-bar">
            <div class="cfcp-usage-bar__track">
              <?php $pct = $max > 0 ? min(100, round(($used / $max) * 100)) : 0; ?>
              <div class="cfcp-usage-bar__fill <?php echo $pct >= 100 ? 'cfcp-usage-bar__fill--full' : ($pct >= 80 ? 'cfcp-usage-bar__fill--warning' : ''); ?>"
                   style="width:<?php echo $max === -1 ? '20' : $pct; ?>%"></div>
            </div>
            <span class="cfcp-usage-bar__count"><?php echo $used; ?> / <?php echo $max === -1 ? '∞' : $max; ?></span>
          </div>
        </div>
        <div class="cfcp-license-bar__expires">
          <?php if ( $expires ) : ?>
            Expires: <strong><?php echo esc_html( date('d M Y', strtotime($expires)) ); ?></strong>
          <?php else : ?>
            <span style="color:#16a34a;font-weight:600">✓ Lifetime</span>
          <?php endif; ?>
        </div>
      </div>
      <?php else : ?>
      <div class="cfcp-notice cfcp-notice--warning">No active license. <a href="mailto:support@feedl.nl">Contact support</a>.</div>
      <?php endif; ?>

      <?php if ( ! $can_add && $summary['has_license'] && $status !== 'active' ) : ?>
      <div class="cfcp-notice cfcp-notice--warning">
        <?php echo esc_html( cfcp_limit_error_message( $summary ) ); ?>
        <a href="<?php echo esc_url( home_url('/pricing') ); ?>">Upgrade your plan →</a>
      </div>
      <?php elseif ( ! $can_add && $summary['has_license'] && $status === 'active' && ($summary['limit_error'] ?? '') === 'limit_reached' ) : ?>
      <div class="cfcp-notice cfcp-notice--warning">
        <?php echo esc_html( cfcp_limit_error_message( $summary ) ); ?>
        <a href="<?php echo esc_url( home_url('/pricing') ); ?>">Upgrade your plan →</a>
      </div>
      <?php endif; ?>

      <!-- Projects grid (JS rendered) -->
      <div id="cfcp-projects-section">
        <div class="cfcp-loading" id="cfcp-loading"><span class="cfcp-spinner"></span> Loading your projects…</div>
        <div class="cfcp-projects-grid" id="cfcp-projects-grid" style="display:none"></div>
        <div class="cfcp-empty" id="cfcp-empty" style="display:none">
          <svg width="48" height="48" fill="none" stroke="#cbd5e1" stroke-width="1.5" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
          <p>No projects yet.</p>
          <?php if ( $can_add ) : ?>
          <button class="cfcp-btn cfcp-btn--primary" onclick="document.getElementById('cfcp-add-project-btn').click()">Add your first project</button>
          <?php endif; ?>
        </div>
      </div>

      <!-- FEEDBACK PANEL (replaces grid when project opened) -->
      <div class="cfcp-feedback-panel" id="cfcp-feedback-panel" style="display:none">
        <div class="cfcp-feedback-panel__header">
          <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" id="cfcp-back-btn">← Back</button>
          <span class="cfcp-feedback-panel__project-name" id="cfcp-panel-project-name"></span>
          <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" id="cfcp-show-setup-btn">⚙ Setup</button>
        </div>
        <!-- Filters -->
        <div class="cfcp-filters">
          <div class="cfcp-filter-tabs" id="cfcp-status-filters">
            <button class="cfcp-filter-tab cfcp-filter-tab--active" data-status="">All</button>
            <button class="cfcp-filter-tab" data-status="open">Open</button>
            <button class="cfcp-filter-tab" data-status="in_progress">In Progress</button>
            <button class="cfcp-filter-tab" data-status="review">Review</button>
            <button class="cfcp-filter-tab" data-status="resolved">Resolved</button>
          </div>
          <div class="cfcp-filters__right">
            <select class="cfcp-select" id="cfcp-priority-filter">
              <option value="">All priorities</option>
              <option value="critical">🔴 Critical</option>
              <option value="high">🟠 High</option>
              <option value="medium">🟡 Medium</option>
              <option value="low">🟢 Low</option>
            </select>
            <input class="cfcp-input cfcp-input--sm" type="search" id="cfcp-search-input" placeholder="Search…">
          </div>
        </div>
        <!-- Split: list + detail -->
        <div class="cfcp-feedback-split">
          <div class="cfcp-feedback-list" id="cfcp-feedback-list">
            <div class="cfcp-loading" id="cfcp-feedback-loading"><span class="cfcp-spinner"></span></div>
          </div>
          <div class="cfcp-feedback-detail" id="cfcp-feedback-detail">
            <div class="cfcp-feedback-detail__placeholder">
              <svg width="40" height="40" fill="none" stroke="#cbd5e1" stroke-width="1.5" viewBox="0 0 24 24"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
              <p>Select an item to view details</p>
            </div>
          </div>
        </div>
      </div>

      <!-- SETUP PANEL -->
      <div class="cfcp-setup-panel" id="cfcp-setup-panel" style="display:none">
        <div class="cfcp-setup-panel__header">
          <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" id="cfcp-setup-back-btn">← Back to feedback</button>
          <h3>Connector Setup — <span id="cfcp-setup-project-name"></span></h3>
        </div>
        <div class="cfcp-setup-steps">
          <div class="cfcp-setup-step">
            <div class="cfcp-setup-step__num">1</div>
            <div class="cfcp-setup-step__content">
              <h4>Install the Connector Plugin</h4>
              <p>Download and install the <strong>CFC Client Connector</strong> on your client's WordPress site.</p>
              <a class="cfcp-btn cfcp-btn--primary cfcp-btn--sm" href="<?php echo esc_url( home_url('/get-plugin') ); ?>" target="_blank">Download Plugin</a>
            </div>
          </div>
          <div class="cfcp-setup-step">
            <div class="cfcp-setup-step__num">2</div>
            <div class="cfcp-setup-step__content">
              <h4>Enter your Agency URL</h4>
              <p>In the connector plugin settings, set the Agency URL to:</p>
              <div class="cfcp-copy-row">
                <code class="cfcp-code"><?php echo esc_html( home_url() ); ?></code>
                <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm cfcp-copy-btn" data-copy="<?php echo esc_attr( home_url() ); ?>">Copy</button>
              </div>
            </div>
          </div>
          <div class="cfcp-setup-step">
            <div class="cfcp-setup-step__num">3</div>
            <div class="cfcp-setup-step__content">
              <h4>Enter your Project Token</h4>
              <p>Paste this unique token for <strong id="cfcp-setup-project-name2"></strong>:</p>
              <div class="cfcp-copy-row">
                <code class="cfcp-code cfcp-code--token" id="cfcp-setup-token">Loading…</code>
                <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm cfcp-copy-btn" id="cfcp-copy-token-btn">Copy</button>
              </div>
            </div>
          </div>
          <div class="cfcp-setup-step">
            <div class="cfcp-setup-step__num">4</div>
            <div class="cfcp-setup-step__content">
              <h4>Test it</h4>
              <p>After saving in the connector, visit your client's site with <code>?feedback_mode=TOKEN</code> appended to the URL to activate the overlay.</p>
              <button class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" id="cfcp-test-connection-btn">Test Connection</button>
              <span id="cfcp-test-result" style="margin-left:10px;font-size:13px"></span>
            </div>
          </div>
        </div>
      </div>

    </div><!-- /view-projects -->

    <!-- ── VIEW: ORDERS ──────────────────────────────────────── -->
    <div class="cfcp-view" id="view-orders">
      <div class="cfcp-view__header">
        <div><h2 class="cfcp-view__title">Orders</h2><p class="cfcp-view__sub">Purchase history and license</p></div>
      </div>
      <div class="cfcp-card-box">
        <div class="cfcp-card-box__header"><h3>Current License</h3></div>
        <div class="cfcp-card-box__body">
          <?php if ( $summary['has_license'] ) : ?>
          <div class="cfcp-detail-grid">
            <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Plan</span><span class="cfcp-detail-item__value"><span class="cfcp-badge cfcp-badge--<?php echo esc_attr($summary['plan']); ?>"><?php echo esc_html($plan_label); ?></span></span></div>
            <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Status</span><span class="cfcp-detail-item__value" style="color:<?php echo $status==='active'?'#16a34a':'#ef4444'; ?>;font-weight:600"><?php echo esc_html(ucfirst($status)); ?></span></div>
            <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Projects</span><span class="cfcp-detail-item__value"><?php echo $used; ?> / <?php echo $max===-1?'Unlimited':$max; ?></span></div>
            <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Expires</span><span class="cfcp-detail-item__value"><?php echo $expires ? esc_html(date('d M Y', strtotime($expires))) : '<span style="color:#16a34a">Lifetime</span>'; ?></span></div>
          </div>
          <div style="margin-top:20px;padding-top:20px;border-top:1px solid #f1f5f9;display:flex;gap:10px;flex-wrap:wrap">
            <a class="cfcp-btn cfcp-btn--primary" href="<?php echo esc_url(home_url('/pricing')); ?>">Upgrade Plan</a>
            <a class="cfcp-btn cfcp-btn--ghost" href="mailto:support@feedl.nl?subject=License+inquiry">Contact Support</a>
          </div>
          <?php else : ?>
          <div class="cfcp-notice cfcp-notice--warning">No license found. <a href="<?php echo esc_url(home_url('/pricing')); ?>">Purchase a plan →</a></div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ( ! empty( $orders ) ) : ?>
      <div class="cfcp-card-box" style="margin-top:20px">
        <div class="cfcp-card-box__header"><h3>Order History</h3></div>
        <div class="cfcp-card-box__body" style="padding:0">
          <table class="cfcp-table">
            <thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Total</th><th></th></tr></thead>
            <tbody>
            <?php foreach ( $orders as $order ) : ?>
            <tr>
              <td><strong>#<?php echo (int) $order->get_id(); ?></strong></td>
              <td><?php echo esc_html( $order->get_date_created()->date('d M Y') ); ?></td>
              <td><span class="cfcp-order-status cfcp-order-status--<?php echo esc_attr($order->get_status()); ?>"><?php echo esc_html( wc_get_order_status_name($order->get_status()) ); ?></span></td>
              <td><?php echo $order->get_formatted_order_total(); ?></td>
              <td><a class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" href="<?php echo esc_url($order->get_view_order_url()); ?>">View</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>
    </div><!-- /view-orders -->

    <!-- ── VIEW: ACCOUNT ────────────────────────────────────── -->
    <div class="cfcp-view" id="view-account">
      <div class="cfcp-view__header">
        <div><h2 class="cfcp-view__title">Account</h2><p class="cfcp-view__sub">Your profile and settings</p></div>
      </div>
      <div class="cfcp-account-grid">
        <div class="cfcp-card-box">
          <div class="cfcp-card-box__header"><h3>Profile</h3></div>
          <div class="cfcp-card-box__body">
            <div class="cfcp-profile-row">
              <img class="cfcp-profile-avatar" src="<?php echo esc_url($avatar_url); ?>" alt="">
              <div>
                <div style="font-weight:700;font-size:16px"><?php echo esc_html($user->display_name); ?></div>
                <div style="color:#64748b;font-size:14px"><?php echo esc_html($user->user_email); ?></div>
                <div style="color:#94a3b8;font-size:12px;margin-top:4px">Member since <?php echo esc_html(date('M Y', strtotime($user->user_registered))); ?></div>
              </div>
            </div>
            <div style="margin-top:20px;display:flex;gap:8px;flex-wrap:wrap">
              <a class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" href="<?php echo esc_url(get_edit_user_link()); ?>">Edit Profile</a>
              <a class="cfcp-btn cfcp-btn--ghost cfcp-btn--sm" href="<?php echo esc_url(wp_logout_url(home_url())); ?>" style="color:#ef4444">Log out</a>
            </div>
          </div>
        </div>

        <div class="cfcp-card-box">
          <div class="cfcp-card-box__header"><h3>License</h3></div>
          <div class="cfcp-card-box__body">
            <?php if ( $summary['has_license'] ) : ?>
            <div class="cfcp-detail-grid">
              <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Plan</span><span class="cfcp-detail-item__value"><span class="cfcp-badge cfcp-badge--<?php echo esc_attr($summary['plan']); ?>"><?php echo esc_html($plan_label); ?></span></span></div>
              <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Status</span><span class="cfcp-detail-item__value" style="color:<?php echo $status==='active'?'#16a34a':'#ef4444'; ?>;font-weight:600"><?php echo esc_html(ucfirst($status)); ?></span></div>
              <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Projects</span><span class="cfcp-detail-item__value"><?php echo $used; ?> of <?php echo $max===-1?'Unlimited':$max; ?></span></div>
              <div class="cfcp-detail-item"><span class="cfcp-detail-item__label">Expires</span><span class="cfcp-detail-item__value"><?php echo $expires ? esc_html(date('d M Y', strtotime($expires))) : '<span style="color:#16a34a">Lifetime</span>'; ?></span></div>
            </div>
            <div style="margin-top:16px"><a class="cfcp-btn cfcp-btn--primary cfcp-btn--sm" href="<?php echo esc_url(home_url('/pricing')); ?>">Upgrade</a></div>
            <?php else : ?>
            <div class="cfcp-notice cfcp-notice--warning">No license. <a href="<?php echo esc_url(home_url('/pricing')); ?>">Get started →</a></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="cfcp-card-box">
          <div class="cfcp-card-box__header"><h3>Quick Links</h3></div>
          <div class="cfcp-card-box__body" style="padding:8px">
            <a class="cfcp-quick-link" href="<?php echo esc_url(home_url('/pricing')); ?>"><span>💳</span> Pricing & Plans</a>
            <a class="cfcp-quick-link" href="mailto:support@feedl.nl"><span>📧</span> Email Support</a>
            <a class="cfcp-quick-link" href="<?php echo esc_url(home_url('/docs')); ?>"><span>📖</span> Documentation</a>
            <a class="cfcp-quick-link" href="<?php echo esc_url(wp_logout_url(home_url())); ?>"><span>🚪</span> Log out</a>
          </div>
        </div>
      </div>
    </div><!-- /view-account -->

  </main>
</div><!-- .cfcp-app -->

</div><!-- /.cfcp-app-wrap -->

<!-- ADD PROJECT MODAL -->
<div class="cfcp-modal" id="cfcp-add-modal" style="display:none" role="dialog">
  <div class="cfcp-modal__backdrop" id="cfcp-modal-backdrop"></div>
  <div class="cfcp-modal__box">
    <div class="cfcp-modal__header">
      <h3>Add New Project</h3>
      <button class="cfcp-modal__close" id="cfcp-modal-close">×</button>
    </div>
    <div class="cfcp-modal__body">
      <div id="cfcp-add-error" class="cfcp-notice cfcp-notice--error" style="display:none"></div>
      <label class="cfcp-label" for="cfcp-project-name">Project name <span class="cfcp-required">*</span></label>
      <input class="cfcp-input" type="text" id="cfcp-project-name" placeholder="Acme Corp website">
      <label class="cfcp-label" for="cfcp-project-url">Site URL <span class="cfcp-required">*</span></label>
      <input class="cfcp-input" type="url" id="cfcp-project-url" placeholder="https://client-site.com">
      <label class="cfcp-label" for="cfcp-project-desc">Description (optional)</label>
      <textarea class="cfcp-input cfcp-textarea" id="cfcp-project-desc" placeholder="Notes about this project…"></textarea>
    </div>
    <div class="cfcp-modal__footer">
      <button class="cfcp-btn cfcp-btn--ghost" id="cfcp-modal-cancel">Cancel</button>
      <button class="cfcp-btn cfcp-btn--primary" id="cfcp-modal-submit">Create Project</button>
    </div>
  </div>
</div>
