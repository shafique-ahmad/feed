<?php
/**
 * Login template — used by [cfc_login] shortcode.
 * Variables: $redirect (string), $error (string)
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="cfcp-auth-wrap">
  <div class="cfcp-auth-box">
    <div class="cfcp-auth-brand">
      <span class="cfcp-auth-logo">⚡</span>
      <span class="cfcp-auth-brand-name">Feedl</span>
    </div>
    <h2 class="cfcp-auth-title">Welcome back</h2>
    <p class="cfcp-auth-sub">Sign in to your dashboard</p>

    <?php if ( $error ) : ?>
      <div class="cfcp-notice cfcp-notice--error"><?php echo esc_html( $error ); ?></div>
    <?php endif; ?>

    <form class="cfcp-auth-form" method="post" action="">
      <?php wp_nonce_field( 'cfcp_login' ); ?>
      <input type="hidden" name="cfcp_action" value="login">
      <input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect ); ?>">

      <label class="cfcp-label" for="cfcp-login-email">Email address</label>
      <input class="cfcp-input" type="email" id="cfcp-login-email" name="log" required autofocus placeholder="you@example.com">

      <label class="cfcp-label" for="cfcp-login-pass">Password</label>
      <div class="cfcp-input-wrap">
        <input class="cfcp-input" type="password" id="cfcp-login-pass" name="pwd" required placeholder="••••••••">
      </div>

      <div class="cfcp-auth-row">
        <label class="cfcp-checkbox-label">
          <input type="checkbox" name="rememberme" value="forever"> Remember me
        </label>
        <a class="cfcp-auth-link" href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Forgot password?</a>
      </div>

      <button class="cfcp-btn cfcp-btn--primary cfcp-btn--full" type="submit">Sign in</button>
    </form>

    <p class="cfcp-auth-switch">
      Don't have an account?
      <a href="<?php echo esc_url( home_url('/register') ); ?>">Sign up free</a>
    </p>
  </div>
</div>
