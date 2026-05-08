<?php
/**
 * Register template — used by [cfc_register] shortcode.
 * Variables: $error (string), $success (string)
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="cfcp-auth-wrap">
  <div class="cfcp-auth-box">
    <div class="cfcp-auth-brand">
      <span class="cfcp-auth-logo">⚡</span>
      <span class="cfcp-auth-brand-name">Feedl</span>
    </div>
    <h2 class="cfcp-auth-title">Create your account</h2>
    <p class="cfcp-auth-sub">Start collecting client feedback today</p>

    <?php if ( $error ) : ?>
      <div class="cfcp-notice cfcp-notice--error"><?php echo esc_html( $error ); ?></div>
    <?php endif; ?>
    <?php if ( $success ) : ?>
      <div class="cfcp-notice cfcp-notice--success"><?php echo esc_html( $success ); ?></div>
    <?php endif; ?>

    <?php if ( ! $success ) : ?>
    <form class="cfcp-auth-form" method="post" action="">
      <?php wp_nonce_field( 'cfcp_register' ); ?>
      <input type="hidden" name="cfcp_action" value="register">

      <div class="cfcp-auth-row cfcp-auth-row--fields">
        <div>
          <label class="cfcp-label" for="cfcp-reg-fname">First name</label>
          <input class="cfcp-input" type="text" id="cfcp-reg-fname" name="first_name" required placeholder="Jan">
        </div>
        <div>
          <label class="cfcp-label" for="cfcp-reg-lname">Last name</label>
          <input class="cfcp-input" type="text" id="cfcp-reg-lname" name="last_name" placeholder="de Vries">
        </div>
      </div>

      <label class="cfcp-label" for="cfcp-reg-email">Email address</label>
      <input class="cfcp-input" type="email" id="cfcp-reg-email" name="user_email" required autofocus placeholder="you@example.com">

      <label class="cfcp-label" for="cfcp-reg-pass">Password</label>
      <input class="cfcp-input" type="password" id="cfcp-reg-pass" name="user_pass" required placeholder="At least 8 characters" minlength="8">

      <label class="cfcp-label" for="cfcp-reg-pass2">Confirm password</label>
      <input class="cfcp-input" type="password" id="cfcp-reg-pass2" name="user_pass2" required placeholder="Repeat password">

      <label class="cfcp-checkbox-label" style="margin-top:4px">
        <input type="checkbox" name="agree_terms" required>
        I agree to the <a class="cfcp-auth-link" href="<?php echo esc_url( home_url('/terms') ); ?>" target="_blank">Terms of Service</a>
        and <a class="cfcp-auth-link" href="<?php echo esc_url( home_url('/privacy') ); ?>" target="_blank">Privacy Policy</a>
      </label>

      <button class="cfcp-btn cfcp-btn--primary cfcp-btn--full" type="submit">Create account</button>
    </form>
    <?php endif; ?>

    <p class="cfcp-auth-switch">
      Already have an account?
      <a href="<?php echo esc_url( home_url('/login') ); ?>">Sign in</a>
    </p>
  </div>
</div>
