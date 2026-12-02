<?php
if (!defined('ABSPATH')) { exit; }

/** Read legacy paid API settings and identify frozen jobs. */
final class Crolord_Publisher_Weibo_API {
    const OPTION='crolord_publisher_weibo_api';
    public static function route($p){return ($p['weibo_route']??'')==='official';}
    public static function config(){return wp_parse_args(get_option(self::OPTION,array()),array('uid'=>'','name'=>'','credentials'=>'','revision'=>0,'verified'=>0,'caps'=>array(),'checked'=>0,'image_mb'=>5,'service'=>'','ready'=>false));}
}
