<?php
/* Run locally with: php tests/avatars.php */
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;

define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('YEAR_IN_SECONDS', 31536000);
define('COOKIEPATH', '/');
define('COOKIE_DOMAIN', '');

class WP_Comment {
    public $comment_ID = 42;
    public $user_id = 0;
    public $comment_author = 'Reader';
    public $comment_author_email = 'reader@example.test';
}

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) { }
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { }
function wp_salt($purpose) { return 'test-salt-' . $purpose; }
function wp_rand($min, $max) { return $GLOBALS['cursor']++ % ($max - $min + 1) + $min; }
function sanitize_key($text) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($text)); }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL); }
function get_option($name, $default = false) { return $default; }
function is_multisite() { return false; }
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_basename($file) { return basename($file); }
function plugin_dir_url($file) { return 'https://roliyal.test/plugin/'; }
function get_locale() { return 'zh_CN'; }
function __($text, $domain) { return $text; }
function esc_html__($text, $domain) { return esc_html($text); }
function esc_attr__($text, $domain) { return esc_attr($text); }
function esc_attr($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html($text) { return esc_attr($text); }
function esc_url($text) { return esc_attr($text); }
function checked($value, $expected, $echo) { return $value === $expected ? ' checked="checked"' : ''; }
function is_user_logged_in() { return false; }
function wp_get_current_commenter() { return array('comment_author_email' => 'reader@example.test'); }
function wp_unslash($value) { return $value; }
function absint($value) { return abs((int) $value); }
function get_comment_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function add_comment_meta($id, $key, $value, $unique) { $GLOBALS['meta'][$id][$key] = $value; }
function get_userdata($id) { return $GLOBALS['users'][$id] ?? false; }
function wp_parse_url($url) { return parse_url($url); }
function trailingslashit($path) { return rtrim($path, '/') . '/'; }
function wp_upload_dir($time, $create) { return array('basedir' => $GLOBALS['tmp'], 'baseurl' => 'https://roliyal.test/uploads'); }
function doing_action($action) { return false; }
function wp_doing_ajax() { return false; }
function is_ssl() { return true; }
function wp_next_scheduled($action, $arguments) { return false; }
function wp_schedule_single_event($time, $action, $arguments) { $GLOBALS['scheduled'][] = array($action, $arguments); }
function wp_safe_remote_get($url, $arguments) { throw new RuntimeException('Expected the path to avoid remote requests.'); }

require dirname(__DIR__) . '/crolord-comment-tools.php';

function assert_avatar($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
}

$GLOBALS['cursor'] = 0;
$comment = new WP_Comment();
$automatic = fct_automatic_avatar_key($comment->comment_author_email);
assert_avatar($automatic === fct_automatic_avatar_key(' READER@example.test '), 'The same email gets the same local avatar.');
assert_avatar($automatic === fct_random_avatar_key('email:' . fct_avatar_email_hash($comment->comment_author_email)), 'The relay uses the same fallback as comments.');
$keys = array();
for ($i = 0; $i < 100; $i++) $keys[] = fct_automatic_avatar_key('reader-' . $i . '@example.test');
assert_avatar(count(array_unique($keys)) > 3 && !in_array('gravatar', $keys, true), 'Commenters share a varied bundled pool.');
assert_avatar(fct_automatic_avatar_key('', 92) === fct_automatic_avatar_key('', 92, 94), 'The account ID provides a stable fallback without email.');
assert_avatar(fct_automatic_avatar_key('') !== fct_automatic_avatar_key(''), 'Anonymous previews use the random choice.');

assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_fallback' => 'cat')) === '', 'Preselected radios are not a manual choice.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar' => 'leaf', 'fieldnotes_avatar_override' => '1')) === 'leaf', 'Explicit manual choice survives a disabled picker.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_noscript' => 'coffee')) === 'coffee', 'A manual non-JavaScript choice is honored.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_noscript' => 'auto')) === 'gravatar', 'Non-JavaScript visitors can explicitly reset to automatic mode.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_override' => 'auto')) === 'gravatar', 'An explicit reset differs from the default form values.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_override' => '0', 'fieldnotes_avatar' => 'gravatar')) === '', 'Default form values leave the saved preference alone.');
assert_avatar(fct_avatar_posted_choice(array('fieldnotes_avatar_override' => '1', 'fieldnotes_avatar' => array('leaf'))) === '', 'Malformed choices are ignored.');

$markup = fct_avatar_picker_markup();
assert_avatar(strpos($markup, fct_local_avatar_file($automatic)) !== false && strpos($markup, 'reader@example.test') === false, 'The form emits a local image without exposing the email.');
$_POST = array();
fct_save_avatar_choice($comment->comment_ID, 1, array('comment_type' => 'comment'));
assert_avatar(get_comment_meta($comment->comment_ID, '_fct_avatar', true) === '', 'Submissions without the avatar fields leave the saved preference alone.');
$_POST = array('fieldnotes_avatar_override' => 'auto');
fct_save_avatar_choice($comment->comment_ID, 1, array('comment_type' => 'comment'));
assert_avatar(get_comment_meta($comment->comment_ID, '_fct_avatar', true) === 'gravatar', 'Explicit reset keeps native priority without querying remotely.');

$GLOBALS['tmp'] = sys_get_temp_dir() . '/fct-avatar-test-' . bin2hex(random_bytes(6));
mkdir($GLOBALS['tmp']);
$dir = $GLOBALS['tmp'] . '/crolord-avatar-cache';
mkdir($dir);
try {
    $hash = fct_avatar_email_hash($comment->comment_author_email);
    $url = 'https://secure.gravatar.com/avatar/' . $hash;
    $data = array('url' => $url);
    assert_avatar(fct_fast_native_avatar($data, $comment)['url'] === FCT_URL . fct_local_avatar_file($automatic), 'An uncached Gravatar uses the stable fallback.');
    assert_avatar($GLOBALS['scheduled'][0] === array('fct_avatar_warm_static', array($hash, 'g')), 'The existing background queue checks for Gravatar.');

    $cached_name = fct_avatar_cache_paths($hash, 'g')['name'] . '.png';
    file_put_contents($dir . '/' . $cached_name, 'cache fixture');
    assert_avatar(strpos(fct_fast_native_avatar($data, $comment)['url'], $cached_name) !== false, 'Cached Gravatar takes priority in automatic mode.');
    $md5_data = array('url' => 'https://secure.gravatar.com/avatar/' . md5($comment->comment_author_email));
    assert_avatar(strpos(fct_fast_native_avatar($md5_data, $comment)['url'], $cached_name) !== false, 'Native legacy URLs also use the SHA-256 cache when available.');
    $comment->user_id = 25;
    $current_email = 'updated@example.test';
    $GLOBALS['users'][25] = (object) array('user_email' => $current_email);
    $current_hash = fct_avatar_email_hash($current_email);
    $current_data = array('url' => 'https://secure.gravatar.com/avatar/' . $current_hash);
    $current_fallback = FCT_URL . fct_local_avatar_file(fct_automatic_avatar_key($current_email));
    assert_avatar(fct_fast_native_avatar($current_data, $comment)['url'] === $current_fallback, 'A registered author uses their current address even if their old address is cached.');
    $current_name = fct_avatar_cache_paths($current_hash, 'g')['name'] . '.png';
    file_put_contents($dir . '/' . $current_name, 'cache fixture');
    $current_md5 = array('url' => 'https://secure.gravatar.com/avatar/' . md5($current_email));
    assert_avatar(strpos(fct_fast_native_avatar($current_md5, $comment)['url'], $current_name) !== false, 'A registered author on legacy WordPress uses the current address cache.');
    $comment->user_id = 0;
    $local = array('url' => 'https://roliyal.test/uploads/custom.png');
    assert_avatar($local === fct_fast_native_avatar($local, $comment), 'Existing local or third-party profile images retain control.');

    $_POST = array('fieldnotes_avatar_override' => '1', 'fieldnotes_avatar' => 'leaf');
    fct_save_avatar_choice($comment->comment_ID, 1, array('comment_type' => 'comment'));
    assert_avatar(fct_fast_native_avatar($data, $comment) === $data, 'A manual choice remains in control before the image filter.');
    assert_avatar(strpos(fct_selected_comment_avatar('native avatar', $comment, 44, '', '', array()), 'assets/avatars/leaf.svg') !== false, 'Manual avatar is displayed.');
} finally {
    if (isset($cached_name)) unlink($dir . '/' . $cached_name);
    if (isset($current_name)) unlink($dir . '/' . $current_name);
    rmdir($dir);
    rmdir($GLOBALS['tmp']);
}

echo "Comment avatar tests passed.\n";
