<?php
if (!defined('ABSPATH')) exit;

function crks_short($value,$length) {
    if(function_exists('mb_substr'))return mb_substr((string)$value,0,$length);
    return preg_match('/^.{0,'.(int)$length.'}/us',(string)$value,$m)?$m[0]:'';
}
function crks_jd_sku($value) {
    if (!is_scalar($value)) return '';
    return preg_match('/^[1-9][0-9]{4,17}$/D', (string)$value) ? (string)$value : '';
}
function crks_jd_item_url($sku, $source_url = '') {
    if (!crks_jd_sku($sku)) return '';
    $host = strtolower((string) wp_parse_url($source_url, PHP_URL_HOST));
    $health = in_array($host, array('item.jingdonghealth.cn', 'mitem.jingdonghealth.cn'), true);
    return 'https://' . ($health ? 'item.jingdonghealth.cn' : 'item.jd.com') . '/' . $sku . '.html';
}
function crks_jd_sku_from_url($url) {
    if (!is_string($url)) return '';
    $p = wp_parse_url(trim($url));
    $hosts = array('item.jd.com', 'item.m.jd.com', 'item.jingdonghealth.cn', 'mitem.jingdonghealth.cn');
    if (!is_array($p) || !in_array(strtolower($p['scheme'] ?? ''), array('http', 'https'), true) || !in_array(strtolower($p['host'] ?? ''), $hosts, true) || isset($p['user']) || isset($p['pass']) || isset($p['port'])) return '';
    return preg_match('~^/(?:product/)?([1-9][0-9]{4,17})\.html$~D', $p['path'] ?? '', $m) ? $m[1] : '';
}
function crks_jd_product_link($url) { return crks_jd_item_url(crks_jd_sku_from_url($url), is_string($url) ? $url : ''); }
function crks_public_cache_key($product) {
    $sku = crks_jd_sku($product['sku'] ?? '');
    $url = crks_jd_item_url($sku, is_string($product['url'] ?? null) ? $product['url'] : '');
    return 'crks_public_v4_' . (strpos($url, 'https://item.jingdonghealth.cn/') === 0 ? 'health_' : 'jd_') . $sku;
}
function crks_public_catalog($product, $refresh = false, $batch = false) {
    require_once __DIR__ . '/public-catalog.php';
    return crks_public_catalog_fetch($product, $refresh, $batch);
}
