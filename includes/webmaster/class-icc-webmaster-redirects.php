<?php
/**
 * Redirects: meta refresh redirects, forced 302 and domain/page redirects.
 *
 * Extracted unchanged from the original ICC Webmaster Settings monolith. The
 * generated root front controller keeps calling the global
 * icc_domain_redirect_handle_root() wrapper.
 *
 * @package   ICC_Webmaster_Settings
 * @category  Redirects
 * @author    Ivan Carlos
 * @license   MIT
 */

// No direct call
if (!defined('YOURLS_ABSPATH'))
    die();

/**
 * Redirect features.
 *
 * Rules are stored one per line as: domain[/path] target-url [301|302] and are
 * evaluated on 'loader_failed', ie only for requests YOURLS could not resolve
 * (the domain root and unknown paths). Existing short URLs and pages are
 * therefore never affected.
 */
class ICC_Webmaster_Redirects
{
    /**
     * Whether the current redirect comes from the Domain / Page Redirect logic.
     *
     * @var bool
     */
    protected static $in_progress = false;

    /**
     * Register the hooks.
     *
     * @return void
     */
    public static function bootstrap()
    {
        yourls_add_action('loader_failed', 'icc_mrdr_redirect');
        yourls_add_action('pre_redirect', 'icc_force_302_redirect');
        yourls_add_action('loader_failed', 'icc_domain_redirect');

        // Create the front controller on activation when the feature is enabled.
        yourls_add_action('activated_plugin', 'icc_domain_redirect_on_activated');

        // Remove it on deactivation, so '/' never gets stuck in a redirect loop.
        yourls_add_action('deactivated_plugin', 'icc_domain_redirect_on_deactivated');
    }

    /*
     * ------------------------------------------------------------------
     * Meta redirect and forced 302
     * ------------------------------------------------------------------
     */

    /**
     * Meta redirect: a keyword starting with the configured prefix is answered
     * with a small HTML page that refreshes to its long URL.
     *
     * @param array $args Hook arguments; $args[0] is the requested keyword.
     *
     * @return void
     */
    public static function meta_redirect($args)
    {
        // Get prefix from option or fallback default
        $prefix = yourls_get_option('icc_mrdr_url_prefix');
        if ($prefix === false || $prefix === '') {
            $prefix = '.';
        }

        // Get delay from option or fallback default
        $delay = yourls_get_option('icc_mrdr_delay');
        if ($delay === false || !is_numeric($delay) || (int) $delay < 0) {
            $delay = ICC_MRDR_DEFAULT_DELAY;
        }
        $delay = (int) $delay;

        // Escape prefix safely for regex
        $escaped_prefix = preg_quote($prefix, '!');

        // Check if requested keyword starts with prefix
        if (isset($args[0]) && preg_match('!^' . $escaped_prefix . '(.*)!', $args[0], $matches)) {
            $keyword = yourls_sanitize_keyword($matches[1]);

            $url = yourls_get_keyword_longurl($keyword);
            if (!$url) {
                return; // No redirect
            }

            // Output meta refresh redirect with configured delay
            echo '<!DOCTYPE html><html><head><meta http-equiv="refresh" content="' . $delay . '; url=' . htmlspecialchars($url, ENT_QUOTES) . '"></head><body>';
            echo 'You will be redirected to <a href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . htmlspecialchars($url) . '</a>.';
            echo '</body></html>';
            exit;
        }
    }

    /**
     * Force standard short URL redirects to use 302.
     *
     * @param array $args Hook arguments; $args[0] URL, $args[1] HTTP code.
     *
     * @return void
     */
    public static function force_302($args)
    {
        if (!yourls_get_option('icc_302_redirect_enabled'))
            return;

        // Domain/page redirects keep the HTTP code configured for them
        if (self::in_progress())
            return;

        $url = $args[0];
        $code = $args[1];
        if ($code != 302) {
            // Redirect with 302 instead
            yourls_redirect($url, 302);
            die();
        }
    }

    /*
     * ------------------------------------------------------------------
     * Domain / page redirects
     * ------------------------------------------------------------------
     */

