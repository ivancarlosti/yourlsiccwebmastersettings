<?php
/**
 * Security: reCAPTCHA v3 on the login form and the built-in 2FA.
 *
 * Extracted unchanged from the original ICC Webmaster Settings monolith. The
 * 2FA admin block is rendered by the Webmaster Settings page through
 * admin_section_html().
 *
 * @package   ICC_Webmaster_Settings
 * @category  Security
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Login security features.
 */
class ICC_Webmaster_Security
{
    /**
     * Register the hooks.
     *
     * @return void
     */
    public static function bootstrap()
    {
        // reCAPTCHA v3.
        yourls_add_action('html_head', 'icc_recaptcha_v3_html_head');
        yourls_add_action('login_form_bottom', 'icc_recaptcha_v3_login_form');
        yourls_add_action('login_form_end', 'icc_recaptcha_v3_inject_script');
        yourls_add_action('pre_login_username_password', 'icc_recaptcha_v3_validation');

        // 2FA.
        yourls_add_action('login_form_bottom', 'icc_2fa_add_input');
        yourls_add_filter('is_valid_user', 'icc_2fa_validate');
    }

    /*
     * ------------------------------------------------------------------
     * reCAPTCHA v3
     * ------------------------------------------------------------------
     */

    /**
     * Load the reCAPTCHA script in the page head.
     *
     * @return void
     */
    public static function recaptcha_html_head()
    {
        if (!yourls_get_option('icc_recaptcha_enabled'))
            return;

        $site_key = yourls_get_option('icc_recaptcha_site_key');
        if ($site_key) {
            echo '<script src="https://www.google.com/recaptcha/api.js?render=' . htmlspecialchars($site_key, ENT_QUOTES) . '"></script>';
        }
    }

    /**
     * Add the token placeholder to the login form.
     *
     * @return void
     */
    public static function recaptcha_login_form()
    {
        if (!yourls_get_option('icc_recaptcha_enabled'))
            return;
        echo '<div id="recaptcha"></div>';
        echo '<input type="hidden" name="token" id="tokenInput">';
    }

    /**
     * Execute reCAPTCHA and fill the hidden token field.
     *
     * @return void
     */
    public static function recaptcha_inject_script()
    {
        if (!yourls_get_option('icc_recaptcha_enabled'))
            return;
        $site_key = yourls_get_option('icc_recaptcha_site_key');
        if ($site_key) {
            echo '<script>
            grecaptcha.ready(function() {
                grecaptcha.execute(\'' . htmlspecialchars($site_key, ENT_QUOTES) . '\', {action: \'submit\'}).then(function(token) {
                    document.getElementById(\'tokenInput\').value = token;
                });
            });
        </script>';
        }
    }

