<?php
/**
 * Interface tweaks: share button, custom keyword characters, lowercase, protocols.
 *
 * Extracted unchanged from the original ICC Webmaster Settings monolith.
 *
 * @package   ICC_Webmaster_Settings
 * @category  Interface
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Optional changes to the YOURLS interface and link handling.
 */
class ICC_Webmaster_Interface
{
    /**
     * Register the hooks, according to the stored options.
     *
     * @return void
     */
    public static function bootstrap()
    {
        // Allow dash and underscore in custom short URLs.
        if (yourls_get_option('icc_allow_dash_underscore_enabled')) {
            yourls_add_filter('get_shorturl_charset', 'icc_custom_shorturl_charset');
            yourls_add_filter('get_shorturl_charset_regex', 'icc_custom_shorturl_charset_regex');
        }

        // Force lowercase.
        if (yourls_get_option('icc_force_lowercase_enabled')) {
            // Redirection: http://sho.rt/ABC first converted to http://sho.rt/abc
            yourls_add_filter('get_request', 'icc_break_the_web_lowercase');

            // Short URL creation: custom keyword 'ABC' converted to 'abc'
            yourls_add_action('add_new_link_custom_keyword', 'icc_break_the_web_add_filter');

            // Force random keywords to be lowercase
            yourls_add_filter('random_keyword', 'icc_break_the_web_lowercase');
        }

        // Remove Share functionality.
        if (yourls_get_option('icc_remove_share_enabled')) {
            // Dump the Share button
            yourls_add_filter('table_add_row_action_array', 'icc_rmv_row_action_share');
            // No Share Box either
            yourls_add_filter('shunt_share_box', 'icc_shunt_share_box');
        }

        // Custom protocols.
        if (yourls_get_option('icc_allow_other_protocols_enabled')) {
            yourls_add_filter('kses_allowed_protocols', 'icc_custom_protocols_allowed');
        }
    }

    /**
     * Extend the short URL charset with dash and underscore.
     *
     * @param string $charset Charset.
     *
     * @return string
     */
    public static function shorturl_charset($charset)
    {
        return $charset . '-_';
    }

    /**
     * Extend the short URL charset regex with dash and underscore.
     *
     * @param string $pattern Pattern.
     *
     * @return string
     */
    public static function shorturl_charset_regex($pattern)
    {
        return $pattern . '|[-_]';
    }

    /**
     * Lowercase a keyword.
     *
     * @param string $keyword Keyword.
     *
     * @return string
     */
    public static function lowercase($keyword)
    {
        return strtolower($keyword);
    }

    /**
     * Let custom keywords keep uppercase characters before lowercasing them.
     *
     * @return void
     */
    public static function add_lowercase_filters()
    {
        yourls_add_filter('get_shorturl_charset', 'icc_break_the_web_add_uppercase');
        yourls_add_filter('custom_keyword', 'icc_break_the_web_lowercase');
    }

    /**
     * Extend the charset with uppercase characters.
     *
     * @param string $charset Charset.
     *
     * @return string
     */
    public static function add_uppercase($charset)
    {
        return $charset . strtoupper($charset);
    }

    /**
     * Remove the share action from the row action list.
     *
     * @param array $links Row actions.
     *
     * @return array
     */
    public static function remove_share_action($links)
    {
        if (array_key_exists('share', $links))
            unset($links['share']);

        return $links;
    }

    /**
     * Short-circuit the share box.
     *
     * @param mixed $shunt Shunt value.
     *
     * @return bool
     */
    public static function shunt_share_box($shunt)
    {
        return true;
    }

    /**
     * Add the configured protocols to the kses allow list.
     *
     * @param array $protocols Allowed protocols.
     *
     * @return array
     */
    public static function allowed_protocols($protocols)
    {
        // Get custom protocols list from option
        $custom_protocols_text = yourls_get_option('icc_custom_protocols');
        if ($custom_protocols_text === false) {
            $custom_protocols_text = "ms-settings:\nsteam:\nmailto:\ntel:";
        }

        // Parse protocols (one per line, strip whitespace, keep non-empty)
        $lines = explode("\n", $custom_protocols_text);
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                // Ensure protocol ends with : (or ://) as required by kses
                // kses expects protocols like 'http://' or 'mailto:' (with colon)
                if (substr($line, -1) !== ':') {
                    $line .= ':';
                }
                // Add to allowed protocols
                $protocols[] = $line;
            }
        }

        return $protocols;
    }
}

/*
 * Legacy function names (kept for backwards compatibility).
 */
function icc_custom_shorturl_charset($charset)
{
    return ICC_Webmaster_Interface::shorturl_charset($charset);
}

function icc_custom_shorturl_charset_regex($pattern)
{
    return ICC_Webmaster_Interface::shorturl_charset_regex($pattern);
}

function icc_break_the_web_lowercase($keyword)
{
    return ICC_Webmaster_Interface::lowercase($keyword);
}

function icc_break_the_web_add_filter()
{
    ICC_Webmaster_Interface::add_lowercase_filters();
}

function icc_break_the_web_add_uppercase($charset)
{
    return ICC_Webmaster_Interface::add_uppercase($charset);
}

function icc_rmv_row_action_share($links)
{
    return ICC_Webmaster_Interface::remove_share_action($links);
}

function icc_shunt_share_box($shunt)
{
    return ICC_Webmaster_Interface::shunt_share_box($shunt);
}

function icc_custom_protocols_allowed($protocols)
{
    return ICC_Webmaster_Interface::allowed_protocols($protocols);
}
