<?php
/**
 * GitHub release checker for ICC Webmaster Settings.
 *
 * YOURLS has no WordPress-style update API, so this is a **notify-only**
 * updater: it reads the latest GitHub release, tells the administrator when a
 * newer tag exists, and links to the release notes and the release ZIP. It never
 * downloads, extracts or overwrites a plugin file.
 *
 * The cache lives in YOURLS options (there are no transients): 12 hours for a
 * successful lookup, one hour of backoff after a failure, so the unauthenticated
 * GitHub API limit (60 requests/hour/IP) is never hammered.
 *
 * @package   ICC_Webmaster_Settings
 * @category  Updates
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Notify-only GitHub Releases updater.
 */
class ICC_Github_Updater
{
    /**
     * GitHub repository in owner/repository format.
     */
    const GITHUB_REPO = 'ivancarlosti/yourlsiccwebmastersettings';

    /**
     * GitHub Releases API endpoint for the latest release.
     */
    const GITHUB_API_URL = 'https://api.github.com/repos/ivancarlosti/yourlsiccwebmastersettings/releases/latest';

    /**
     * Plugin slug, which is also the root folder inside the release ZIP.
     */
    const PLUGIN_SLUG = 'icc-webmaster-settings';

    /**
     * Option key holding the cached release.
     */
    const CACHE_KEY = 'icc_webmaster_github_release';

    /**
     * Option key holding the failure marker.
     */
    const FAILED_KEY = 'icc_webmaster_github_failed';

    /**
     * Option key holding the result of the last manual check.
     */
    const RESULT_KEY = 'icc_webmaster_update_check_result';

    /**
     * Option key holding the dismissed release version.
     */
    const DISMISS_KEY = 'icc_webmaster_dismissed_update';

    /**
     * How long a successful lookup is cached, in seconds (12 hours).
     */
    const CACHE_DURATION = 43200;

    /**
     * How long a failed lookup is remembered, in seconds (1 hour).
     */
    const FAILURE_BACKOFF = 3600;

    /**
     * Prevent the notice from being printed twice on one request.
     *
     * @var bool
     */
    protected static $notice_rendered = false;

    /**
     * Register the admin hooks.
     *
     * @return void
     */
    public static function bootstrap()
    {
        /*
         * YOURLS has no "admin_notices" action. admin_page_before_content runs
         * on the dashboard after authentication and before the content, and
         * admin_page_before_table is a second slot on the same page. Plugin
         * pages do not fire either one, so the two settings pages call
         * notice_html() themselves.
         */
        yourls_add_action('admin_page_before_content', array(__CLASS__, 'handle_request'));
        yourls_add_action('admin_page_before_content', array(__CLASS__, 'refresh_cache'));
        yourls_add_action('admin_page_before_content', array(__CLASS__, 'render_notice'));
        yourls_add_action('admin_page_before_table', array(__CLASS__, 'render_notice'));
    }

    /**
     * Refresh the cache on an admin page load, respecting the cache TTL and the
     * failure backoff. get_latest_release() performs no HTTP request while the
     * cached release is fresh or while a recent failure is being backed off.
     *
     * @return void
     */
    public static function refresh_cache()
    {
        self::get_latest_release(false);
    }

    /**
     * Handle the "Check for updates" and "Dismiss" links.
     *
     * Called from the dashboard hook and from both plugin pages, i.e. always
     * after YOURLS authenticated the request (the nonce is bound to the user).
     *
     * @param string $slug Optional plugin page slug.
     *
     * @return void
     */
    public static function handle_request($slug = '')
    {
        if (!function_exists('yourls_is_admin') || !yourls_is_admin())
            return;

        if (!empty($_GET['icc_check_updates'])) {
            yourls_verify_nonce('icc_webmaster_check_updates');

            $result = self::check_for_updates();
            $result['time'] = time();
            yourls_update_option(self::RESULT_KEY, $result);
        }

        if (!empty($_GET['icc_dismiss_update'])) {
            yourls_verify_nonce('icc_webmaster_dismiss_update');

            $raw = isset($_GET['icc_dismiss_update']) ? (string) $_GET['icc_dismiss_update'] : '';
            $version = self::normalize_version(preg_replace('/[^0-9A-Za-z.+-]/', '', $raw));

            if ($version !== '') {
                yourls_update_option(self::DISMISS_KEY, $version);
            }
        }
    }

    /**
     * Print the notice on dashboard pages.
     *
     * @return void
     */
    public static function render_notice()
    {
        if (self::$notice_rendered)
            return;

        self::$notice_rendered = true;

        echo self::notice_html();
    }

