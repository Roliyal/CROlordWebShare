<?php
if (!defined('ABSPATH')) { exit; }

/** Public distribution boundary: the Douyin protocol implementation is excluded. */
final class Crolord_Publisher_Douyin_HTTP {
    const UNAVAILABLE_MESSAGE = '此分发包已移除抖音设备环境依赖，抖音连接和自动发表未启用。原会话与任务保留。';
    public static function ready() { return false; }
    public static function node() { return ''; }
    public static function run($op, $input = array(), $before_publish = null, &$diagnostic = null) {
        throw new RuntimeException(self::UNAVAILABLE_MESSAGE);
    }
}
