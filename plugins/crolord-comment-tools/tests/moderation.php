<?php
/* Run locally with: php tests/moderation.php */
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;

define('ABSPATH', __DIR__);
define('FCT_FILE', dirname(__DIR__) . '/crolord-comment-tools.php');

class WP_Error {
    public $code;
    public $data;

    public function __construct($code, $message, $data) {
        $this->code = $code;
        $this->data = $data;
    }
}

class WP_Comment {
    public $comment_ID = 42;
    public $comment_approved = '0';
    public $comment_content = '';
}

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['filters'][$hook] = $callback; }
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['actions'][$hook] = $callback; }
function plugin_basename($path) { return basename($path); }
function get_option($name, $default) { return $GLOBALS['options'] ?? $default; }
function wp_check_invalid_utf8($text, $strip = false) { return $text; }
function wp_strip_all_tags($text) { return strip_tags($text); }
function wp_parse_url($value, $component) { return parse_url($value, $component); }
function home_url($path) { return 'https://roliyal.test' . $path; }
function __($text, $domain) { return $text; }
function is_user_logged_in() { return !empty($GLOBALS['logged_in']); }
function current_user_can($capability) { return $capability === 'moderate_comments' && !empty($GLOBALS['moderator']); }
function wp_is_rest_endpoint() { return !empty($GLOBALS['rest']); }
function add_comment_meta($id, $key, $value, $unique) { $GLOBALS['meta'][$id][$key] = $value; }

require dirname(__DIR__) . '/includes/moderation.php';

