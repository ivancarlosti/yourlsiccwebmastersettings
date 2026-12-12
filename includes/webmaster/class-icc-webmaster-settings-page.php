<?php
/**
 * The "Webmaster Settings" admin page and its save handler.
 *
 * This is the original ICC Webmaster Settings page, moved out of plugin.php
 * unchanged: same slug, same option keys, same markup and same separate save
 * action (icc_submit).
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
 * Webmaster Settings page.
 */
class ICC_Webmaster_Settings_Page
{
    /**
     * Plugin page slug (kept from the original plugin).
     */
    const SLUG = 'icc_logo_title_footer_favicon_config';

    /**
     * Plugin page title (kept from the original plugin).
     */
    const TITLE = 'Webmaster Settings';

    /**
     * Register the page.
     *
     * @return void
     */
    public static function register()
    {
        yourls_register_plugin_page(self::SLUG, self::TITLE, array(__CLASS__, 'render'));
    }

    /**
     * Handle and display the page.
     *
     * @return void
     */
    public static function render()
    {
        // Handle the updater links (Check for updates / Dismiss) first.
        ICC_Github_Updater::handle_request(self::SLUG);

        // Save the settings and keep the feedback messages for display
        $save_notices_html = '';
        if (isset($_POST['icc_submit']))
            $save_notices_html = self::notices_html(self::update_option());

        // Options
        $icc_logo_imageurl = yourls_get_option('icc_logo_imageurl');
        $icc_logo_imageurl_tag = yourls_get_option('icc_logo_imageurl_tag');
        $icc_logo_imageurl_title = yourls_get_option('icc_logo_imageurl_title');
        $icc_title_custom = yourls_get_option('icc_title_custom');
        $icc_footer_text = yourls_get_option('icc_footer_text');
        if ($icc_footer_text === false)
            $icc_footer_text = '';
        $footer_text_escaped = htmlspecialchars($icc_footer_text);

        // Custom CSS option
        $icc_custom_css = yourls_get_option('icc_custom_css');
        if ($icc_custom_css === false)
            $icc_custom_css = '';
        $custom_css_escaped = htmlspecialchars($icc_custom_css);

        $defaults = [
            'favicon_icon32' => '',
            'favicon_icon16' => '',
            'favicon_shortcut_icon' => '',
        ];
        $favicon_options = [];
        foreach ($defaults as $key => $default_value) {
            $val = yourls_get_option($key);
            if ($val === false)
                $val = $default_value;
            $favicon_options[$key] = $val;
        }

        // reCAPTCHA options
        $icc_recaptcha_enabled = yourls_get_option('icc_recaptcha_enabled');
        $icc_recaptcha_site_key = yourls_get_option('icc_recaptcha_site_key');
        $icc_recaptcha_secret_key = yourls_get_option('icc_recaptcha_secret_key');

        $recaptcha_checked = $icc_recaptcha_enabled ? 'checked' : '';
        $escape_attr = function ($str) {
            return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5);
        };

        // Meta Redirect options
        $icc_mrdr_url_prefix = yourls_get_option('icc_mrdr_url_prefix');
        if ($icc_mrdr_url_prefix === false)
            $icc_mrdr_url_prefix = '.';

        $icc_mrdr_delay = yourls_get_option('icc_mrdr_delay');
        if ($icc_mrdr_delay === false || !is_numeric($icc_mrdr_delay) || (int) $icc_mrdr_delay < 0) {
            $icc_mrdr_delay = ICC_MRDR_DEFAULT_DELAY;
        }
        $escaped_delay = (int) $icc_mrdr_delay;

        // 302 Redirect options
        $icc_302_redirect_enabled = yourls_get_option('icc_302_redirect_enabled');
        $redirect_302_checked = $icc_302_redirect_enabled ? 'checked' : '';

        // Domain/Page Redirect options
        $icc_domain_redirect_enabled = yourls_get_option('icc_domain_redirect_enabled');
        $domain_redirect_checked = $icc_domain_redirect_enabled ? 'checked' : '';