    /**
     * Build the notice HTML.
     *
     * @return string
     */
    public static function notice_html()
    {
        $html = '';

        $result = yourls_get_option(self::RESULT_KEY);
        if (is_array($result) && !empty($result['time']) && (time() - (int) $result['time']) < 300) {
            $state = isset($result['state']) ? $result['state'] : 'error';

            if ($state === 'current') {
                $html .= self::message_html(
                    'success',
                    'You are running the latest version of ICC Webmaster Settings ('
                    . self::esc(ICC_WEBMASTER_VERSION) . ').'
                );
            } elseif ($state === 'error') {
                $html .= self::message_html(
                    'error',
                    'Could not check GitHub for a new release right now. The cached result will be reused, or try again later.'
                );
            }
        }

        $update = self::get_cached_update();

        if ($update !== null && !self::is_dismissed($update['version'])) {
            $html .= self::message_html(
                'update',
                '<strong>ICC Webmaster Settings ' . self::esc($update['version']) . ' is available.</strong> '
                . 'You are running ' . self::esc(ICC_WEBMASTER_VERSION) . '. '
                . '<a href="' . self::esc_url($update['url']) . '" target="_blank" rel="noopener noreferrer">Release notes</a>'
                . ($update['download'] !== ''
                    ? ' &middot; <a href="' . self::esc_url($update['download']) . '">Download ZIP</a>'
                    : '')
                . ' &middot; <a href="' . self::esc_url(self::dismiss_url($update['version'])) . '">Dismiss until the next release</a>'
            );
        }

        return $html;
    }

    /**
     * Inline "Check for updates" link for a plugin settings page.
     *
     * @param string $slug Plugin page slug.
     *
     * @return string
     */
    public static function check_link_html($slug = '')
    {
        return '<a href="' . self::esc_url(self::check_url($slug)) . '">Check for updates</a>';
    }

    /**
     * URL that performs a forced update check.
     *
     * @param string $slug Plugin page slug.
     *
     * @return string
     */
    public static function check_url($slug = '')
    {
        if ($slug === '')
            $slug = 'icc_logo_title_footer_favicon_config';

        $url = yourls_admin_url(
            'plugins.php?page=' . rawurlencode($slug) . '&icc_check_updates=1'
        );

        return yourls_nonce_url('icc_webmaster_check_updates', $url);
    }

    /**
     * URL that dismisses a release version.
     *
     * @param string $version Release version.
     *
     * @return string
     */
    public static function dismiss_url($version)
    {
        $url = yourls_admin_url(
            'plugins.php?page=icc_logo_title_footer_favicon_config&icc_dismiss_update='
            . rawurlencode((string) $version)
        );

        return yourls_nonce_url('icc_webmaster_dismiss_update', $url);
    }

    /**
     * Force a fresh GitHub lookup and return the result.
     *
     * @return array{state:string,version:string,installed:string,url:string,download:string}
     */
    public static function check_for_updates()
    {
        self::flush_cache();

        $release = self::get_latest_release(true);

        if (!is_array($release) || empty($release['tag_name'])) {
            return array(
                'state' => 'error',
                'version' => '',
                'installed' => ICC_WEBMASTER_VERSION,
                'url' => '',
                'download' => '',
            );
        }

        $version = self::normalize_version($release['tag_name']);

        return array(
            'state' => self::is_update_available(ICC_WEBMASTER_VERSION, $version) ? 'update' : 'current',
            'version' => $version,
            'installed' => ICC_WEBMASTER_VERSION,
            'url' => isset($release['html_url']) ? (string) $release['html_url'] : '',
            'download' => self::package_url($release),
        );
    }

    /**
     * Return the cached release when it is newer than the installed version,
     * without performing an HTTP request.
     *
     * @return array{version:string,url:string,download:string}|null
     */
    public static function get_cached_update()
    {
        $release = yourls_get_option(self::CACHE_KEY);

        if (!is_array($release) || empty($release['tag_name']))
            return null;

        $version = self::normalize_version($release['tag_name']);

        if (!self::is_update_available(ICC_WEBMASTER_VERSION, $version))
            return null;

        return array(
            'version' => $version,
            'url' => isset($release['html_url']) ? (string) $release['html_url'] : 'https://github.com/' . self::GITHUB_REPO,
            'download' => self::package_url($release),
        );
    }

    /**
     * Has the administrator dismissed this release version?
     *
     * @param string $version Release version.
     *
     * @return bool
     */
    public static function is_dismissed($version)
    {
        $dismissed = yourls_get_option(self::DISMISS_KEY);

        if ($dismissed === false || $dismissed === null || $dismissed === '')
            return false;

        return self::normalize_version($dismissed) === self::normalize_version($version);
    }

    /**
     * Delete the cached release and failure marker.
     *
     * @return void
     */
    public static function flush_cache()
    {
        yourls_delete_option(self::CACHE_KEY);
        yourls_delete_option(self::FAILED_KEY);
    }