    /**
     * Apply the domain/page rules to a request YOURLS could not resolve.
     *
     * @param array $args Hook arguments; $args[0] is the requested path.
     *
     * @return void
     */
    public static function handle_request($args)
    {
        if (!yourls_get_option('icc_domain_redirect_enabled'))
            return;

        $host = self::current_host();
        if ($host === '')
            return;

        $request = isset($args[0]) ? $args[0] : '';
        $path = self::request_path($request);

        // Invalid lines are ignored here, they are reported on the settings page
        $errors = [];
        $rules = self::parse_rules(yourls_get_option('icc_domain_redirect_rules'), $errors);

        $default_code = yourls_get_option('icc_domain_redirect_code');
        if ($default_code === false || !in_array((int) $default_code, [301, 302], true))
            $default_code = ICC_DOMAIN_REDIRECT_DEFAULT_CODE;
        $default_code = (int) $default_code;

        foreach ($rules as $rule) {
            if (!self::host_matches($rule['host'], $host))
                continue;
            if (!self::path_matches($rule['path'], $rule['wildcard'], $path))
                continue;
            // Never redirect a page to itself (would loop forever)
            if (self::target_is_self($rule['target'], $host, $path))
                continue;

            $code = ($rule['code'] !== null) ? $rule['code'] : $default_code;

            // Flag the redirect so the "Force 302 Redirect" option does not
            // override the HTTP code configured for this rule
            self::in_progress(true);
            yourls_redirect($rule['target'], $code);
            die();
        }

        // No rule matched the domain root. When '/' is served through the front
        // controller generated below, YOURLS core would redirect it to YOURLS_SITE
        // (ie to itself) forever, so answer with a 404 instead of looping.
        if ($path === '/') {
            yourls_die(
                yourls__('No redirect rule matches the root of this domain. Check the Domain & Page Redirect settings.'),
                yourls__('Page not found'),
                404
            );
        }
    }

    /**
     * Handle the domain root, called by the generated front controller.
     *
     * YOURLS itself never routes '/': the web server answers it with a 403 (no
     * index.php, directory listing off), and when it does reach yourls-loader.php
     * (request = '') the loader either fails on an empty keyword or redirects to
     * YOURLS_SITE, ie to itself, forever. Root rules are therefore applied here.
     *
     * @return void
     */
    public static function handle_root()
    {
        if (!yourls_get_option('icc_domain_redirect_enabled'))
            return;

        self::handle_request(['']);
    }

    /**
     * Path of the root front controller.
     *
     * @return string
     */
    public static function root_file()
    {
        // YOURLS_ABSPATH usually ends with a slash, but not always (eg some
        // Docker images define it without one)
        return rtrim(YOURLS_ABSPATH, '/\\') . '/index.php';
    }

    /**
     * Is the given file (default: the root front controller) ours?
     *
     * @param string|null $file File path.
     *
     * @return bool
     */
    public static function root_file_is_ours($file = null)
    {
        if ($file === null)
            $file = self::root_file();

        $content = @file_get_contents($file);

        return $content !== false && strpos($content, ICC_DOMAIN_REDIRECT_INDEX_MARKER) !== false;
    }

    /**
     * Root front controller status.
     *
     * @return string 'ours' (generated by this plugin), 'foreign' (someone
     *                else's index.php) or 'missing'.
     */
    public static function root_file_status()
    {
        $file = self::root_file();

        if (!file_exists($file))
            return 'missing';

        return self::root_file_is_ours($file) ? 'ours' : 'foreign';
    }

    /**
     * Create or update the root front controller.
     *
     * @return bool True when the file is in place.
     */
    public static function install_root_file()
    {
        $file = self::root_file();
        $content = self::root_file_content();

        if (file_exists($file)) {
            // Never touch an index.php this plugin did not create
            if (!self::root_file_is_ours($file))
                return false;

            // Already up to date
            if (@file_get_contents($file) === $content)
                return true;
        }

        return @file_put_contents($file, $content) !== false;
    }

