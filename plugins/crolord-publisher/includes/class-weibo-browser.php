<?php
if (!defined('ABSPATH')) { exit; }

/** Read legacy browser settings and frozen job metadata. */
final class Crolord_Publisher_Weibo_Browser {
    const OPTION = 'crolord_publisher_weibo_browser';
    public static function config() {
        return wp_parse_args(get_option(self::OPTION, array()), array('device'=>'','kind'=>'server','token_hash'=>'','pair_hash'=>'','pair_expires'=>0,'uid'=>'','name'=>'','revision'=>1,'enabled'=>false,'seen'=>0,'worker'=>'','status'=>'尚未连接微博执行器','login_until'=>0,'view_until'=>0,'command'=>array(),'image_mb'=>5,'video_mb'=>100));
    }
    public static function route($p) { return ($p['weibo_route']??'')==='browser'; }
    public static function binding($c) { return hash('sha256', $c['device'].'|'.$c['uid'].'|'.$c['revision']); }
}
