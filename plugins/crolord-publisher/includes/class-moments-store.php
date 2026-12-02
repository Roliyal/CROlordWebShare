<?php
if (!defined('ABSPATH')) { exit; }

/** Independent Moments intent log. No rows from the retired transport are imported. */
final class Crolord_Publisher_Moments_Store {
    const VERSION = '1';
    private static $states = array('queued','waiting_connection','preparing','submitting','accepted','unknown','succeeded','failed','cancelled');

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'crolord_moments_jobs';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            request_key char(64) NOT NULL,
            payload_hash char(64) NOT NULL,
            actor bigint(20) unsigned NOT NULL,
            binding char(64) NOT NULL,
            state varchar(24) NOT NULL DEFAULT 'queued',
            payload longtext NOT NULL,
            receipt longtext NOT NULL,
            remote_id varchar(80) NOT NULL DEFAULT '',
            message text NOT NULL,
            created_at bigint(20) unsigned NOT NULL,
            updated_at bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY request_key (request_key),
            KEY queue_scan (state,updated_at),
            KEY actor_scan (actor,id)
        ) " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            throw new RuntimeException('朋友圈任务表未创建，未启用发布。');
        }
        update_option('crolord_moments_db', self::VERSION, false);
    }

    private static function canonical($value) {
        if (!is_array($value)) return $value;
        $keys = array_keys($value);
        if ($keys && $keys !== range(0, count($keys) - 1)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) $value[$key] = self::canonical($item);
        return $value;
    }

    private static function encode($value) {
        if (!is_array($value)) throw new RuntimeException('朋友圈任务数据格式无效。');
        $json = json_encode(self::canonical($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || strlen($json) > 4194304) throw new RuntimeException('朋友圈任务数据过大或无法编码。');
        return $json;
    }

    private static function encrypt($value) {
        return Crolord_Publisher_Store::encrypt(self::encode($value));
    }

    private static function decrypt($cipher) {
        if (!is_string($cipher) || $cipher === '') throw new RuntimeException('朋友圈任务数据缺失，已停止执行。');
        $plain = Crolord_Publisher_Store::decrypt($cipher);
        $value = is_string($plain) && $plain !== '' ? json_decode($plain, true, 64, JSON_BIGINT_AS_STRING) : null;
        if (!is_array($value)) throw new RuntimeException('朋友圈任务数据无法解密，已停止执行。');
        return $value;
    }

    private static function parse($row) {
        if (!$row) return null;
        if (!is_array($row) || !in_array($row['state'] ?? '', self::$states, true)) throw new RuntimeException('朋友圈任务状态无效。');
        foreach (array('id','actor','created_at','updated_at') as $key) $row[$key] = (int) ($row[$key] ?? 0);
        $row['payload'] = self::decrypt($row['payload'] ?? '');
        $row['receipt'] = self::decrypt($row['receipt'] ?? '');
        $row['remote_id'] = (string) ($row['remote_id'] ?? '');
        return $row;
    }

    private static function read_error() {
        global $wpdb;
        if (!empty($wpdb->last_error)) throw new RuntimeException('无法读取朋友圈任务，已停止执行。');
    }

    public static function enqueue($payload, $actor, $binding, $uuid) {
        global $wpdb;
        if (!is_int($actor) || $actor < 1 || !is_string($binding) || !preg_match('/^[a-f0-9]{64}$/D', $binding)
            || !is_string($uuid) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $uuid)) {
            throw new RuntimeException('朋友圈发布请求标识无效。');
        }
        $key = hash('sha256', $actor . '|' . strtolower($uuid));
        $hash = hash('sha256', self::encode($payload));
        $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE request_key=%s', $key), ARRAY_A);
        self::read_error();
        if (!$existing) {
            $now = time();
            $encrypted = self::encrypt($payload);
            $receipt = self::encrypt(array());
            // The UNIQUE constraint resolves simultaneous copies of the same browser request.
            $suppressed = $wpdb->suppress_errors(true);
            try {
                $result = $wpdb->query($wpdb->prepare('INSERT INTO ' . self::table()
                    . " (request_key,payload_hash,actor,binding,state,payload,receipt,remote_id,message,created_at,updated_at) VALUES (%s,%s,%d,%s,'queued',%s,%s,'','',%d,%d)",
                    $key, $hash, $actor, $binding, $encrypted, $receipt, $now, $now));
            } finally { $wpdb->suppress_errors($suppressed); }
            // Read by the stable key, not a possibly changed last_insert_id on a shared connection.
            $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE request_key=%s', $key), ARRAY_A);
            self::read_error();
            if (!$existing || ($result !== false && (int) $result !== 1)) throw new RuntimeException('无法持久保存朋友圈任务，未提交发布。');
        }
        if (!hash_equals((string) $existing['payload_hash'], $hash) || !hash_equals((string) $existing['binding'], $binding)) {
            throw new RuntimeException('同一发布请求的内容或微信账号已改变，请重新建立发布请求。');
        }
        return self::parse($existing);
    }

    public static function get($id) {
        global $wpdb;
        if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) return null;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id=%d', (int) $id), ARRAY_A);
        self::read_error();
        return self::parse($row);
    }

    public static function by_request($actor, $uuid) {
        global $wpdb;
        $key = hash('sha256', $actor . '|' . strtolower($uuid));
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE request_key=%s', $key), ARRAY_A);
        self::read_error();
        return $row ? self::parse($row) : null;
    }

    public static function jobs($actor = 0) {
        global $wpdb;
        $where = (int) $actor > 0 ? $wpdb->prepare(' WHERE actor=%d', (int) $actor) : '';
        $rows = $wpdb->get_results('SELECT * FROM ' . self::table() . $where . ' ORDER BY id DESC LIMIT 50', ARRAY_A);
        self::read_error();
        if (!is_array($rows)) throw new RuntimeException('无法读取朋友圈任务列表。');
        $public = array();
        foreach ($rows as $row) {
            $job = self::parse($row);
            $text = $job['payload']['content'] ?? $job['payload']['text'] ?? '';
            $public[] = array_merge(array('id'=>$job['id'],'state'=>$job['state'],
                'format'=>$job['payload']['type'] ?? $job['payload']['format'] ?? '',
                'text'=>self::message(is_string($text) ? $text : ''),
                'remote_id'=>$job['remote_id'],'message'=>self::message($job['message'] ?? ''),
                'created_at'=>$job['created_at'],'updated_at'=>$job['updated_at']), self::public_diagnostics($job['receipt']));
        }
        return $public;
    }

    /** Only normalized diagnostic enums may leave the encrypted execution receipt. */
    public static function public_diagnostics($receipt) {
        $outcomes = array('rejected','preparation_failed','unknown','accepted','confirmed');
        $codes = array('sns_gate_rejected','sns_request_invalid','sns_before_submit_failed','sns_transport_failed',
            'raw_receipt_write_failed','sns_service_rejected','sns_response_base_invalid','sns_object_invalid',
            'sns_identity_mismatch','sns_xml_invalid','legacy_unknown','interrupted','job_record_unreadable',
            'receipt_captured','receipt_parsed','raw_receipt_missing','raw_receipt_mismatch','raw_receipt_invalid',
            'node_error','readback_failed','readback_mismatch','readback_matched','sns_handshake_failed',
            'sns_packet_failed','sns_exchange_failed','sns_envelope_failed','sns_decrypt_failed','receipt_incomplete');
        $receipt = is_array($receipt) ? $receipt : array();
        return array('outcome'=>in_array($receipt['outcome'] ?? null, $outcomes, true) ? $receipt['outcome'] : '',
            'diagnostic_code'=>in_array($receipt['diagnostic_code'] ?? null, $codes, true) ? $receipt['diagnostic_code'] : '');
    }

    private static function message($value) {
        $text = sanitize_text_field(is_string($value) ? $value : '');
        if (function_exists('mb_substr')) return mb_substr($text, 0, 300, 'UTF-8');
        return preg_match('/^.{0,300}/us', $text, $match) ? $match[0] : '';
    }

    public static function transition($id, $from_states, $new_state, $fields = array()) {
        global $wpdb;
        $graph = array(
            'queued'=>array('preparing','cancelled','failed'),
            'waiting_connection'=>array('preparing','cancelled'),
            'preparing'=>array('preparing','waiting_connection','submitting','failed','cancelled'),
            'submitting'=>array('accepted','unknown','failed'),
            'accepted'=>array('accepted','succeeded','unknown','failed'),
            'unknown'=>array('unknown','accepted','succeeded','failed'),
        );
        $from_states = array_values(array_unique((array) $from_states));
        if (!$from_states || !is_string($new_state) || !is_array($fields)) throw new RuntimeException('朋友圈任务状态迁移无效。');
        foreach ($from_states as $from) {
            if (!is_string($from) || !isset($graph[$from]) || !in_array($new_state, $graph[$from], true)) {
                throw new RuntimeException('拒绝重新提交已完成或结果不明的朋友圈任务。');
            }
        }
        $sets = array('state=%s', 'updated_at=%d');
        $values = array($new_state, time());
        foreach ($fields as $key=>$value) {
            if ($key === 'payload' || $key === 'receipt') $value = self::encrypt($value);
            elseif ($key === 'message') $value = self::message($value);
            elseif ($key === 'remote_id') {
                if (!is_string($value) || ($value !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_.-]{0,79}$/D', $value))) throw new RuntimeException('朋友圈发布 ID 无效，未改变任务。');
            } else throw new RuntimeException('拒绝写入未知的朋友圈任务字段。');
            $sets[] = $key . '=%s'; $values[] = $value;
        }
        $values[] = (int) $id;
        $values = array_merge($values, $from_states);
        $sql = 'UPDATE ' . self::table() . ' SET ' . implode(',', $sets) . ' WHERE id=%d AND state IN (' . implode(',', array_fill(0, count($from_states), '%s')) . ')';
        $changed = $wpdb->query($wpdb->prepare($sql, $values));
        if ($changed === false) throw new RuntimeException('朋友圈检查点写入失败，已停止继续发送。');
        return $changed === 1;
    }

    public static function claim($id) { return self::transition($id, array('queued', 'waiting_connection'), 'preparing'); }

    private static function ids($state) {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::table() . ' WHERE state=%s ORDER BY id LIMIT 10', $state));
        self::read_error();
        if (!is_array($ids)) throw new RuntimeException('无法读取朋友圈待处理队列。');
        return array_map('intval', $ids);
    }
    public static function pending() {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::table() . " WHERE state='queued' OR (state='waiting_connection' AND updated_at<=%d) ORDER BY updated_at,id LIMIT 10", time() - 300));
        self::read_error();
        if (!is_array($ids)) { throw new RuntimeException('无法读取朋友圈待处理队列。'); }
        return array_map('intval', $ids);
    }
    public static function accepted() { return self::ids('accepted'); }

    public static function recover() {
        global $wpdb;
        foreach (array(
            array('preparing','failed','准备过程已中断，未自动重新提交。'),
            array('submitting','unknown','提交过程已中断，微信可能已接收；请核对结果，不会自动重发。'),
        ) as $change) {
            $result = $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . ' SET state=%s,message=%s,updated_at=%d WHERE state=%s AND updated_at<%d',
                $change[1], $change[2], time(), $change[0], time() - 900));
            if ($result === false) throw new RuntimeException('无法保存朋友圈中断状态，已停止执行队列。');
        }
    }

    public static function cancel($id) {
        return self::transition($id, array('queued','preparing','waiting_connection'), 'cancelled', array('message'=>'已取消，未提交朋友圈发布。'));
    }
}
