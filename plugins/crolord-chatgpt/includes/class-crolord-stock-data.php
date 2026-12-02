<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Stock_Data {
    const DATE = '(?:\d{4}\h*(?:年|[-/.])\h*)?\d{1,2}\h*(?:月|[-/.])\h*\d{1,2}(?!\d)(?:\h*[日号])?|今天|昨天|昨日|前天';

    public static function date_scope($material, DateTimeImmutable $article, DateTimeImmutable $now) {
        $entry = self::material_date($material, '(?:首次买入日|买入日期|入场日)[：:]\h*', '', $article);
        if (!$entry) $entry = self::material_date($material, '(?<![\d/.-])', '\h*[，,]?\h*(?:我(?!\h*(?:想|计划|准备|考虑|打算))[^，,。；\n]{0,16}?)?(?:(?:以|按)\h*[\d.]+\h*元\h*)?(?:半仓|满仓|全仓|顺势)?\h*(?:首次买入|买入|建仓|入场)', $article);
        return array(
            'today' => $now->format('Y-m-d'),
            'closed_through' => ($now->format('Hi') < '1500' ? $now->modify('-1 day') : $now)->format('Y-m-d'),
            'entry' => $entry,
            'article_date' => $article->format('Y-m-d'),
            'article_timestamp' => $article->format('Y-m-d H:i:s'),
        );
    }

    public static function material_date($text, $prefix, $suffix, DateTimeImmutable $now) {
        if (!preg_match('~(?:' . $prefix . ')(?<day>' . self::DATE . ')' . $suffix . '~u', $text, $match)) return null;
        $day = $match['day'];
        $relative = array('今天' => 0, '昨天' => 1, '昨日' => 1, '前天' => 2);
        if (isset($relative[$day])) return $now->modify('-' . $relative[$day] . ' days')->format('Y-m-d');
        if (!preg_match('~^(?:(\d{4})\h*(?:年|[-/.])\h*)?(\d{1,2})\h*(?:月|[-/.])\h*(\d{1,2})(?:\h*[日号])?$~u', $day, $parts)) return null;
        $year = (int) ($parts[1] !== '' ? $parts[1] : $now->format('Y'));
        if (!checkdate((int) $parts[2], (int) $parts[3], $year)) return null;
        $date = sprintf('%04d-%02d-%02d', $year, $parts[2], $parts[3]);
        return $date <= $now->format('Y-m-d') ? $date : null;
    }

    public static function daily($symbol, $closed_through) {
        // Markets already uses Eastmoney as a daily K-line provider. Request the extra fields in the same unadjusted series.
        $end = new DateTimeImmutable($closed_through);
        $quotes = self::rows($symbol, 'quotes', 'kline/get', $closed_through, array(
            'secid' => $symbol['secid'], 'lmt' => 320, 'klt' => 101, 'fqt' => 0,
            'beg' => $end->modify('-550 days')->format('Ymd'), 'end' => $end->format('Ymd'),
            'fields1' => 'f1,f2,f3,f4,f5,f6', 'fields2' => 'f51,f52,f53,f54,f55,f56,f57,f58,f59,f60,f61',
        ));
        $flows = self::rows($symbol, 'flows', 'fflow/daykline/get', $closed_through, array(
            'secid' => $symbol['secid'], 'lmt' => 100, 'klt' => 101,
            'fields1' => 'f1,f2,f3,f7', 'fields2' => 'f51,f52,f53,f54,f55,f56,f57,f58,f59,f60,f61,f62,f63',
        ));
        $daily = $bars = array();
        foreach ($quotes as $date => $row) {
            $close = self::number($row[2] ?? null);
            if ($close === null || $close <= 0) continue;
            $daily[$date] = array('close' => $close, 'amount' => self::number($row[6] ?? null, 0),
                'turnover' => self::number($row[10] ?? null, 0));
            $open = self::number($row[1] ?? null);
            $high = self::number($row[3] ?? null);
            $low = self::number($row[4] ?? null);
            if ($open && $high && $low > 0 && $low <= min($open, $close) && $high >= max($open, $close)) {
                $bars[$date] = array($date, $close, $high, $low, self::number($row[5] ?? null, 0), $open);
            }
        }
        foreach ($flows as $date => $row) {
            $amount = self::number($row[1] ?? null);
            $close = self::number($row[11] ?? null);
            if ($amount !== null && $close !== null && $close > 0) {
                $daily[$date]['main_net'] = $amount;
                $daily[$date]['flow_close'] = $close;
            }
        }
        ksort($bars, SORT_STRING);
        return array('metrics' => $daily, 'bars' => array_values($bars));
    }

    private static function number($value, $minimum = null) {
        if (!is_numeric($value)) return null;
        $number = (float) $value;
        return is_finite($number) && ($minimum === null || $number >= $minimum) ? $number : null;
    }

    private static function rows($symbol, $kind, $path, $closed_through, $query) {
        $key = 'rol_market_card_' . $kind . '_' . strtolower($symbol['canonical']) . '_' . $closed_through;
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        $url = add_query_arg($query, 'https://push2his.eastmoney.com/api/qt/stock/' . $path);
        $response = wp_remote_get($url, array('timeout' => 4, 'redirection' => 0, 'sslverify' => true,
            'limit_response_size' => 262144, 'headers' => array('Accept' => 'application/json', 'User-Agent' => 'Mozilla/5.0')));
        $rows = array();
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
            $payload = json_decode(wp_remote_retrieve_body($response), true);
            $data = $payload['data'] ?? null;
            if ((string) ($data['code'] ?? '') === $symbol['code'] && is_array($data['klines'] ?? null)) {
                foreach (array_slice($data['klines'], -320) as $line) {
                    if (!is_string($line)) continue;
                    $fields = explode(',', $line);
                    if ($fields[0] > $closed_through || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fields[0], $date)
                        || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) continue;
                    $rows[$fields[0]] = $fields;
                }
            }
        }
        set_transient($key, $rows, $rows ? 5 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS);
        return $rows;
    }
}
