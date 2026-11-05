<?php
if (!defined('ABSPATH')) exit;

function crks_life_phrase() { return 'keepsakes'; }

function crks_life_token($expires) {
    return hash_hmac('sha256', 'keepsakes-life-v1|' . $expires . '|' . home_url('/') . '|' . crks_life_phrase(), wp_salt('nonce'));
}

function crks_life_unlocked() {
    $value = $_COOKIE['crks_life_access'] ?? '';
    if (!is_string($value) || !preg_match('/^([0-9]{10})\.([a-f0-9]{64})$/D', $value, $match)) return false;
    $expires = (int) $match[1];
    return $expires > time() && $expires <= time() + DAY_IN_SECONDS && hash_equals(crks_life_token($expires), $match[2]);
}

function crks_life_url() {
    $base = function_exists('fieldnotes_section_url') ? fieldnotes_section_url('faves') : home_url('/keepsakes/');
    return add_query_arg('kind', 'life-style', $base);
}

function crks_life_unlock() {
    $target = crks_life_url();
    $nonce = $_POST['_wpnonce'] ?? '';
    $phrase = $_POST['crks_phrase'] ?? '';
    $valid_request = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && crks_same_origin()
        && is_string($nonce) && wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'crks_life_unlock');
    if (!$valid_request) {
        wp_safe_redirect(add_query_arg('unlock', 'expired', $target), 303);
        exit;
    }
    if (!is_string($phrase) || strlen($phrase) > 128 || !hash_equals(crks_life_phrase(), strtolower(trim(wp_unslash($phrase))))) {
        wp_safe_redirect(add_query_arg('unlock', 'incorrect', $target), 303);
        exit;
    }
    $expires = time() + DAY_IN_SECONDS;
    $saved = !headers_sent() && setcookie('crks_life_access', $expires . '.' . crks_life_token($expires), array(
        'expires' => $expires, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => (string) COOKIE_DOMAIN,
        'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ));
    wp_safe_redirect($saved ? $target : add_query_arg('unlock', 'expired', $target), 303);
    exit;
}
add_action('admin_post_crks_life_unlock', 'crks_life_unlock');
add_action('admin_post_nopriv_crks_life_unlock', 'crks_life_unlock');

function crks_life_cache_policy() {
    if (!isset($_GET['kind']) || !is_string($_GET['kind']) || wp_unslash($_GET['kind']) !== 'life-style') return;
    if (!function_exists('fieldnotes_boughs_context') || fieldnotes_boughs_context() !== 'minimalism') return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    nocache_headers();
}
add_action('template_redirect', 'crks_life_cache_policy', 1);

function crks_render_life_gate() {
    $error = isset($_GET['unlock']) && is_string($_GET['unlock']) ? $_GET['unlock'] : '';
    $message = $error === 'incorrect' ? '口令不对，再试一次。' : ($error === 'expired' ? '请刷新页面，再输入一次口令。' : '');
    ?>
    <form class="crks-life-gate" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" aria-label="生活器物解锁">
        <p class="crks-life-hint" id="crks-life-hint"><span>输入</span><span class="crks-life-key"><strong data-crks-phrase><?php echo esc_html(crks_life_phrase()); ?></strong><button class="crks-life-copy" type="button" data-crks-copy-phrase aria-label="复制口令" title="复制口令" hidden><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><g class="crks-copy-mark"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></g><path class="crks-copy-done" d="m5 12 4 4L19 6"/></svg></button></span><span>后查看。</span></p>
        <span class="screen-reader-text" data-crks-copy-status role="status" aria-live="polite"></span>
        <input type="hidden" name="action" value="crks_life_unlock">
        <?php wp_nonce_field('crks_life_unlock'); ?>
        <label class="screen-reader-text" for="crks-life-phrase">生活器物口令</label>
        <div class="crks-life-fields">
            <input id="crks-life-phrase" name="crks_phrase" type="text" placeholder="输入口令" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="128" required aria-describedby="crks-life-hint<?php echo $message ? ' crks-life-error' : ''; ?>"<?php echo $message ? ' aria-invalid="true"' : ''; ?>>
            <button type="submit">解锁</button>
        </div>
        <?php if ($message) : ?><p class="crks-life-error" id="crks-life-error" role="alert"><?php echo esc_html($message); ?></p><?php endif; ?>
    </form>
    <?php
}