        $icc_domain_redirect_code = yourls_get_option('icc_domain_redirect_code');
        if ($icc_domain_redirect_code === false || !in_array((int) $icc_domain_redirect_code, [301, 302], true)) {
            $icc_domain_redirect_code = ICC_DOMAIN_REDIRECT_DEFAULT_CODE;
        }
        $domain_redirect_code_301_selected = ((int) $icc_domain_redirect_code === 301) ? 'selected' : '';
        $domain_redirect_code_302_selected = ((int) $icc_domain_redirect_code === 302) ? 'selected' : '';

        $icc_domain_redirect_rules = yourls_get_option('icc_domain_redirect_rules');
        if ($icc_domain_redirect_rules === false)
            $icc_domain_redirect_rules = '';
        $domain_redirect_rules_escaped = htmlspecialchars($icc_domain_redirect_rules, ENT_QUOTES);

        // Tell the user when '/' cannot be routed through YOURLS, ie when the rules
        // cannot be applied to the domain root at all
        $domain_redirect_root_notice = '';
        if ($icc_domain_redirect_enabled) {
            $domain_redirect_root_status = ICC_Webmaster_Redirects::root_file_status();
            if ($domain_redirect_root_status === 'missing') {
                $domain_redirect_root_notice = '<p style="color:#a00;"><small><strong>Warning:</strong> the plugin could not create <code>index.php</code> in the YOURLS root (<code>'
                    . htmlspecialchars(ICC_Webmaster_Redirects::root_file()) . '</code>). Until that file exists, a request to the domain root is answered by the web server (usually a 403) and never reaches YOURLS, so the rules above cannot be applied to <code>/</code>. Create the file manually with the content shown in the plugin README (it loads <code>includes/load-yourls.php</code> and then calls <code>icc_domain_redirect_handle_root()</code>), or redirect the domain root at the web server level, and save this page again.</small></p>';
            } elseif ($domain_redirect_root_status === 'foreign') {
                $domain_redirect_root_notice = '<p style="color:#a00;"><small><strong>Note:</strong> <code>index.php</code> already exists in the YOURLS root and was not created by this plugin, so it was left untouched. If it is not a YOURLS front controller, requests to the domain root are not handled by YOURLS and the rules above cannot be applied to <code>/</code>.</small></p>';
            }
        }

        // Remove Share options
        $icc_remove_share_enabled = yourls_get_option('icc_remove_share_enabled');
        $remove_share_checked = $icc_remove_share_enabled ? 'checked' : '';

        // Allow Dash/Underscore options
        $icc_allow_dash_underscore_enabled = yourls_get_option('icc_allow_dash_underscore_enabled');
        $allow_dash_underscore_checked = $icc_allow_dash_underscore_enabled ? 'checked' : '';

        // Force Lowercase options
        $icc_force_lowercase_enabled = yourls_get_option('icc_force_lowercase_enabled');
        $force_lowercase_checked = $icc_force_lowercase_enabled ? 'checked' : '';

        // Allow Other Protocols options
        $icc_allow_other_protocols_enabled = yourls_get_option('icc_allow_other_protocols_enabled');
        $allow_other_protocols_checked = $icc_allow_other_protocols_enabled ? 'checked' : '';

        // Custom Protocols list
        $icc_custom_protocols = yourls_get_option('icc_custom_protocols');
        if ($icc_custom_protocols === false) {
            $icc_custom_protocols = "ms-settings:\nsteam:\nmailto:\ntel:";
        }
        $custom_protocols_escaped = htmlspecialchars($icc_custom_protocols, ENT_QUOTES);

        // 2FA block (handles its own setup/verify/deactivate forms)
        $twofa_html = ICC_Webmaster_Security::admin_section_html();

        // GitHub release notice (notify-only) and update check link.
        $update_notice_html = ICC_Github_Updater::notice_html();
        $check_updates_html = ICC_Github_Updater::check_link_html(self::SLUG);
        $legacy_html = ICC_Webmaster_Legacy_Notice::html();

