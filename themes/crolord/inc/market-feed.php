<?php
/** Eastmoney's response formats stay behind the existing Markets API. */
if (!defined('ABSPATH')) exit;

function fieldnotes_market_feed_data($route, $query, $timeout = 5) {
    $urls = array(
        'quote' => 'https://push2.eastmoney.com/api/qt/ulist.np/get',
        'minute' => 'https://push2his.eastmoney.com/api/qt/stock/trends2/get',
    );
    if (!isset($urls[$route])) return new WP_Error('market_route', '行情请求类型不受支持。');

    $response = wp_safe_remote_get(add_query_arg($query, $urls[$route]), array(
        'timeout' => $timeout,
        'redirection' => 0,
        'sslverify' => true,
        'limit_response_size' => 262144,
        'headers' => array('Accept' => 'application/json'),
    ));
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return new WP_Error('market_unavailable', '暂时无法连接东方财富行情。');
    }

    $payload = json_decode(wp_remote_retrieve_body($response), true, 32);
    if (!is_array($payload)) return new WP_Error('market_response', '东方财富未返回有效的行情数据。');

    if ((string) ($payload['rc'] ?? '') !== '0' || !is_array($payload['data'] ?? null)) {
        return new WP_Error('market_no_data', '东方财富暂未提供这项行情。');
    }
    return $payload['data'];
}

function fieldnotes_market_feed_symbol_matches($item, $symbol) {
    return is_array($item)
        && ($item['code'] ?? null) === $symbol['code']
        && (string) ($item['market'] ?? '') === $symbol['secid'][0];
}

function fieldnotes_market_feed_positive($value) {
    if (!is_numeric($value)) return null;
    $number = (float) $value;
    return is_finite($number) && $number > 0 ? $number : null;
}

function fieldnotes_market_feed_name($value, $symbol) {
    $name = is_string($value) ? sanitize_text_field($value) : '';
    return $name !== '' ? $name : $symbol['canonical'];
}

function fieldnotes_market_eastmoney_minutes($rows) {
    if (!is_array($rows) || !$rows || count($rows) > 300) {
        return new WP_Error('minute_unavailable', '当前没有可用的分时数据。');
    }

    $date = '';
    $points = array();
    $last_time = '';
    foreach ($rows as $row) {
        $fields = is_string($row) ? explode(',', $row) : array();
        if (!isset($fields[0], $fields[2], $fields[5])
            || !preg_match('/^(\d{4})-(\d{2})-(\d{2}) ([01]\d|2[0-3]):([0-5]\d)$/D', $fields[0], $stamp)
            || !checkdate((int) $stamp[2], (int) $stamp[3], (int) $stamp[1])) {
            return new WP_Error('invalid_minutes', '分时日期或字段格式无效。');
        }

        $time = $stamp[4] . ':' . $stamp[5];
        if (!(($time >= '09:30' && $time <= '11:30') || ($time >= '13:00' && $time <= '15:00'))) continue;

        // f53 is the minute close and f56 is the volume for that minute.
        $price = fieldnotes_market_feed_positive($fields[2]);
        $volume = is_numeric($fields[5]) ? (float) $fields[5] : -1;
        $day = substr($fields[0], 0, 10);
        if ($price === null || !is_finite($volume) || $volume < 0 || ($date !== '' && $date !== $day) || $time <= $last_time) {
            return new WP_Error('invalid_minutes', '分时价格、成交量或时间顺序无效。');
        }

        $date = $day;
        $points[] = array('time' => $time, 'price' => $price, 'volume' => $volume);
        $last_time = $time;
    }
    if (!$points) return new WP_Error('minute_unavailable', '当前没有可用的常规交易时段数据。');
    return array('date' => $date, 'points' => $points);
}

function fieldnotes_market_intraday_eastmoney($symbol) {
    $item = fieldnotes_market_feed_data('minute', array(
        'secid' => $symbol['secid'],
        'fields1' => 'f1,f2,f3,f4,f5,f6,f7,f8,f9,f10,f11,f12,f13',
        'fields2' => 'f51,f52,f53,f54,f55,f56,f57,f58',
        'ndays' => 1,
        'iscr' => 0,
    ));
    if (is_wp_error($item)) return $item;
    if (!fieldnotes_market_feed_symbol_matches($item, $symbol)) {
        return new WP_Error('symbol_mismatch', '东方财富返回的分时代码或市场不匹配。');
    }

    $series = fieldnotes_market_eastmoney_minutes($item['trends'] ?? null);
    if (is_wp_error($series)) return $series;
    return $series + array(
        'symbol' => $symbol['canonical'],
        'name' => fieldnotes_market_feed_name($item['name'] ?? null, $symbol),
        'exchange' => $symbol['exchange'],
        'period' => 'minute',
        'adjust' => 'none',
        'previous_close' => fieldnotes_market_feed_positive($item['preClose'] ?? null)
            ?? fieldnotes_market_feed_positive($item['prePrice'] ?? null),
        'source' => '东方财富',
        'fetched_at' => time(),
        'stale' => false,
    );
}

function fieldnotes_market_eastmoney_quotes($symbols, $timeout = 5) {
    $by_market_id = array_column($symbols, null, 'secid');
    $data = fieldnotes_market_feed_data('quote', array(
        'secids' => implode(',', array_keys($by_market_id)),
        'fields' => 'f2,f12,f13,f14,f18,f124',
        'fltt' => 2,
        'invt' => 2,
    ), $timeout);
    if (is_wp_error($data)) return $data;
    if (!is_array($data['diff'] ?? null)) return new WP_Error('quote_unavailable', '东方财富未返回有效报价。');

    $quotes = array();
    $now = time();
    $zone = new DateTimeZone('Asia/Shanghai');
    foreach ($data['diff'] as $row) {
        if (!is_array($row) || !is_string($row['f12'] ?? null) || !is_numeric($row['f13'] ?? null)) continue;
        $symbol = $by_market_id[$row['f13'] . '.' . $row['f12']] ?? null;
        if (!$symbol) continue;

        $price = fieldnotes_market_feed_positive($row['f2'] ?? null);
        $previous = fieldnotes_market_feed_positive($row['f18'] ?? null);
        $timestamp = filter_var($row['f124'] ?? null, FILTER_VALIDATE_INT);
        if ($price === null || $previous === null || $timestamp < 946684800 || $timestamp > $now + 300) continue;

        $key = $symbol['canonical'];
        $quotes[$key] = array(
            'symbol' => $key,
            'name' => fieldnotes_market_feed_name($row['f14'] ?? null, $symbol),
            'price' => $price,
            'previous_close' => $previous,
            'change' => $price - $previous,
            'percent' => ($price / $previous - 1) * 100,
            'as_of' => (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->format(DATE_ATOM),
            'source' => '东方财富',
            'fetched_at' => $now,
            'stale' => false,
        );
    }
    return $quotes ?: new WP_Error('quote_unavailable', '东方财富暂未提供带交易时间的报价。');
}