function expect_same($expected, $actual, $label) {
    if ($expected !== $actual) throw new RuntimeException($label . ' failed. Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function moderation($text, $status = 1, $type = 'comment') {
    return $GLOBALS['filters']['pre_comment_approved']($status, array(
        'comment_content' => $text,
        'comment_type' => $type,
    ));
}

function expect_block($error, $code, $status, $label) {
    if (!$error instanceof WP_Error) throw new RuntimeException($label . ' failed. Expected WP_Error.');
    expect_same($code, $error->code, $label . ' code');
    expect_same($status, $error->data, $label . ' status');
}

$normal = '感谢分享，附上原文：https://docs.example.org/guide';
$promotion = 'Online casino: register now at https://example.com/bonus';
$contact_promotion = '在线赌场注册即送，联系我微信 bestbet2026';

$_POST = array();
expect_same(1, moderation($normal), 'Older cached form, single ordinary URL');
expect_same('0', moderation($normal, '0'), 'Native moderation remains pending');
expect_same(1, moderation('👍 很有用，谢谢！'), 'Normal Chinese and emoji');
expect_same(0, moderation('可参考 https://a.example.org 与 https://b.example.org'), 'Several ordinary URLs enter manual review');
expect_same(1, moderation('<a href="https://a.example.org">https://a.example.org</a>'), 'Same link counted once');
expect_same(1, moderation('Online casino is a legal category described at https://example.com/overview'), 'Topic and external URL alone do not block');
expect_same(1, moderation('Online casino: register now at https://www.roliyal.test/practice'), 'Same-site URL is not an external destination');
expect_same(1, moderation('Official technical note: use our promo code at https://example.com/offer'), 'An offer without a spam campaign category does not block');
expect_same(1, moderation('This is a scam warning. Online casino: register now at https://example.com/bonus'), 'Spam report is not a promotion');
expect_same(1, moderation('At my past employer, buttons often said "register now". One client was an online casino. See the accessibility guidelines at https://www.w3.org/WAI/.'), 'Unrelated quotation, topic and reference stay independent');
expect_same(1, moderation('An online casino was one of my clients. Register now for the conference. Guidelines are at https://example.org/guide'), 'Unquoted wording and a link in unrelated sentences stay independent');
expect_same(1, moderation('Online casino, register now: labels used in the demo. The style reference is https://example.org/guide'), 'A destination inside unrelated prose does not make a previous sentence promotional');
expect_same(1, moderation('The copy read “Online casino: register now at https://example.com/bonus”.'), 'An inline typographic quotation is not a promotion');
expect_same(1, moderation('<p>The copy read <q>' . $promotion . '</q>.</p>'), 'An inline HTML quotation is not a promotion');
expect_same(1, moderation('<blockquote>' . $promotion . '</blockquote>'), 'HTML quotation is not a promotion');
expect_same(1, moderation('> ' . $promotion), 'Markdown quotation is not a promotion');
expect_same(1, moderation('<pre><code>' . $promotion . ' https://another.example.com</code></pre>'), 'Rendered code and its links do not block or hold');
expect_same(1, moderation("```text\n" . $promotion . " https://another.example.com\n```"), 'Raw fenced code and its links do not block or hold');
expect_same(1, moderation('`' . $promotion . ' https://another.example.com`'), 'Inline code does not block or hold');
expect_block(moderation($promotion), 'fct_comment_spam', 403, 'Promotional form and inline submission');
expect_block(moderation('<p>Online casino: register now at <a href="https://offers.example.com/bonus">our site</a>.</p>'), 'fct_comment_spam', 403, 'Promotional sentence with an HTML link');
expect_block(moderation("Online casino: register now.\nhttps://offers.example.com/bonus"), 'fct_comment_spam', 403, 'Promotional sentence followed by a bare link');
expect_block(moderation($contact_promotion), 'fct_comment_spam', 403, 'Promotion with a direct contact');
expect_same('spam', moderation($promotion, 'spam'), 'Existing spam is preserved');
expect_same('trash', moderation($promotion, 'trash'), 'Existing trash is preserved');
expect_same(1, moderation($promotion, 1, 'pingback'), 'Non-comment insert types are outside scope');

$GLOBALS['rest'] = true;
expect_block(moderation($promotion), 'fct_comment_spam', array('status' => 403), 'REST submission');
$GLOBALS['rest'] = false;

$_POST['fct_comment_reference'] = '';
expect_same(1, moderation($normal), 'Blank hidden field in no-JavaScript form');
$_POST['fct_comment_reference'] = 'automated fill';
expect_block(moderation($normal, 0), 'fct_comment_spam', 403, 'Filled hidden field');
$_POST['fct_comment_reference'] = array('bad');
expect_block(moderation($normal), 'fct_comment_spam', 403, 'Malformed hidden field');

$GLOBALS['logged_in'] = true;
expect_same(1, moderation($normal), 'Logged-in user ignores guest form field');
expect_block(moderation($promotion), 'fct_comment_spam', 403, 'Ordinary user still gets anti-spam check');
$GLOBALS['moderator'] = true;
expect_same(1, moderation($promotion), 'Moderators can discuss campaign examples');
$GLOBALS['moderator'] = $GLOBALS['logged_in'] = false;
$_POST = array();

$GLOBALS['options'] = array('spam_filter' => 0, 'blocked_words' => 'site-specific-block');
expect_same(1, moderation($promotion), 'Automatic policy can be turned off');
expect_block(moderation('site-specific-block'), 'fct_comment_blocked', 403, 'Configured block list still works');
$GLOBALS['options'] = array('enabled' => 0, 'blocked_words' => 'site-specific-block');
expect_same(1, moderation('site-specific-block'), 'Master setting still works');
unset($GLOBALS['options']);

ob_start();
$GLOBALS['actions']['comment_form']();
$markup = ob_get_clean();
expect_same(true, strpos($markup, '<div hidden>') !== false && strpos($markup, 'autocomplete="off"') !== false, 'Guest input is hidden and not populated by autofill');

$comment = new WP_Comment();
$comment->comment_content = '可参考 https://a.example.org 与 https://b.example.org';
$GLOBALS['actions']['rest_insert_comment']($comment, null, true);
expect_same('links', $GLOBALS['meta'][$comment->comment_ID]['_fct_review_reason'] ?? '', 'REST review reason is saved after insertion');
unset($GLOBALS['meta']);
$GLOBALS['actions']['rest_insert_comment']($comment, null, false);
expect_same(false, isset($GLOBALS['meta']), 'REST updates do not write a new review reason');

echo "Comment moderation tests passed.\n";
