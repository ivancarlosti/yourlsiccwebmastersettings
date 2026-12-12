<?php
/**
 * Unit tests for the GitHub release checker helpers.
 *
 * No network and no YOURLS installation: the option storage is replaced by an
 * in memory array. Only the side-effect free helpers and the cache reader are
 * exercised, which is exactly the part a release must not get wrong.
 *
 * Usage: php tests/github-updater.php
 *
 * @package   ICC_Webmaster_Settings
 * @category  Tests
 * @author    Ivan Carlos
 * @license   MIT
 */

define('YOURLS_ABSPATH', dirname(__DIR__) . '/');

if (!defined('ICC_WEBMASTER_VERSION')) {
    define('ICC_WEBMASTER_VERSION', '4.0.0');
}

$GLOBALS['icc_test_options'] = array();
$GLOBALS['icc_test_failures'] = 0;
$GLOBALS['icc_test_checks'] = 0;

/**
 * Test double: read a stored option.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 *
 * @return mixed
 */
function yourls_get_option($name, $default = false)
{
    return array_key_exists($name, $GLOBALS['icc_test_options'])
        ? $GLOBALS['icc_test_options'][$name]
        : $default;
}

/**
 * Test double: store an option.
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 *
 * @return bool
 */
function yourls_update_option($name, $value)
{
    $GLOBALS['icc_test_options'][$name] = $value;

    return true;
}

/**
 * Test double: delete an option.
 *
 * @param string $name Option name.
 *
 * @return bool
 */
function yourls_delete_option($name)
{
    unset($GLOBALS['icc_test_options'][$name]);

    return true;
}

require_once dirname(__DIR__) . '/includes/class-icc-github-updater.php';

/**
 * Record one assertion.
 *
 * @param string $label     What is being checked.
 * @param bool   $condition Result.
 * @param string $detail    Extra detail on failure.
 *
 * @return void
 */
function icc_check($label, $condition, $detail = '')
{
    $GLOBALS['icc_test_checks']++;

    if ($condition) {
        echo '  ok   ' . $label . PHP_EOL;

        return;
    }

    $GLOBALS['icc_test_failures']++;
    echo '  FAIL ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL;
}

/**
 * Reset the in memory option table.
 *
 * @return void
 */
function icc_reset()
{
    $GLOBALS['icc_test_options'] = array();
}

echo 'GitHub updater helpers' . PHP_EOL;

// ---------------------------------------------------------------------------
// 1. Version normalization.
// ---------------------------------------------------------------------------
echo PHP_EOL . '1. normalize_version' . PHP_EOL;

icc_check(
    'a leading v is stripped',
    ICC_Github_Updater::normalize_version('v4.1.0') === '4.1.0'
);
icc_check(
    'a leading V is stripped',
    ICC_Github_Updater::normalize_version('V4.1.0') === '4.1.0'
);
icc_check(
    'a plain version is unchanged',
    ICC_Github_Updater::normalize_version('4.1.0') === '4.1.0'
);
icc_check(
    'surrounding whitespace is trimmed',
    ICC_Github_Updater::normalize_version(" v4.1.0\n") === '4.1.0'
);

// ---------------------------------------------------------------------------
// 2. Update comparison.
// ---------------------------------------------------------------------------
echo PHP_EOL . '2. is_update_available' . PHP_EOL;

icc_check(
    'a newer tag is an update',
    ICC_Github_Updater::is_update_available('4.0.0', 'v4.1.0') === true
);
icc_check(
    'the same version is not an update',
    ICC_Github_Updater::is_update_available('4.0.0', 'v4.0.0') === false
);
icc_check(
    'an older tag is not an update',
    ICC_Github_Updater::is_update_available('4.2.0', 'v4.1.9') === false
);
icc_check(
    'a major bump is an update',
    ICC_Github_Updater::is_update_available('4.9.9', 'v5.0.0') === true
);
icc_check(
    'an empty remote version is never an update',
    ICC_Github_Updater::is_update_available('4.0.0', '') === false
);
icc_check(
    'an unknown installed version accepts a remote one',
    ICC_Github_Updater::is_update_available('', 'v4.1.0') === true
);

// ---------------------------------------------------------------------------
// 3. Cached release reader (no HTTP).
// ---------------------------------------------------------------------------
echo PHP_EOL . '3. cached release' . PHP_EOL;

icc_reset();
icc_check('an empty cache reports no update', ICC_Github_Updater::get_cached_update() === null);

yourls_update_option(ICC_Github_Updater::CACHE_KEY, array(
    'tag_name' => 'v4.1.0',
    'html_url' => 'https://github.com/ivancarlosti/yourlsiccwebmastersettings/releases/tag/v4.1.0',
    'assets' => array(
        array(
            'name' => 'notes.txt',
            'browser_download_url' => 'https://example.com/notes.txt',
        ),
        array(
            'name' => 'icc-webmaster-settings.zip',
            'browser_download_url' => 'https://example.com/icc-webmaster-settings.zip',
        ),
    ),
));

$update = ICC_Github_Updater::get_cached_update();

icc_check('a newer cached release is reported', is_array($update));
icc_check(
    'the cached version is normalized',
    is_array($update) && $update['version'] === '4.1.0'
);
icc_check(
    'the preferred release asset is the plugin ZIP',
    is_array($update) && $update['download'] === 'https://example.com/icc-webmaster-settings.zip'
);

yourls_update_option(ICC_Github_Updater::CACHE_KEY, array('tag_name' => 'v4.0.0', 'html_url' => ''));
icc_check(
    'a cached release equal to the installed version is ignored',
    ICC_Github_Updater::get_cached_update() === null
);

// ---------------------------------------------------------------------------
// 4. Dismissal is per version.
// ---------------------------------------------------------------------------
echo PHP_EOL . '4. dismissal' . PHP_EOL;

icc_reset();
icc_check('nothing is dismissed by default', ICC_Github_Updater::is_dismissed('4.1.0') === false);

yourls_update_option(ICC_Github_Updater::DISMISS_KEY, 'v4.1.0');

icc_check('the dismissed version stays hidden', ICC_Github_Updater::is_dismissed('4.1.0') === true);
icc_check('a newer version is shown again', ICC_Github_Updater::is_dismissed('4.2.0') === false);

// ---------------------------------------------------------------------------
// 5. Cache flush clears both markers.
// ---------------------------------------------------------------------------
echo PHP_EOL . '5. cache flush' . PHP_EOL;

icc_reset();
yourls_update_option(ICC_Github_Updater::CACHE_KEY, array('tag_name' => 'v9.9.9'));
yourls_update_option(ICC_Github_Updater::FAILED_KEY, time());

ICC_Github_Updater::flush_cache();

icc_check(
    'the cached release is removed',
    yourls_get_option(ICC_Github_Updater::CACHE_KEY) === false
);
icc_check(
    'the failure marker is removed',
    yourls_get_option(ICC_Github_Updater::FAILED_KEY) === false
);

// ---------------------------------------------------------------------------
// Result
// ---------------------------------------------------------------------------
$failures = $GLOBALS['icc_test_failures'];
$checks = $GLOBALS['icc_test_checks'];

echo PHP_EOL . sprintf('%d checks, %d failure(s)', $checks, $failures) . PHP_EOL;

exit($failures === 0 ? 0 : 1);
