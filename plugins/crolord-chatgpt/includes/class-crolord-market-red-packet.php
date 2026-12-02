<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Market_Red_Packet {
    const META = '_crolord_market_red_packet';
    const ACTION = 'crolord_market_red_packet';

    public static function register() {
        add_action('wp_ajax_' . self::ACTION, array(__CLASS__, 'lookup'));
        add_action('wp_ajax_nopriv_' . self::ACTION, array(__CLASS__, 'lookup'));
        add_action('wp_restore_post_revision', array(__CLASS__, 'restore'), 10, 2);
        add_action('transition_post_status', array(__CLASS__, 'start_on_publication'), 20, 3);
        add_action('add_meta_boxes_post', array(__CLASS__, 'add_editor_box'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'save_from_editor'));
    }

    public static function input($posted) {
        $raw = $posted['red_packet_phrase'] ?? '';
        $phrase = is_string($raw) ? trim(wp_unslash($raw)) : null;
        if ($phrase === '') return null;
        if ($phrase === null || !preg_match('/^[0-9]{1,32}$/D', $phrase)) {
            return new WP_Error('agent_trade_input', '请填写数字红包口令。');
        }

        $raw = $posted['red_packet_issued'] ?? '';
        $issued = is_string($raw) ? trim(wp_unslash($raw)) : null;
        if ($issued === '') return array('phrase' => $phrase, 'issued_at' => 0);
        $date = $issued ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $issued, new DateTimeZone('Asia/Shanghai')) : false;
        if (!$date || $date->format('Y-m-d\TH:i') !== $issued || $date->getTimestamp() > time()) {
            return new WP_Error('agent_trade_input', '请核对红包发出时间（北京时间）。');
        }
        return array('phrase' => $phrase, 'issued_at' => $date->getTimestamp());
    }

    private static function request_key($page_id, $request) {
        return 'rol_sale_packet_' . hash('sha256', Crolord_Personal_Agent::scope($page_id) . '|' . $request);
    }

    private static function sale_key($symbol, $trade) {
        if (!is_string($symbol) || !preg_match('/^(?:SH|SZ|BJ)\d{6}$/D', $symbol) || ($trade['state'] ?? '') !== 'closed'
            || empty($trade['entry']) || empty($trade['sale_date']) || !is_numeric($trade['sale'] ?? null)
            || !is_numeric($trade['cost'] ?? null)) return '';
        $cost = (float) $trade['cost'];
        $sale = (float) $trade['sale'];
        if (!is_finite($cost) || !is_finite($sale) || $cost <= 0 || $sale >= 10000000
            || round($sale * 10000) <= round($cost * 10000)) return '';
        return hash('sha256', wp_json_encode(array($symbol, $trade['entry'], $trade['add_date'] ?? '',
            $trade['sale_date'], (int) round($cost * 10000), (int) round($sale * 10000))));
    }

    private static function confirmed_key($post) {
        if (!Crolord_Article::managed($post) || $post->post_password !== '') return '';
        $mood = Crolord_Article::stock_mood($post);
        if (($mood['state'] ?? '') !== 'profit' || ($mood['basis'] ?? '') !== 'sale_price_difference') return '';
        $layout = Crolord_Article::layout($post->post_content);
        return self::sale_key($layout['symbol'], $layout['trade']);
    }

    public static function stage($packet, $market, $page_id, $request) {
        $update = $market['stock_update'] ?? array();
        $prior = $update['original_trade'] ?? array();
        $trade = ($market['trade'] ?? array()) + array_intersect_key($prior, array('add_date' => true));
        $key = self::sale_key($market['symbol'] ?? null, $trade);
        if (($update['operation'] ?? '') !== 'sale' || !$key || ($prior['state'] ?? '') === 'reduced'
            || !empty($prior['sale_date'])) {
            return new WP_Error('agent_trade_input', '红包口令只用于能核算盈亏的盈利清仓。可以留空继续记录卖出。');
        }
        if ($packet['issued_at'] > 0 && $packet['issued_at'] + DAY_IN_SECONDS <= time()) {
            return new WP_Error('agent_trade_input', '这个红包已超过 24 小时。可以留空继续记录卖出。');
        }
        $packet += array('sale_key' => $key, 'post_id' => $update['post_id'], 'base' => $update['base']);
        $token = self::request_key($page_id, $request);
        if (!set_transient($token, $packet, DAY_IN_SECONDS)) {
            return new WP_Error('agent_trade_input', '红包口令暂未保存，请重试。');
        }
        return null;
    }

    public static function for_update($post, $update, $page_id, $request) {
        $packet = get_transient(self::request_key($page_id, $request));
        if (!is_array($packet)) {
            return ($update['red_packet_requested'] ?? false) === true
                ? new WP_Error('agent_stock_packet_missing', '红包口令已无法读取，请从原手记重新提交。')
                : null;
        }
        $proposed = clone $post;
        $proposed->post_content = $update['content'];
        if (($update['operation'] ?? '') !== 'sale' || $packet['post_id'] !== (int) $post->ID
            || $packet['base'] !== $update['base'] || !hash_equals($packet['sale_key'], self::confirmed_key($proposed))) {
            return new WP_Error('agent_stock_packet_mismatch', '未能核对口令对应的盈利卖出，请从原手记重新提交。');
        }
        return array_intersect_key($packet, array_flip(array('phrase', 'issued_at', 'sale_key')));
    }

    public static function clear_request($page_id, $request) {
        delete_transient(self::request_key($page_id, $request));
    }

    public static function save($post_id, $packet) {
        // WordPress update_post_meta() redirects revision IDs to their public parent.
        return (bool) update_metadata('post', $post_id, self::META, $packet) ||
            get_metadata('post', $post_id, self::META, true) === $packet;
    }

    public static function restore($post_id, $revision_id) {
        $revision = wp_get_post_revision($revision_id);
        if (!$revision || (int) $revision->post_parent !== (int) $post_id) return false;
        $packet = get_metadata('post', $revision_id, self::META, true);
        if (!is_array($packet) || empty($packet['phrase'])) return true;
        $key = self::confirmed_key(get_post($post_id));
        if (!$key || ($packet['sale_key'] ?? '') !== $key) return false;
        $current = get_post_meta($post_id, self::META, true);
        if ((($current['source'] ?? '') === 'manual' && !empty($current['phrase'])) || ($current['revision_id'] ?? 0) === (int) $revision_id
            || (($current['sale_key'] ?? '') === $key && ($current['phrase'] ?? '') === $packet['phrase'])) return true;
        $packet['issued_at'] = (int) ($packet['issued_at'] ?? 0) ?: time();
        $packet['revision_id'] = (int) $revision_id;
        return self::save($post_id, $packet);
    }

    public static function start_on_publication($status, $previous, $post) {
        if ($status !== 'publish' || $previous === 'publish' || !Crolord_Market_Journal_Footer::in_markets($post)) return;
        $record = self::article_record($post);
        if (!empty($record['phrase']) && empty($record['issued_at'])) {
            $record['issued_at'] = time();
            self::save($post->ID, $record);
        }
    }

    private static function article_record($post) {
        $record = get_post_meta($post->ID, self::META, true);
        if (!is_array($record)) return array();
        if (($record['source'] ?? '') === 'manual') return $record;
        if (isset($record['source'])) return array();
        $key = self::confirmed_key($post);
        return $key !== '' && ($record['sale_key'] ?? '') === $key ? $record : array();
    }

    public static function has_manual_code($post) {
        $record = get_post_meta($post->ID, self::META, true);
        return ($record['source'] ?? '') === 'manual' && !empty($record['phrase']);
    }

    private static function can_set_manual($post) {
        return Crolord_Market_Journal_Footer::in_markets($post)
            && in_array($post->post_status, array('draft', 'publish', 'future'), true)
            && (Crolord_Article::layout($post->post_content)['skill'] ?? '') === 'market-analyst';
    }

    public static function lookup() {
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        $raw = $_GET['post_id'] ?? null;
        $id = is_string($raw) && preg_match('/^[1-9][0-9]{0,17}$/D', $raw) ? (int) $raw : 0;
        $post = $id ? get_post($id) : null;
        if (!$post || $post->post_status !== 'publish' || !Crolord_Market_Journal_Footer::in_markets($post)) {
            wp_send_json_error(array('message' => '手记暂不可用。'), 404);
        }
        $record = self::article_record($post);
        $now = time();
        $issued = (int) ($record['issued_at'] ?? 0);
        $expires = $issued + DAY_IN_SECONDS;
        $phrase = $record['phrase'] ?? null;
        if (!is_string($phrase) || !preg_match('/^[0-9]{1,32}$/D', $phrase) || $issued <= 0 || $issued > $now) {
            wp_send_json_success(array('available' => false, 'status' => 'unconfigured'));
        }
        if ($expires <= $now) wp_send_json_success(array('available' => false, 'status' => 'expired'));
        $expiry = (new DateTimeImmutable('@' . $expires))->setTimezone(new DateTimeZone('Asia/Shanghai'));
        wp_send_json_success(array(
            'available' => true,
            'phrase' => $phrase,
            'seconds' => $expires - $now,
            'expires' => $expiry->format('M j \a\t H:i'),
            'expires_at' => $expiry->format(DATE_ATOM),
        ));
    }

    public static function add_editor_box($post) {
        if (current_user_can('manage_options') && self::can_set_manual($post)) {
            add_meta_box('crolord-market-red-packet', '支付宝口令红包', array(__CLASS__, 'editor_box'), 'post', 'side');
        }
    }

    public static function editor_box($post) {
        echo '<p><a class="button" href="' . esc_url(self::settings_url((int) $post->ID) . '#market-red-packet') . '">设置本篇红包</a></p>';
    }

    private static function settings_url($id) {
        return add_query_arg('packet_post', $id, Crolord_Personal_Agent::url('markets'));
    }

    public static function editor_settings() {
        $id = absint(is_scalar($_GET['packet_post'] ?? null) ? $_GET['packet_post'] : 0);
        $post = $id && current_user_can('manage_options') && current_user_can('edit_post', $id) ? get_post($id) : null;
        if (!self::can_set_manual($post)) return;
        $packet = get_post_meta($id, self::META, true);
        $phrase = $packet['phrase'] ?? '';
        $issued = (int) ($packet['issued_at'] ?? 0);
        require FIELDNOTES_CHATGPT_DIR . 'views/market-red-packet-editor.php';
    }

    public static function save_from_editor() {
        $id = absint(is_scalar($_POST['post_id'] ?? null) ? $_POST['post_id'] : 0);
        check_admin_referer(self::ACTION . '_' . $id);
        $post = $id && current_user_can('manage_options') && current_user_can('edit_post', $id) ? get_post($id) : null;
        if (!self::can_set_manual($post)) wp_die('这篇手记暂不能设置红包。', '', array('response' => 403));
        $packet = self::input($_POST);
        if (is_wp_error($packet)) wp_die(esc_html($packet->get_error_message()), '', array('response' => 400, 'back_link' => true));
        $before = get_post_meta($id, self::META, true);
        if ($packet) {
            $same = ($before['phrase'] ?? '') === $packet['phrase'];
            $packet['issued_at'] = $packet['issued_at'] ?: ($same ? (int) ($before['issued_at'] ?? 0) : 0);
            if (!$packet['issued_at'] && $post->post_status === 'publish') $packet['issued_at'] = time();
            if ($packet['issued_at'] && $packet['issued_at'] + DAY_IN_SECONDS <= time()) {
                wp_die('这个发出时间已超过 24 小时。请使用仍有效的红包口令，或清空口令。', '', array('response' => 400, 'back_link' => true));
            }
        } else {
            $packet = array('phrase' => '', 'issued_at' => 0);
        }
        $packet['source'] = 'manual';
        if (!self::save($id, $packet)) wp_die('红包设置暂未保存，请重试。', '', array('response' => 500, 'back_link' => true));
        if ($post->post_status === 'publish' && function_exists('crolord_public_cache_dirty')) {
            crolord_public_cache_dirty(array(get_permalink($id)));
        }
        wp_safe_redirect(add_query_arg('packet_saved', '1', self::settings_url($id)) . '#market-red-packet');
        exit;
    }
}
