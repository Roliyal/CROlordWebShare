<?php
if (!defined('ABSPATH')) exit;

if (isset($_GET['crolord_profile']) && $_GET['crolord_profile'] === '1') {
    $GLOBALS['crolord_profile_marks'] = array('theme_start' => microtime(true));
    add_action('after_setup_theme', function () {
        if (!crolord_profile_enabled()) { unset($GLOBALS['crolord_profile_marks']); return; }
        if (!defined('SAVEQUERIES')) define('SAVEQUERIES', true);
        $GLOBALS['crolord_profile_marks']['theme_ready'] = microtime(true);
    }, 999);
    foreach (array('init', 'wp', 'wp_head') as $profile_hook) {
        add_action($profile_hook, function () use ($profile_hook) {
            if (crolord_profile_enabled()) $GLOBALS['crolord_profile_marks'][$profile_hook] = microtime(true);
        }, 999);
    }
}
function crolord_profile_server_data() {
    global $wpdb;
    $now = microtime(true);
    $start = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : $now;
    $marks = isset($GLOBALS['crolord_profile_marks']) ? $GLOBALS['crolord_profile_marks'] : array();
    $stages = array();
    $previous = $start;
    foreach ($marks + array('footer' => $now) as $name => $time) {
        $stages[$name] = round(max(0, $time - $previous) * 1000, 2);
        $previous = $time;
    }
    $queries = array(); $query_ms = 0; $captured = 0;
    foreach ((array) $wpdb->queries as $query) {
        if (!is_array($query) || !isset($query[1])) continue;
        $elapsed = (float) $query[1] * 1000;
        $caller = isset($query[2]) ? (string) $query[2] : 'unknown';
        if (!isset($queries[$caller])) $queries[$caller] = array('caller' => $caller, 'count' => 0, 'ms' => 0);
        $queries[$caller]['count']++; $queries[$caller]['ms'] += $elapsed;
        $query_ms += $elapsed; $captured++;
    }
    usort($queries, function ($a, $b) { return $b['ms'] <=> $a['ms']; });
    foreach ($queries as &$query) $query['ms'] = round($query['ms'], 2);
    unset($query);
    $included = array();
    foreach (get_included_files() as $file) {
        if (strpos($file, WP_CONTENT_DIR . '/') !== 0) continue;
        $parts = explode('/', substr($file, strlen(WP_CONTENT_DIR) + 1));
        $name = implode('/', array_slice($parts, 0, 2));
        if (!isset($included[$name])) $included[$name] = 0;
        $included[$name]++;
    }
    return array('php_ms' => round(($now - $start) * 1000, 2), 'queries_total' => (int) $wpdb->num_queries, 'queries_captured' => $captured, 'query_ms' => round($query_ms, 2), 'stages_ms' => $stages, 'top_query_callers' => array_slice($queries, 0, 8), 'included_components' => $included, 'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2));
}

function crolord_profile_enabled() {
    return isset($_GET['crolord_profile']) && $_GET['crolord_profile'] === '1'
        && current_user_can('manage_options')
        && isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'crolord_profile');
}
add_action('template_redirect', function () { if (crolord_profile_enabled()) nocache_headers(); });
add_action('wp_footer', function () {
    if (!crolord_profile_enabled()) return;
    echo '<script type="application/json" id="crolord-server-profile">' . wp_json_encode(crolord_profile_server_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
    echo <<<'HTML'
<script type="application/json" id="crolord-browser-profile"></script>
<aside hidden id="crolord-profile" aria-label="页面性能"><details open><summary>页面性能 · 本浏览器</summary><p>登录状态下的本次导航，单位毫秒。</p><nav aria-label="栏目性能测量"></nav><pre aria-live="polite">正在测量…</pre><details><summary>耗时较长的资源</summary><ul></ul></details></details><button type="button" aria-label="关闭性能面板">关闭</button></aside>
<style>#crolord-profile{position:fixed;right:18px;bottom:18px;z-index:99999;width:min(420px,calc(100vw - 36px));max-height:55vh;overflow:auto;padding:16px 18px;background:#fffffff5;color:#40483f;border:1px solid #dfe4dc;border-radius:14px;box-shadow:0 8px 30px #26332312;font:13px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}#crolord-profile summary{cursor:pointer}#crolord-profile pre{white-space:pre-wrap;font:12px/1.8 ui-monospace,monospace;margin:10px 0}#crolord-profile p,#crolord-profile li{font-size:12px;margin:5px 0;overflow-wrap:anywhere}#crolord-profile ul{padding-left:18px}#crolord-profile button{border:0;background:transparent;color:inherit;font:inherit;padding:4px 0;cursor:pointer}</style>
<script>(function(){'use strict';var panel=document.getElementById('crolord-profile'),perf=window.performance;if(!panel||!perf||!perf.getEntriesByType)return;var lcp=null,tasks=[],observers=[],stopped=false;function observe(type,callback){try{if(!window.PerformanceObserver||!PerformanceObserver.supportedEntryTypes.includes(type))return false;var observer=new PerformanceObserver(callback);observer.observe({type:type,buffered:true});observers.push(observer);return true;}catch(e){return false;}}var longSupported=observe('longtask',function(list){tasks=tasks.concat(list.getEntries());});observe('largest-contentful-paint',function(list){var entries=list.getEntries();if(entries.length)lcp=entries[entries.length-1].startTime;});function ms(value){return typeof value==='number'&&isFinite(value)&&value>=0?Math.round(value)+' ms':'尚未取得';}var profileNav=panel.querySelector('nav'),navigation=window.fieldnotesNavigation;if(profileNav&&navigation)navigation.urls.forEach(function(url,i){var link=document.createElement('a');link.href=url;link.textContent=navigation.labels[i];link.style.cssText='display:inline-block;margin-right:12px;font-size:12px';profileNav.appendChild(link);});function report(){if(stopped)return;var nav=perf.getEntriesByType('navigation')[0];if(!nav)return;var paints=perf.getEntriesByType('paint'),fcp=paints.find(function(e){return e.name==='first-contentful-paint';}),resources=perf.getEntriesByType('resource');var blocking=tasks.reduce(function(n,t){return n+Math.max(0,t.duration-50);},0);panel.querySelector('pre').textContent=['导航来源             '+(nav.deliveryType||'network'),'正文传输             '+nav.transferSize+' B','首字节（请求到响应）  '+ms(nav.responseStart-nav.requestStart),'正文下载             '+ms(nav.responseEnd-nav.responseStart),'首次内容绘制         '+ms(fcp&&fcp.startTime),'最大内容绘制         '+ms(lcp),'DOM 就绪             '+ms(nav.domContentLoadedEventEnd),'页面 load            '+ms(nav.loadEventEnd),'长任务 / 阻塞时间    '+(longSupported?tasks.length+' / '+Math.round(blocking)+' ms':'此浏览器未提供'),'已完成资源           '+resources.length+' 项'].join('\n');var diagnostic=document.getElementById('crolord-browser-profile');function pathOnly(value){try{var u=new URL(value,location.href);return /^https?:$/.test(u.protocol)?u.origin+u.pathname:'embedded';}catch(e){return '';}}if(diagnostic)diagnostic.textContent=JSON.stringify({path:location.pathname,dns_ms:nav.domainLookupEnd-nav.domainLookupStart,connect_ms:nav.connectEnd-nav.connectStart,tls_ms:nav.secureConnectionStart>0?nav.connectEnd-nav.secureConnectionStart:0,redirect_ms:nav.redirectEnd-nav.redirectStart,connection_reused:nav.connectEnd===nav.connectStart,request_wait_ms:nav.responseStart-nav.requestStart,dom_ms:nav.domContentLoadedEventEnd,load_ms:nav.loadEventEnd,fcp_ms:fcp?fcp.startTime:null,lcp_ms:lcp,long_tasks:longSupported?tasks.length:null,blocking_ms:longSupported?blocking:null,resources:resources.map(function(r){return {path:pathOnly(r.name),type:r.initiatorType,start_ms:r.startTime,duration_ms:r.duration,transfer_bytes:r.transferSize,decoded_bytes:r.decodedBodySize,blocking:r.renderBlockingStatus||''};})});var list=panel.querySelector('ul');list.replaceChildren();resources.filter(function(r){return r.duration>150;}).sort(function(a,b){return b.duration-a.duration;}).slice(0,7).forEach(function(r){var item=document.createElement('li'),url=new URL(r.name,location.href);item.textContent=Math.round(r.duration)+' ms · '+url.host+url.pathname+(r.transferSize?' · '+Math.round(r.transferSize/1024)+' KB':'');list.appendChild(item);});if(!list.childNodes.length){var item=document.createElement('li');item.textContent='已完成资源中暂无超过 150 ms 的项目。';list.appendChild(item);}}var timers=[setTimeout(report,1000),setTimeout(report,4000),setTimeout(function(){report();observers.forEach(function(o){o.disconnect();});panel.hidden=false;},9000)];function loaded(){setTimeout(report,100);}window.addEventListener('load',loaded,{once:true});panel.querySelector('button').addEventListener('click',function(){stopped=true;timers.forEach(clearTimeout);observers.forEach(function(o){o.disconnect();});window.removeEventListener('load',loaded);panel.remove();});}());</script>
HTML;
}, 100);