    /**
     * Validate the reCAPTCHA token before the password login is accepted.
     *
     * @return bool|void
     */
    public static function recaptcha_validation()
    {
        if (!yourls_get_option('icc_recaptcha_enabled'))
            return;

        $site_key = yourls_get_option('icc_recaptcha_site_key');
        $secret_key = yourls_get_option('icc_recaptcha_secret_key');

        if (empty($site_key) || empty($secret_key))
            return; // Should not happen if validation works, but safety net

        $token = isset($_POST['token']) ? $_POST['token'] : '';

        // call curl to POST request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.google.com/recaptcha/api/siteverify");
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(array('secret' => $secret_key, 'response' => $token)));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);
        $arrResponse = json_decode($response, true);

        // verify the response
        if (isset($arrResponse["success"]) && $arrResponse["success"] == '1' && isset($arrResponse["score"]) && $arrResponse["score"] >= 0.5) {
            // reCAPTCHA succeeded
            return true;
        } else {
            // reCAPTCHA failed
            yourls_login_screen($error_msg = 'reCAPTCHA verification failed');
            yourls_die('reCAPTCHA verification failed. Please try again.');
            return false;
        }
    }

    /*
     * ------------------------------------------------------------------
     * Two-factor authentication
     * ------------------------------------------------------------------
     */

    /**
     * Stored 2FA tokens, indexed by YOURLS login.
     *
     * @return array
     */
    protected static function tokens()
    {
        $tokens = json_decode(yourls_get_option('icc_2fa_tokens', '{}'), true);

        return is_array($tokens) ? $tokens : [];
    }

    /**
     * Save the 2FA token map.
     *
     * @param array $tokens Token map.
     *
     * @return void
     */
    protected static function save_tokens($tokens)
    {
        yourls_update_option('icc_2fa_tokens', json_encode($tokens));
    }

    /**
     * Handle the 2FA setup/verify/deactivate buttons.
     *
     * This keeps the original behaviour: the actions are posted by the
     * authenticated plugin page and are not part of the settings save.
     *
     * @return array{message:string,html:string} Message and HTML to render.
     */
    public static function admin_section_html()
    {
        $tokens = self::tokens();
        $user = defined('YOURLS_USER') ? YOURLS_USER : '';
        $user_2fa = isset($tokens[$user])
            ? $tokens[$user]
            : ['active' => false, 'secret' => '', 'type' => ''];
        $is_2fa_active = !empty($user_2fa['active']);

        // Handle 2FA Actions
        $twofa_message = '';
        if (isset($_POST['icc_2fa_activate'])) {
            $ga = new PHPGangsta_GoogleAuthenticator();
            $secret = $ga->createSecret();
            $tokens[$user] = [
                'active' => false,
                'secret' => $secret,
                'type' => 'otp'
            ];
            self::save_tokens($tokens);
            $user_2fa = $tokens[$user];
        } elseif (isset($_POST['icc_2fa_verify'])) {
            $token = isset($_POST['icc_2fa_token']) ? trim($_POST['icc_2fa_token']) : '';
            $ga = new PHPGangsta_GoogleAuthenticator();
            if ($ga->verifyCode($user_2fa['secret'], $token, 2)) {
                $tokens[$user]['active'] = true;
                self::save_tokens($tokens);
                $is_2fa_active = true;
                $twofa_message = '<p style="color:green;">2FA Activated successfully!</p>';
            } else {
                $twofa_message = '<p style="color:red;">Invalid token. Please try again.</p>';
            }
        } elseif (isset($_POST['icc_2fa_deactivate'])) {
            $tokens[$user]['active'] = false;
            $tokens[$user]['secret'] = '';
            self::save_tokens($tokens);
            $is_2fa_active = false;
            $twofa_message = '<p style="color:blue;">2FA Deactivated.</p>';
        }

        $twofa_html = '';
        if ($is_2fa_active) {
            $twofa_html = '<p>2FA is currently <strong>enabled</strong>.</p>
                       <form method="post">
                           <input type="submit" name="icc_2fa_deactivate" value="Deactivate 2FA" class="button" />
                       </form>';
        } else {
            if (isset($_POST['icc_2fa_activate']) || (isset($_POST['icc_2fa_verify']) && !$is_2fa_active)) {
                $ga = new PHPGangsta_GoogleAuthenticator();
                $qrCodeUrl = $ga->getQRCodeGoogleUrl('YOURLS (' . $user . ')', $user_2fa['secret']);
                $twofa_html = '<p>1. Scan this QR code with your Authenticator app (Google Authenticator, Authy, etc.):</p>
                           <p><img src="' . $qrCodeUrl . '" style="border:1px solid #ccc;" /></p>
                           <p>2. Enter the 6-digit code from the app to verify:</p>
                           <form method="post">
                               <input type="text" name="icc_2fa_token" size="6" maxlength="6" autocomplete="off" />
                               <input type="submit" name="icc_2fa_verify" value="Verify and Activate" class="button" />
                           </form>';
            } else {
                $twofa_html = '<p>2FA is currently <strong>disabled</strong>.</p>
                           <form method="post">
                               <input type="submit" name="icc_2fa_activate" value="Setup 2FA" class="button" />
                           </form>';
            }
        }

        return $twofa_message . $twofa_html;
    }

    /**
     * Add the 2FA token field to the login form.
     *
     * @return void
     */
    public static function add_login_input()
    {
        echo '<p>
        <label for="icc_2fa_otp">' . yourls__('2FA Token') . '</label><br />
        <input type="text" id="icc_2fa_otp" name="icc_2fa_otp" placeholder="' . yourls__('Leave empty if not enabled') . '" size="30" class="text" autocomplete="off" />
    </p>';
    }

    /**
     * Validate the 2FA token as part of YOURLS authentication.
     *
     * @param bool $is_valid Result of the password check.
     *
     * @return bool
     */
    public static function validate($is_valid)
    {
        // If user failed to properly authenticate, return
        if (!$is_valid) {
            return false;
        }

        // If cookies are set, we are already logged in OR if this is an API request, skip 2fa
        if (isset($_COOKIE[yourls_cookie_name()]) || yourls_is_API()) {
            return $is_valid;
        }

        $tokens = self::tokens();
        $user = defined('YOURLS_USER') ? YOURLS_USER : '';

        if (!isset($tokens[$user]) || empty($tokens[$user]['active'])) {
            // User has not enabled 2fa
            return $is_valid;
        }

        // User has enabled 2FA
        if (isset($tokens[$user]['type']) && $tokens[$user]['type'] == 'otp') {
            $token = isset($_REQUEST['icc_2fa_otp']) ? trim($_REQUEST['icc_2fa_otp']) : '';
            if (empty($token)) {
                return false;
            }

            $ga = new PHPGangsta_GoogleAuthenticator();
            if ($ga->verifyCode($tokens[$user]['secret'], $token, 2)) {
                return true;
            }
        }

        return false;
    }
}

/*
 * Legacy function names (kept for backwards compatibility).
 */
function icc_recaptcha_v3_html_head()
{
    ICC_Webmaster_Security::recaptcha_html_head();
}

function icc_recaptcha_v3_login_form()
{
    ICC_Webmaster_Security::recaptcha_login_form();
}

function icc_recaptcha_v3_inject_script()
{
    ICC_Webmaster_Security::recaptcha_inject_script();
}

function icc_recaptcha_v3_validation()
{
    return ICC_Webmaster_Security::recaptcha_validation();
}

function icc_2fa_add_input()
{
    ICC_Webmaster_Security::add_login_input();
}

function icc_2fa_validate($is_valid)
{
    return ICC_Webmaster_Security::validate($is_valid);
}