        echo <<<HTML
<h2>Webmaster Settings</h2>
{$legacy_html}
{$update_notice_html}
<p><small>Installed version <strong>{$escape_attr(ICC_WEBMASTER_VERSION)}</strong> &middot; {$check_updates_html}</small></p>
{$save_notices_html}
<form method="post">
    <h3>Logo Settings</h3>
    <p><label for="icc_logo_imageurl" style="display: inline-block; width: 200px;">Image URL</label>
    <input type="text" id="icc_logo_imageurl" name="icc_logo_imageurl" value="{$escape_attr($icc_logo_imageurl)}" size="80" /></p>
    <p><label for="icc_logo_imageurl_tag" style="display: inline-block; width: 200px;">Image ALT tag</label>
    <input type="text" id="icc_logo_imageurl_tag" name="icc_logo_imageurl_tag" value="{$escape_attr($icc_logo_imageurl_tag)}" size="80" /></p>
    <p><label for="icc_logo_imageurl_title" style="display: inline-block; width: 200px;">Image Title</label>
    <input type="text" id="icc_logo_imageurl_title" name="icc_logo_imageurl_title" value="{$escape_attr($icc_logo_imageurl_title)}" size="80" /></p>

    <h3>Title Settings</h3>
    <p><label for="icc_title_custom" style="display: inline-block; width: 200px;">Custom Title</label>
    <input type="text" id="icc_title_custom" name="icc_title_custom" value="{$escape_attr($icc_title_custom)}" size="80" /></p>

    <h3>Footer Settings</h3>
    <p><label for="icc_footer_text" style="display: inline-block; width: 200px; vertical-align: top;">Footer Text (HTML allowed)</label>
    <textarea id="icc_footer_text" name="icc_footer_text" rows="5" cols="80" style="vertical-align: top;">{$footer_text_escaped}</textarea></p>

    <h3>Custom CSS</h3>
    <p><label for="icc_custom_css" style="display: inline-block; width: 200px; vertical-align: top;">Custom CSS<br>
	<span style="color:#666;font-size:90%;">(Enter raw CSS. It will be added inside a <code>&lt;style&gt;</code> tag.)</span></label>
    <textarea id="icc_custom_css" name="icc_custom_css" rows="5" cols="80" style="vertical-align: top;">{$custom_css_escaped}</textarea></p>

    <h3>Favicon Lines Settings</h3>
    <p><label for="favicon_icon32" style="display: inline-block; width: 200px;">Icon PNG 32x32 URL</label>
    <input type="text" id="favicon_icon32" name="favicon_icon32" value="{$escape_attr($favicon_options['favicon_icon32'])}" size="80" /></p>
    <p><label for="favicon_icon16" style="display: inline-block; width: 200px;">Icon PNG 16x16 URL</label>
    <input type="text" id="favicon_icon16" name="favicon_icon16" value="{$escape_attr($favicon_options['favicon_icon16'])}" size="80" /></p>
    <p><label for="favicon_shortcut_icon" style="display: inline-block; width: 200px;">Shortcut Icon (favicon.ico) URL</label>
    <input type="text" id="favicon_shortcut_icon" name="favicon_shortcut_icon" value="{$escape_attr($favicon_options['favicon_shortcut_icon'])}" size="80" /></p>

    <h3>reCAPTCHA v3 Settings</h3>
    <p>
        <label for="icc_recaptcha_enabled" style="display: inline-block; width: 200px;">Enable reCAPTCHA v3</label>
        <input type="checkbox" id="icc_recaptcha_enabled" name="icc_recaptcha_enabled" value="1" {$recaptcha_checked} />
    </p>
    <p><label for="icc_recaptcha_site_key" style="display: inline-block; width: 200px;">Site Key</label>
    <input type="text" id="icc_recaptcha_site_key" name="icc_recaptcha_site_key" value="{$escape_attr($icc_recaptcha_site_key)}" size="80" placeholder="Required if enabled" /></p>
    <p><label for="icc_recaptcha_secret_key" style="display: inline-block; width: 200px;">Secret Key</label>
    <input type="text" id="icc_recaptcha_secret_key" name="icc_recaptcha_secret_key" value="{$escape_attr($icc_recaptcha_secret_key)}" size="80" placeholder="Required if enabled" /></p>

    <h3>Meta Redirect Settings</h3>
    <p>
        <label for="icc_mrdr_url_prefix" style="display:inline-block; width:200px;">Redirect Prefix Character</label>
        <input type="text" id="icc_mrdr_url_prefix" name="icc_mrdr_url_prefix" value="{$escape_attr($icc_mrdr_url_prefix)}" maxlength="1" size="80" />
        <br><span style="padding-left: 205px;"><small>Single character prefix to trigger meta redirect. Default is a dot (.)</small></span>
    </p>
    <p>
        <label for="icc_mrdr_delay" style="display:inline-block; width:200px;">Redirect Delay (seconds)</label>
        <input type="number" id="icc_mrdr_delay" name="icc_mrdr_delay" value="{$escaped_delay}" min="0" step="1" size="80" />
        <br><span style="padding-left: 205px;"><small>Delay before redirecting. Default is 1 second. Use 0 for immediate redirect.</small></span>
    </p>

