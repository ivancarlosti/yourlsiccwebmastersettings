<?php
/**
 * Branding: logo, title, footer, favicon lines and custom CSS.
 *
 * Extracted unchanged from the original ICC Webmaster Settings monolith. The
 * legacy global function names are kept as thin wrappers so existing
 * `yourls_remove_filter()` calls and custom snippets keep working.
 *
 * @package   ICC_Webmaster_Settings
 * @category  Branding
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Branding hooks for the YOURLS admin and login screens.
 */
class ICC_Webmaster_Branding
{
    /**
     * Register the hooks.
     *
     * @return void
     */
    public static function bootstrap()
    {
        yourls_add_filter('pre_html_logo', 'icc_hideoriginallogo');
        yourls_add_filter('html_logo', 'icc_logo');
        yourls_add_filter('html_title', 'icc_change_title');
        yourls_add_filter('html_footer_text', 'icc_change_footer');
        yourls_add_filter('shunt_html_favicon', 'icc_plugin_favicon');
        yourls_add_action('html_head', 'icc_print_custom_css');
    }

    /**
     * Hide the original logo (closed by icc_logo()).
     *
     * @return void
     */
    public static function hide_original_logo()
    {
        echo '<span id="hideYourlsLogo" style="display:none">';
    }

    /**
     * Print the custom logo.
     *
     * @return void
     */
    public static function logo()
    {
        echo '</span>';
        echo '<h1 id="yourls.logo">';
        echo '<a href="' . yourls_admin_url('index.php') . '" title="' . yourls_get_option('icc_logo_imageurl_title') . '"><span>';
        echo '<img src="' . yourls_get_option('icc_logo_imageurl') . '" alt="' . yourls_get_option('icc_logo_imageurl_tag') . '" title="' . yourls_get_option('icc_logo_imageurl_title') . '" border="0" style="border: 0px; max-width: 100px;" /></a>';
        echo '</h1>';
    }

    /**
     * Replace the title with the configured one.
     *
     * @param string $value Default title.
     *
     * @return string
     */
    public static function change_title($value)
    {
        $custom = yourls_get_option('icc_title_custom');
        if ($custom !== '')
            return $custom;
        return $value;
    }

    /**
     * Replace the footer text with the configured one.
     *
     * @param string $value Default footer.
     *
     * @return string
     */
    public static function change_footer($value)
    {
        $custom_footer = yourls_get_option('icc_footer_text');
        if (!empty($custom_footer))
            return $custom_footer;
        return $value;
    }

    /**
     * Output the favicon lines, when configured.
     *
     * @return bool
     */
    public static function favicon()
    {
        $opts = [
            'favicon_icon32' => yourls_get_option('favicon_icon32'),
            'favicon_icon16' => yourls_get_option('favicon_icon16'),
            'favicon_shortcut_icon' => yourls_get_option('favicon_shortcut_icon'),
        ];
        if (!empty($opts['favicon_icon32'])) {
            echo '<link rel="icon" type="image/png" sizes="32x32" href="' . htmlspecialchars($opts['favicon_icon32'], ENT_QUOTES | ENT_HTML5) . '">' . "\n";
        }
        if (!empty($opts['favicon_icon16'])) {
            echo '<link rel="icon" type="image/png" sizes="16x16" href="' . htmlspecialchars($opts['favicon_icon16'], ENT_QUOTES | ENT_HTML5) . '">' . "\n";
        }
        if (!empty($opts['favicon_shortcut_icon'])) {
            echo '<link rel="shortcut icon" href="' . htmlspecialchars($opts['favicon_shortcut_icon'], ENT_QUOTES | ENT_HTML5) . '">' . "\n";
        }
        return true;
    }

    /**
     * Output the custom CSS, when configured.
     *
     * @return void
     */
    public static function print_custom_css()
    {
        $css = yourls_get_option('icc_custom_css');
        if ($css !== false && trim($css) !== '') {
            echo "<style>\n" . $css . "\n</style>\n";
        }
    }
}

/*
 * Legacy function names (kept for backwards compatibility).
 */
function icc_hideoriginallogo()
{
    ICC_Webmaster_Branding::hide_original_logo();
}

function icc_logo()
{
    ICC_Webmaster_Branding::logo();
}

function icc_change_title($value)
{
    return ICC_Webmaster_Branding::change_title($value);
}

function icc_change_footer($value)
{
    return ICC_Webmaster_Branding::change_footer($value);
}

function icc_plugin_favicon()
{
    return ICC_Webmaster_Branding::favicon();
}

function icc_print_custom_css()
{
    ICC_Webmaster_Branding::print_custom_css();
}