    /**
     * Content of the generated root front controller.
     *
     * @return string
     */
    public static function root_file_content()
    {
        return "<?php\n"
            . "/*\n"
            . " * " . ICC_DOMAIN_REDIRECT_INDEX_MARKER . " plugin for YOURLS - generated file.\n"
            . " *\n"
            . " * YOURLS has no index.php in its root, so a request to '/' is answered\n"
            . " * directly by the web server (usually with a 403) and never reaches\n"
            . " * YOURLS. This file hands the domain root to the plugin, which applies\n"
            . " * the \"Domain & Page Redirects\" rules to it.\n"
            . " *\n"
            . " * It is safe to delete this file: it is recreated when the option is saved.\n"
            . " */\n"
            . "require_once __DIR__ . '/includes/load-yourls.php';\n"
            . "\n"
            . "if (function_exists('icc_domain_redirect_handle_root')) {\n"
            . "    icc_domain_redirect_handle_root();\n"
            . "}\n"
            . "\n"
            . "// Plugin not active, or no rule matches: there is no page at this URL\n"
            . "yourls_die(yourls__('Not found'), yourls__('Page not found'), 404);\n";
    }

    /**
     * Remove the root front controller, when it was generated by this plugin.
     *
     * @return void
     */
    public static function remove_root_file()
    {
        $file = self::root_file();

        if (file_exists($file) && self::root_file_is_ours($file))
            @unlink($file);
    }

    /**
     * Install the root front controller when the plugin is activated and the
     * feature is already enabled.
     *
     * @param array $args Hook arguments.
     *
     * @return void
     */
    public static function on_activated($args)
    {
        if (yourls_get_option('icc_domain_redirect_enabled'))
            self::install_root_file();
    }

    /**
     * Remove the root front controller when this plugin is deactivated.
     *
     * @param array $args Hook arguments; $args[0] is the deactivated plugin.
     *
     * @return void
     */
    public static function on_deactivated($args)
    {
        if (!isset($args[0]) || $args[0] !== yourls_plugin_basename(ICC_WEBMASTER_PLUGIN_FILE))
            return;

        self::remove_root_file();
    }

    /**
     * Track whether the current redirect comes from the Domain / Page logic.
     *
     * @param bool|null $set New value, or null to read.
     *
     * @return bool
     */
    public static function in_progress($set = null)
    {
        if ($set !== null)
            self::$in_progress = (bool) $set;

        return self::$in_progress;
    }

    /**
     * Parse and validate the rules textarea. Errors are collected in $errors.
     *
     * @param string $raw    Raw textarea content.
     * @param array  $errors Collected validation errors.
     *
     * @return array
     */
    public static function parse_rules($raw, &$errors = null)
    {
        $rules = [];
        $errors = [];

        if ($raw === false || $raw === null || trim((string) $raw) === '')
            return $rules;

        $lines = preg_split('/\r\n|\r|\n/', (string) $raw);
        foreach ($lines as $index => $line) {
            $line_number = $index + 1;
            $line = trim($line);

            // Skip empty lines and comments
            if ($line === '' || substr($line, 0, 1) === '#')
                continue;

            // Format: domain[/path] target-url [301|302]
            $parts = preg_split('/\s+/', $line);
            if (count($parts) < 2 || count($parts) > 3) {
                $errors[] = 'Line ' . $line_number . ': expected "domain[/path] target-url [301|302]".';
                continue;
            }

            // Tolerate a scheme typed by mistake: https://example.com/path
            $source = preg_replace('!^[a-z0-9+.-]+://!i', '', $parts[0]);

            // Split source into host and path
            $host = $source;
            $path = '/';
            $slash_position = strpos($source, '/');
            if ($slash_position !== false) {
                $host = substr($source, 0, $slash_position);
                $path = substr($source, $slash_position);
            }
            $host = strtolower(rtrim($host, '/'));

            if (!self::is_valid_host($host)) {
                $errors[] = 'Line ' . $line_number . ': invalid domain "' . $host . '".';
                continue;
            }

            // Normalize path: leading slash, no trailing slash, optional trailing *
            if ($path === '')
                $path = '/';

            $wildcard = false;
            if (substr($path, -1) === '*') {
                $wildcard = true;
                $path = substr($path, 0, -1);
            }
            if (strpos($path, '*') !== false) {
                $errors[] = 'Line ' . $line_number . ': "*" is only allowed at the end of the path.';
                continue;
            }
            if (substr($path, 0, 1) !== '/')
                $path = '/' . $path;
            if ($path !== '/')
                $path = rtrim($path, '/');
            if ($path === '')
                $path = '/';

            // Target: absolute http(s) URL or site relative path
            $target = $parts[1];
            if (!self::is_valid_target($target)) {
                $errors[] = 'Line ' . $line_number . ': invalid target URL "' . $target . '". Use http(s)://... or /path.';
                continue;
            }

            // Optional per-rule HTTP code
            $code = null;
            if (isset($parts[2])) {
                $code = (int) $parts[2];
                if (!in_array($code, [301, 302], true)) {
                    $errors[] = 'Line ' . $line_number . ': invalid HTTP code "' . $parts[2] . '". Use 301 or 302.';
                    continue;
                }
            }

            $rules[] = [
                'host' => $host,
                'path' => $path,
                'wildcard' => $wildcard,
                'target' => $target,
                'code' => $code,
                'line' => $line_number,
            ];
        }

        return $rules;
    }