    <h3>Redirect Code Settings</h3>
    <p>
        <label for="icc_302_redirect_enabled" style="display: inline-block; width: 200px;">Force 302 Redirect</label>
        <input type="checkbox" id="icc_302_redirect_enabled" name="icc_302_redirect_enabled" value="1" {$redirect_302_checked} />
        <br><span style="padding-left: 205px;"><small>Use 302 (Temporary) instead of 301 (Permanent) for standard short URL redirects. Domain &amp; Page Redirects keep the code configured below.</small></span>
    </p>

    <h3>Domain &amp; Page Redirect Settings</h3>
    <p>
        <label for="icc_domain_redirect_enabled" style="display: inline-block; width: 200px;">Enable Domain Redirects</label>
        <input type="checkbox" id="icc_domain_redirect_enabled" name="icc_domain_redirect_enabled" value="1" {$domain_redirect_checked} />
        <br><span style="padding-left: 205px;"><small>Redirect the root page (and unknown paths) of the domains served by this YOURLS installation. Existing short URLs and pages are never affected. To handle the domain root, YOURLS needs an <code>index.php</code> in its root: the plugin creates a minimal one for you (never overwriting an existing file).</small></span>
    </p>
    <p>
        <label for="icc_domain_redirect_code" style="display: inline-block; width: 200px;">Redirect HTTP Code</label>
        <select id="icc_domain_redirect_code" name="icc_domain_redirect_code">
            <option value="301" {$domain_redirect_code_301_selected}>301 (Permanent)</option>
            <option value="302" {$domain_redirect_code_302_selected}>302 (Temporary)</option>
        </select>
        <br><span style="padding-left: 205px;"><small>Default code for every rule. A rule can override it adding 301 or 302 as its third column.</small></span>
    </p>
    <p>
        <label for="icc_domain_redirect_rules" style="display: inline-block; width: 200px; vertical-align: top;">Redirect Rules<br>
        <span style="color:#666;font-size:90%;">(One per line: domain[/path] target-url [301|302])</span></label>
        <textarea id="icc_domain_redirect_rules" name="icc_domain_redirect_rules" rows="6" cols="80" style="vertical-align: top;" placeholder="example-a.com https://example-a.com/&#10;example-b.net https://example-b.net/ 301&#10;* https://example.com/">{$domain_redirect_rules_escaped}</textarea>
        <br><span style="padding-left: 205px;"><small>
            Use <code>*</code> as the domain to match any domain, a trailing <code>*</code> in the path for a prefix match (e.g. <code>example-b.net/blog/*</code>) and <code>#</code> to comment a line.
            A domain without a path (or with <code>/</code>) redirects only the domain root. First matching rule wins, so put specific domains before the <code>*</code> catch-all.
        </small></span>
    </p>
    {$domain_redirect_root_notice}

    <h3>Interface Settings</h3>
    <p>
        <label for="icc_remove_share_enabled" style="display: inline-block; width: 200px;">Remove Share Button</label>
        <input type="checkbox" id="icc_remove_share_enabled" name="icc_remove_share_enabled" value="1" {$remove_share_checked} />
        <br><span style="padding-left: 205px;"><small>Remove the Share button and box from the Admin Dashboard.</small></span>
    </p>
    <p>
        <label for="icc_allow_dash_underscore_enabled" style="display: inline-block; width: 200px;">Allow Dash & Underscore</label>
        <input type="checkbox" id="icc_allow_dash_underscore_enabled" name="icc_allow_dash_underscore_enabled" value="1" {$allow_dash_underscore_checked} />
        <br><span style="padding-left: 205px;"><small>Allow dashes (-) and underscores (_) in custom short URLs.</small></span>
    </p>
    <p>
        <label for="icc_force_lowercase_enabled" style="display: inline-block; width: 200px;">Force Lowercase</label>
        <input type="checkbox" id="icc_force_lowercase_enabled" name="icc_force_lowercase_enabled" value="1" {$force_lowercase_checked} />
        <br><span style="padding-left: 205px;"><small>Force uppercase keywords to be converted to lowercase (e.g., ABC -> abc).</small></span>
    </p>
    <p>
        <label for="icc_allow_other_protocols_enabled" style="display: inline-block; width: 200px;">Accept Other Protocols</label>
        <input type="checkbox" id="icc_allow_other_protocols_enabled" name="icc_allow_other_protocols_enabled" value="1" {$allow_other_protocols_checked} />
        <br><span style="padding-left: 205px;"><small>Allow non-HTTP(S) protocols. Add custom protocols in the textarea below.</small></span>
    </p>
    <p>
        <label for="icc_custom_protocols" style="display: inline-block; width: 200px; vertical-align: top;">Custom Protocols List<br>
        <span style="color:#666;font-size:90%;">(One protocol per line, e.g., "ms-settings:" or "steam:")</span></label>
        <textarea id="icc_custom_protocols" name="icc_custom_protocols" rows="5" cols="80" style="vertical-align: top;">{$custom_protocols_escaped}</textarea>
    </p>

    <p><input type="submit" name="icc_submit" value="Update values" /></p>
</form>

<hr style="margin-top: 40px" />
<h3>2FA (Two-Factor Authentication)</h3>
{$twofa_html}
<hr style="margin-top: 40px" />
<p><strong><a href="https://ivancarlos.me/" target="_blank">Ivan Carlos</a></strong>  &raquo; 
<a href="https://buymeacoffee.com/ivancarlos" target="_blank">Buy Me a Coffee</a></p>
HTML;
    }

    /**
     * Update options and return the feedback messages to display.
     *
     * @return array
     */
    public static function update_option()
    {
        // Options written during this request (unique names) and messages to show
        $saved = [];
        $notices = [];

        // Store an option and remember that it was saved
        $save = function ($key, $value) use (&$saved) {
            yourls_update_option($key, $value);
            $saved[$key] = true;
        };

        $fields_logo = ['icc_logo_imageurl', 'icc_logo_imageurl_tag', 'icc_logo_imageurl_title'];
        foreach ($fields_logo as $key) {
            if (isset($_POST[$key]))
                $save($key, strval($_POST[$key]));
        }
        if (isset($_POST['icc_title_custom']))
            $save('icc_title_custom', strval($_POST['icc_title_custom']));
        if (isset($_POST['icc_footer_text']))
            $save('icc_footer_text', $_POST['icc_footer_text']);
        if (isset($_POST['icc_custom_css']))
            $save('icc_custom_css', $_POST['icc_custom_css']);
        $fields_favicon = ['favicon_icon32', 'favicon_icon16', 'favicon_shortcut_icon'];
        foreach ($fields_favicon as $key) {
            if (isset($_POST[$key]))
                $save($key, strval($_POST[$key]));
        }

        // reCAPTCHA update
        $recaptcha_enabled = isset($_POST['icc_recaptcha_enabled']);
        $site_key = isset($_POST['icc_recaptcha_site_key']) ? trim($_POST['icc_recaptcha_site_key']) : '';
        $secret_key = isset($_POST['icc_recaptcha_secret_key']) ? trim($_POST['icc_recaptcha_secret_key']) : '';

        if ($recaptcha_enabled && (empty($site_key) || empty($secret_key))) {
            $notices[] = ['error', 'Error: both Site Key and Secret Key are required to enable reCAPTCHA.'];
            // Do not update enabled status if validation fails
        } else {
            $save('icc_recaptcha_enabled', $recaptcha_enabled);
            $save('icc_recaptcha_site_key', $site_key);
            $save('icc_recaptcha_secret_key', $secret_key);
        }

        // Meta Redirect update
        if (isset($_POST['icc_mrdr_url_prefix'])) {
            $prefix = substr(trim($_POST['icc_mrdr_url_prefix']), 0, 1);
            if ($prefix === '') {
                yourls_delete_option('icc_mrdr_url_prefix');
                $saved['icc_mrdr_url_prefix'] = true;
            } else {
                $save('icc_mrdr_url_prefix', $prefix);
            }
        }
        if (isset($_POST['icc_mrdr_delay'])) {
            $delay = intval($_POST['icc_mrdr_delay']);
            if ($delay < 0)
                $delay = ICC_MRDR_DEFAULT_DELAY;
            $save('icc_mrdr_delay', $delay);
        }

        // 302 Redirect update
        $redirect_302_enabled = isset($_POST['icc_302_redirect_enabled']);
        $save('icc_302_redirect_enabled', $redirect_302_enabled);

        // Domain/Page Redirect update
        $domain_redirect_enabled = isset($_POST['icc_domain_redirect_enabled']);
        $save('icc_domain_redirect_enabled', $domain_redirect_enabled);

        if (isset($_POST['icc_domain_redirect_code']) && is_scalar($_POST['icc_domain_redirect_code'])) {
            $domain_redirect_code = (int) $_POST['icc_domain_redirect_code'];
            if (!in_array($domain_redirect_code, [301, 302], true)) {
                $domain_redirect_code = ICC_DOMAIN_REDIRECT_DEFAULT_CODE;
            }
            $save('icc_domain_redirect_code', $domain_redirect_code);
        }

        if (isset($_POST['icc_domain_redirect_rules']) && is_string($_POST['icc_domain_redirect_rules'])) {
            $domain_redirect_rules = trim($_POST['icc_domain_redirect_rules']);
            $domain_redirect_rules_error = ICC_Webmaster_Redirects::validate_rules($domain_redirect_rules);
            if ($domain_redirect_rules_error === true) {
                $save('icc_domain_redirect_rules', $domain_redirect_rules);
            } else {
                $notices[] = ['error', 'Error: ' . $domain_redirect_rules_error];
            }
        }

        // The domain root is only handled by YOURLS when a front controller exists
        if ($domain_redirect_enabled) {
            ICC_Webmaster_Redirects::install_root_file();
        } else {
            ICC_Webmaster_Redirects::remove_root_file();
        }

        // Remove Share update
        $remove_share_enabled = isset($_POST['icc_remove_share_enabled']);
        $save('icc_remove_share_enabled', $remove_share_enabled);

        // Allow Dash/Underscore update
        $allow_dash_underscore_enabled = isset($_POST['icc_allow_dash_underscore_enabled']);
        $save('icc_allow_dash_underscore_enabled', $allow_dash_underscore_enabled);

        // Force Lowercase update
        $force_lowercase_enabled = isset($_POST['icc_force_lowercase_enabled']);
        $save('icc_force_lowercase_enabled', $force_lowercase_enabled);

        // Allow Other Protocols update
        $allow_other_protocols_enabled = isset($_POST['icc_allow_other_protocols_enabled']);
        $save('icc_allow_other_protocols_enabled', $allow_other_protocols_enabled);

        // Custom Protocols list update
        if (isset($_POST['icc_custom_protocols'])) {
            $custom_protocols = trim($_POST['icc_custom_protocols']);
            $save('icc_custom_protocols', $custom_protocols);
        }

        $notices[] = ['success', sprintf('Settings saved (%d values).', count($saved))];

        return $notices;
    }

    /**
     * Build the HTML of the feedback messages produced when the settings are saved.
     *
     * @param array $notices Notices.
     *
     * @return string
     */
    public static function notices_html($notices)
    {
        $html = '';

        foreach ($notices as $notice) {
            $type = $notice[0] === 'error' ? 'error' : ($notice[0] === 'info' ? 'message' : 'success');
            $color = $notice[0] === 'error' ? '#a33' : ($notice[0] === 'info' ? '#666' : '#2a7a2a');

            $html .= '<div class="' . $type . '" style="border-left:4px solid ' . $color
                . ';padding:8px;margin:10px 0;background:#f8f8f8;">'
                . htmlspecialchars($notice[1]) . '</div>' . "\n";
        }

        return $html;
    }
}

/*
 * Legacy function names (kept for backwards compatibility).
 */
function icc_config_add_page()
{
    ICC_Webmaster_Settings_Page::register();
}

function icc_config_do_page()
{
    ICC_Webmaster_Settings_Page::render();
}

function icc_config_update_option()
{
    return ICC_Webmaster_Settings_Page::update_option();
}

function icc_config_notices_html($notices)
{
    return ICC_Webmaster_Settings_Page::notices_html($notices);
}