    /**
     * Fetch the latest GitHub release, using the cache unless $force is set.
     *
     * @param bool $force Bypass the cache and the failure backoff.
     *
     * @return array|false Release data, or false on failure.
     */
    protected static function get_latest_release($force = false)
    {
        if (!$force) {
            $cached = yourls_get_option(self::CACHE_KEY);
            if (is_array($cached) && !empty($cached['tag_name']) && !empty($cached['icc_cached_at'])) {
                if ((time() - (int) $cached['icc_cached_at']) < self::CACHE_DURATION)
                    return $cached;
            }
        }

        if (!$force && self::request_recently_failed())
            return false;

        $response = yourls_http_get(
            self::GITHUB_API_URL,
            array(
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => self::PLUGIN_SLUG . '/' . ICC_WEBMASTER_VERSION,
            ),
            array(),
            array('timeout' => 5)
        );

        if (!is_object($response) || empty($response->status_code) || (int) $response->status_code !== 200) {
            self::mark_failed();
            return false;
        }

        $release = json_decode((string) $response->body, true);

        if (!is_array($release) || empty($release['tag_name'])) {
            self::mark_failed();
            return false;
        }

        $release['icc_cached_at'] = time();
        yourls_update_option(self::CACHE_KEY, $release);
        yourls_delete_option(self::FAILED_KEY);

        return $release;
    }

    /**
     * Has a GitHub request failed within the backoff window?
     *
     * @return bool
     */
    protected static function request_recently_failed()
    {
        $failed = yourls_get_option(self::FAILED_KEY);

        if ($failed === false || $failed === null || $failed === '')
            return false;

        return (time() - (int) $failed) < self::FAILURE_BACKOFF;
    }

    /**
     * Remember a failed request so the API is not hammered.
     *
     * @return void
     */
    protected static function mark_failed()
    {
        yourls_update_option(self::FAILED_KEY, time());
    }

    /**
     * Resolve the ZIP download URL of a release.
     *
     * Prefers the asset named after the plugin slug (the YOURLS deploy workflow
     * uploads icc-webmaster-settings.zip), then any ZIP asset, then the release
     * page.
     *
     * @param array $release Release data.
     *
     * @return string
     */
    protected static function package_url($release)
    {
        if (!empty($release['assets']) && is_array($release['assets'])) {
            $preferred = self::PLUGIN_SLUG . '.zip';
            $fallback = '';

            foreach ($release['assets'] as $asset) {
                if (empty($asset['name']) || empty($asset['browser_download_url']))
                    continue;

                $name = strtolower((string) $asset['name']);

                if (substr($name, -4) !== '.zip')
                    continue;

                if ($name === $preferred)
                    return (string) $asset['browser_download_url'];

                if ($fallback === '')
                    $fallback = (string) $asset['browser_download_url'];
            }

            if ($fallback !== '')
                return $fallback;
        }

        return isset($release['html_url']) ? (string) $release['html_url'] : '';
    }

    /**
     * Strip a leading "v" from a GitHub tag.
     *
     * Public and side-effect free so it can be unit tested.
     *
     * @param string $version Tag or version string.
     *
     * @return string
     */
    public static function normalize_version($version)
    {
        return ltrim(trim((string) $version), 'vV');
    }

    /**
     * Is $remote newer than $installed?
     *
     * Public and side-effect free so it can be unit tested.
     *
     * @param string $installed Installed version.
     * @param string $remote    Remote tag or version.
     *
     * @return bool
     */
    public static function is_update_available($installed, $remote)
    {
        $installed = self::normalize_version($installed);
        $remote = self::normalize_version($remote);

        if ($remote === '')
            return false;

        if ($installed === '')
            return true;

        return version_compare($installed, $remote, '<');
    }

    /**
     * Build one inline notice.
     *
     * @param string $type    success|error|update.
     * @param string $message Message (already escaped where needed).
     *
     * @return string
     */
    protected static function message_html($type, $message)
    {
        $colors = array(
            'success' => '#2a7a2a',
            'error' => '#a33',
            'update' => '#2271b1',
        );

        $color = isset($colors[$type]) ? $colors[$type] : '#666';

        return '<div class="' . self::esc($type) . '" style="border-left:4px solid ' . $color
            . ';padding:8px;margin:10px 0;background:#f8f8f8;">' . $message . '</div>' . "\n";
    }

    /**
     * Escape text for HTML.
     *
     * @param string $text Text.
     *
     * @return string
     */
    protected static function esc($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Escape a URL for HTML.
     *
     * @param string $url URL.
     *
     * @return string
     */
    protected static function esc_url($url)
    {
        if (function_exists('yourls_esc_url'))
            return yourls_esc_url($url);

        return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
    }
}
