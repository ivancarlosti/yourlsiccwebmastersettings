<?php
/**
 * Dual-load guard notice.
 *
 * The standalone ICC OpenID Connect Client plugin is now built into ICC
 * Webmaster Settings. When both are active the Webmaster half skips the OpenID
 * module (no duplicate menu entry, no duplicate authentication hooks) and shows
 * this notice instead.
 *
 * @package   ICC_Webmaster_Settings
 * @category  Admin
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Admin notice explaining that the standalone OpenID plugin must be removed.
 */
class ICC_Webmaster_Legacy_Notice
{
    /**
     * Has the notice been printed already?
     *
     * @var bool
     */
    protected static $printed = false;

    /**
     * Is the standalone OpenID plugin active?
     *
     * @return bool
     */
    public static function is_active()
    {
        return function_exists('icc_webmaster_legacy_openid_plugin_active')
            && icc_webmaster_legacy_openid_plugin_active();
    }

    /**
     * Build the notice HTML (empty when the standalone plugin is not active).
     *
     * @return string
     */
    public static function html()
    {
        if (self::$printed || !self::is_active())
            return '';

        self::$printed = true;

        $plugins_url = yourls_admin_url('plugins.php');

        return '<div class="error" style="border-left:4px solid #a33;padding:8px;margin:10px 0;background:#f8f8f8;">'
            . '<strong>ICC OpenID Connect Client is now built into ICC Webmaster Settings.</strong> '
            . 'Both plugins are active, so the built-in OpenID Connect page and login hooks are disabled to avoid '
            . 'duplicate menu entries and duplicate authentication hooks. '
            . '<a href="' . htmlspecialchars($plugins_url, ENT_QUOTES, 'UTF-8') . '">Deactivate the standalone '
            . 'ICC OpenID Connect Client plugin</a> and keep this one: your <code>icc_oidc_*</code> settings are kept.'
            . '</div>' . "\n";
    }

    /**
     * Print the notice.
     *
     * @return void
     */
    public static function render()
    {
        echo self::html();
    }
}