    /**
     * Return true when the rules are valid, or a human readable error message.
     *
     * @param string $raw Raw textarea content.
     *
     * @return bool|string
     */
    public static function validate_rules($raw)
    {
        $errors = [];
        self::parse_rules($raw, $errors);

        if (empty($errors))
            return true;

        return implode(' ', $errors);
    }

    /**
     * Is a host valid in a rule?
     *
     * @param string $host Rule host.
     *
     * @return bool
     */
    public static function is_valid_host($host)
    {
        if ($host === '*')
            return true;

        // Letters, digits, dots and hyphens (also covers punycode/IDN domains)
        return (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host);
    }

    /**
     * Is a target valid in a rule?
     *
     * @param string $target Rule target.
     *
     * @return bool
     */
    public static function is_valid_target($target)
    {
        if ($target === '')
            return false;

        // Site relative path, but not a protocol relative URL (//host/path)
        if (substr($target, 0, 1) === '/')
            return substr($target, 0, 2) !== '//';

        // Absolute URL, http(s) only
        if (!preg_match('!^https?://!i', $target))
            return false;

        return filter_var($target, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Does a rule host match the requested host?
     *
     * @param string $rule_host Rule host.
     * @param string $host      Requested host.
     *
     * @return bool
     */
    public static function host_matches($rule_host, $host)
    {
        if ($rule_host === '*')
            return true;

        $rule_host = strtolower($rule_host);
        $host = strtolower($host);

        if ($rule_host === $host)
            return true;

        // Treat example.com and www.example.com as the same host
        return preg_replace('/^www\./', '', $rule_host) === preg_replace('/^www\./', '', $host);
    }

    /**
     * Does a rule path match the requested path?
     *
     * @param string $rule_path Rule path.
     * @param bool   $wildcard  Prefix match.
     * @param string $path      Requested path.
     *
     * @return bool
     */
    public static function path_matches($rule_path, $wildcard, $path)
    {
        $path = self::normalize_path($path);

        if ($wildcard) {
            if ($rule_path === '/')
                return true;

            return strpos($path . '/', $rule_path . '/') === 0;
        }

        return $path === $rule_path;
    }

    /**
     * Normalize a path: leading slash, no trailing slash, no query/fragment.
     *
     * @param string $path Path.
     *
     * @return string
     */
    public static function normalize_path($path)
    {
        if ($path === '' || $path === false || $path === null)
            return '/';

        $path = preg_replace('/[?#].*$/', '', (string) $path);
        $path = '/' . ltrim($path, '/');
        if ($path !== '/')
            $path = rtrim($path, '/');

        return ($path === '') ? '/' : $path;
    }

    /**
     * Path of a loader_failed request.
     *
     * @param string $request Requested keyword/path.
     *
     * @return string
     */
    public static function request_path($request)
    {
        // A request served by the root front controller (index.php) is the domain root
        if (is_string($request) && strcasecmp($request, 'index.php') === 0)
            $request = '';

        return self::normalize_path($request);
    }

    /**
     * Host of the current request.
     *
     * @return string
     */
    public static function current_host()
    {
        if (empty($_SERVER['HTTP_HOST']))
            return '';

        $host = strtolower(trim($_SERVER['HTTP_HOST']));

        // Strip the port, keeping IPv6 literals untouched
        if (substr($host, 0, 1) === '[') {
            $closing = strpos($host, ']');
            if ($closing !== false)
                $host = substr($host, 0, $closing + 1);
        } elseif (strpos($host, ':') !== false) {
            $host = substr($host, 0, strpos($host, ':'));
        }

        return $host;
    }

    /**
     * Tell if a rule would redirect a page to itself.
     *
     * @param string $target Rule target.
     * @param string $host   Requested host.
     * @param string $path   Requested path.
     *
     * @return bool
     */
    public static function target_is_self($target, $host, $path)
    {
        $parts = parse_url($target);
        if ($parts === false)
            return false;

        $scheme = 'http';
        if ((!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https'))
            $scheme = 'https';

        $target_scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : $scheme;
        $target_host = isset($parts['host']) ? strtolower($parts['host']) : strtolower($host);
        $target_path = isset($parts['path']) ? $parts['path'] : '/';

        if ($target_scheme !== $scheme || strcasecmp($target_host, $host) !== 0)
            return false;

        return self::normalize_path($target_path) === self::normalize_path($path);
    }
}

/*
 * Legacy function names (kept for backwards compatibility, including the
 * generated root index.php which calls icc_domain_redirect_handle_root()).
 */
function icc_mrdr_redirect($args)
{
    ICC_Webmaster_Redirects::meta_redirect($args);
}

function icc_force_302_redirect($args)
{
    ICC_Webmaster_Redirects::force_302($args);
}

function icc_domain_redirect($args)
{
    ICC_Webmaster_Redirects::handle_request($args);
}

function icc_domain_redirect_handle_root()
{
    ICC_Webmaster_Redirects::handle_root();
}

function icc_domain_redirect_root_file()
{
    return ICC_Webmaster_Redirects::root_file();
}

function icc_domain_redirect_root_file_is_ours($file = null)
{
    return ICC_Webmaster_Redirects::root_file_is_ours($file);
}

function icc_domain_redirect_root_file_status()
{
    return ICC_Webmaster_Redirects::root_file_status();
}

function icc_domain_redirect_install_root_file()
{
    return ICC_Webmaster_Redirects::install_root_file();
}

function icc_domain_redirect_root_file_content()
{
    return ICC_Webmaster_Redirects::root_file_content();
}

function icc_domain_redirect_remove_root_file()
{
    ICC_Webmaster_Redirects::remove_root_file();
}

function icc_domain_redirect_on_activated($args)
{
    ICC_Webmaster_Redirects::on_activated($args);
}

function icc_domain_redirect_on_deactivated($args)
{
    ICC_Webmaster_Redirects::on_deactivated($args);
}

function icc_domain_redirect_in_progress($set = null)
{
    return ICC_Webmaster_Redirects::in_progress($set);
}

function icc_domain_redirect_parse_rules($raw, &$errors = null)
{
    return ICC_Webmaster_Redirects::parse_rules($raw, $errors);
}

function icc_domain_redirect_validate_rules($raw)
{
    return ICC_Webmaster_Redirects::validate_rules($raw);
}

function icc_domain_redirect_is_valid_host($host)
{
    return ICC_Webmaster_Redirects::is_valid_host($host);
}

function icc_domain_redirect_is_valid_target($target)
{
    return ICC_Webmaster_Redirects::is_valid_target($target);
}

function icc_domain_redirect_host_matches($rule_host, $host)
{
    return ICC_Webmaster_Redirects::host_matches($rule_host, $host);
}

function icc_domain_redirect_path_matches($rule_path, $wildcard, $path)
{
    return ICC_Webmaster_Redirects::path_matches($rule_path, $wildcard, $path);
}

function icc_domain_redirect_normalize_path($path)
{
    return ICC_Webmaster_Redirects::normalize_path($path);
}

function icc_domain_redirect_request_path($request)
{
    return ICC_Webmaster_Redirects::request_path($request);
}

function icc_domain_redirect_current_host()
{
    return ICC_Webmaster_Redirects::current_host();
}

function icc_domain_redirect_target_is_self($target, $host, $path)
{
    return ICC_Webmaster_Redirects::target_is_self($target, $host, $path);
}
