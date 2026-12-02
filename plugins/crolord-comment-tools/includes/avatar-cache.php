<?php
/** Local static raster cache. Cold public pages never wait for Gravatar. */
if (!defined('ABSPATH')) exit;
function fct_avatar_cache_paths($hash,$rating) {
    $uploads=wp_upload_dir(null,false);if(!empty($uploads['error']))return null;
    $name=hash_hmac('sha256',$hash.'|'.$rating,wp_salt('auth'));
    return array('dir'=>trailingslashit($uploads['basedir']).'crolord-avatar-cache','url'=>trailingslashit($uploads['baseurl']).'crolord-avatar-cache','name'=>$name);
}
function fct_avatar_cached_static($hash, $rating) {
    $paths = fct_avatar_cache_paths($hash, $rating);
    if (!$paths) return null;
    foreach (array('webp', 'png', 'jpg', 'gif', 'avif') as $extension) {
        $name = $paths['name'] . '.' . $extension;
        $file = $paths['dir'] . '/' . $name;
        if (!is_file($file)) continue;
        $updated = filemtime($file);
        if ($updated !== false) return array('url' => $paths['url'] . '/' . $name . '?v=' . $updated, 'updated' => $updated);
    }
    return null;
}
function fct_avatar_store_static($hash, $rating, $record) {
    $extensions = array('image/webp' => 'webp', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/avif' => 'avif');
    if (($record['status'] ?? '') !== 'found' || !empty($record['stale']) || !isset($extensions[$record['mime'] ?? ''])) return;
    $body = base64_decode($record['body'] ?? '', true);
    $info = is_string($body) && strlen($body) <= 262144 ? @getimagesizefromstring($body) : false;
    if (!$info || $info['mime'] !== $record['mime']) return;
    $paths = fct_avatar_cache_paths($hash, $rating);
    if (!$paths || !wp_mkdir_p($paths['dir'])) return;
    $temporary = tempnam($paths['dir'], 'avatar-');
    if (!$temporary) return;
    $base = $paths['dir'] . '/' . $paths['name'];
    $file = $base . '.' . $extensions[$record['mime']];
    if (file_put_contents($temporary, $body) === strlen($body)) {
        chmod($temporary, 0644);
        if (rename($temporary, $file)) {
            foreach ($extensions as $extension) {
                $old = $base . '.' . $extension;
                if ($old !== $file && is_file($old)) unlink($old);
            }
            if (is_file($base . '.retry')) unlink($base . '.retry');
        }
    }
    if (is_file($temporary)) unlink($temporary);
}
function fct_avatar_queue_static($hash,$rating) {
    $paths=fct_avatar_cache_paths($hash,$rating);
    if($paths&&is_file($paths['dir'].'/'.$paths['name'].'.retry')&&filemtime($paths['dir'].'/'.$paths['name'].'.retry')>time()-300)return;
    static $scheduled=0;if($scheduled>=5||wp_next_scheduled('fct_avatar_warm_static',array($hash,$rating)))return;
    ++$scheduled;wp_schedule_single_event(time()+5,'fct_avatar_warm_static',array($hash,$rating));
}
function fct_avatar_warm_static($hash, $rating) {
    if (!preg_match('/^[a-f0-9]{32}(?:[a-f0-9]{32})?$/D', $hash) || !in_array($rating, array('g', 'pg', 'r', 'x'), true)) return;
    $record = fct_avatar_fetch($hash, $rating, false, true);
    if ($record['status'] === 'found' && empty($record['stale'])) return;
    $paths = fct_avatar_cache_paths($hash, $rating);
    if (!$paths || !wp_mkdir_p($paths['dir'])) return;
    $base = $paths['dir'] . '/' . $paths['name'];
    touch($base . '.retry');
    if ($record['status'] !== 'missing') return;
    foreach (array('webp', 'png', 'jpg', 'gif', 'avif') as $extension) {
        $old = $base . '.' . $extension;
        if (is_file($old)) unlink($old);
    }
}
add_action('fct_avatar_warm_static','fct_avatar_warm_static',10,2);
function fct_fast_native_avatar($data, $subject) {
    $comment = $subject instanceof WP_Comment;
    if ($comment && fct_local_avatar_key(get_comment_meta($subject->comment_ID, '_fct_avatar', true))) return $data;
    $url = $data['url'] ?? '';
    $parsed = is_string($url) ? wp_parse_url($url) : null;
    // Existing local uploads, explicit custom avatars and other CDN providers retain control.
    if (!is_array($parsed) || !preg_match('/^(?:(?:secure|www|[0-9]+)\.)?gravatar\.com$/i', $parsed['host'] ?? '')) return $data;
    $email = $comment ? fct_comment_avatar_email($subject) : '';
    if (!preg_match('~/avatar/([a-f0-9]{32}(?:[a-f0-9]{32})?)(?:$|/)~i', $parsed['path'] ?? '', $match)) {
        if ($comment) $data['url'] = FCT_URL . fct_local_avatar_file(fct_automatic_avatar_key($email, $subject->user_id, $subject->comment_ID));
        return $data;
    }
    $hash = strtolower($match[1]);
    $rating = fct_avatar_rating();
    $cached = fct_avatar_cached_static($hash, $rating);
    // Core resolves a registered comment to its current account. Only migrate
    // the cache key for a legacy MD5 URL verified to refer to the same email.
    $email_hash = strlen($hash) === 32 && $email && $hash === md5(strtolower(trim($email))) ? fct_avatar_email_hash($email) : '';
    if ($email_hash) {
        $email_cached = fct_avatar_cached_static($email_hash, $rating);
        if ($email_cached && (!$cached || $cached['updated'] < $email_cached['updated'])) $cached = $email_cached;
        $hash = $email_hash;
    }
    $lookup = wp_doing_ajax() && (doing_action('wp_ajax_fct_avatar_lookup') || doing_action('wp_ajax_nopriv_fct_avatar_lookup'));
    if (!$lookup && (!$cached || $cached['updated'] < time() - DAY_IN_SECONDS)) fct_avatar_queue_static($hash, $rating);
    if ($cached) { $data['url'] = $cached['url']; return $data; }
    // An instant local placeholder must not be treated as evidence in avatar lookup UI.
    if ($lookup || (!$comment && wp_doing_ajax())) return $data;
    $data['url'] = FCT_URL . ($comment
        ? fct_local_avatar_file(fct_automatic_avatar_key($email, $subject->user_id, $subject->comment_ID))
        : FCT_DEFAULT_AVATAR_FILE);
    return $data;
}
add_filter('get_avatar_data','fct_fast_native_avatar',30,2);
