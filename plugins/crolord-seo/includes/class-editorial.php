<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Editorial {
    const OPTION = 'crolord_seo_editorial_sources';
    const EVENT = 'crolord_seo_refresh_editorial';

    public static function boot() { add_action(self::EVENT,array(__CLASS__,'refresh_event')); }
    public static function slug($url) { $u=Crolord_SEO_Core::local_url($url); return $u?basename(trim((string)wp_parse_url($u,PHP_URL_PATH),'/')):''; }
    public static function default_rows() {
        $rows=array();
        foreach(array('about'=>'About','wayfarer'=>'Wayfarer','boughs'=>'Boughs','markets'=>'Markets','keepsakes'=>'Keepsakes')as$slug=>$name){
            $post=get_page_by_path($slug);
            if($post&&Crolord_SEO_Core::public_post($post))$rows[]=array('name'=>$name,'url'=>get_permalink($post),'description'=>'','title'=>'','title_auto'=>1,'description_auto'=>1);
        }
        return $rows;
    }
    public static function schedule() { if(!wp_next_scheduled(self::EVENT))wp_schedule_single_event(time()+10,self::EVENT);if(defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON&&!has_action('shutdown',array(__CLASS__,'refresh_event')))add_action('shutdown',array(__CLASS__,'refresh_event'),90); }
    public static function words($text,$terms=array()) {
        // A shared vocabulary is matched against this page only; no topic is assigned by column name.
        $vocabulary=array('写代码','观光影','技术实践','城市漫步','旅行摄影','旅行见闻','日常记录','日常思考','开源项目','WordPress','云原生','AI','可观测','消息队列','OpenTelemetry','Kubernetes','Kafka','MCP','投资理财','市场观察','投资逻辑','市场手记','行情','复盘','长期之选','日常器物','生活器物','数码','极简','摄影','旅行','开源','工具','实践');
        $scores=array();$lower=strtolower($text);
        foreach($vocabulary as$word){$count=preg_match('/^[A-Za-z]/',$word)?preg_match_all('/(?<![A-Za-z0-9])'.preg_quote($word,'/').'(?![A-Za-z0-9])/i',$text):substr_count($lower,strtolower($word));if($count)$scores[$word]=min(12,$count)*3;}
        foreach($terms as$term){$term=Crolord_SEO_Core::text($term,32);if($term!==''&&!in_array($term,array('未分类','Uncategorized'),true))$scores[$term]=($scores[$term]??0)+8;}
        arsort($scores,SORT_NUMERIC);return array_slice(array_keys($scores),0,6);
    }
    public static function extract($html,$row) {
        $paragraphs=array();$headings=array();$links=array();$text='';$preferred='';
        if(class_exists('DOMDocument')){
            $dom=new DOMDocument();$prior=libxml_use_internal_errors(true);$loaded=$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);libxml_clear_errors();libxml_use_internal_errors($prior);
            if(!$loaded)return array();$xpath=new DOMXPath($dom);$main=$xpath->query('//main')->item(0)?:$xpath->query('//*[@id="main-content"]')->item(0);if(!$main)return array();
            // The template marks its actual opening copy, or a summary of its current public data.
            // This avoids turning carousel instructions, chart values or repository manuals into snippets.
            foreach($xpath->query('.//*[@data-crolord-seo-description]',$main)as$node){$preferred=Crolord_SEO_Core::text($node->getAttribute('data-crolord-seo-description')?:$dom->saveHTML($node),120);if($preferred!=='')break;}
            $remove=array();foreach($xpath->query('.//script|.//style|.//nav|.//aside|.//form|.//svg|.//template|.//button|.//select|.//input|.//textarea|.//dialog|.//*[@data-nosnippet or @hidden or @aria-hidden="true" or @role="status" or @role="dialog"]|.//*[@id="comments"]|.//*[contains(concat(" ",normalize-space(@class)," ")," comments-area ") or contains(@class,"screen-reader-text") or contains(@class,"sr-only") or contains(@class,"attribution") or contains(@class,"map-sources") or contains(@class,"indicator-") or contains(@class,"chart-empty")]',$main)as$node)$remove[]=$node;
            foreach($remove as$node)if($node->parentNode)$node->parentNode->removeChild($node);
            foreach($xpath->query('.//h1',$main)as$node)$headings[]=Crolord_SEO_Core::text($node->textContent,150);
            foreach($xpath->query('.//p',$main)as$node)$paragraphs[]=Crolord_SEO_Core::text($node->textContent,300);
            foreach($xpath->query('.//a[@href]',$main)as$node)$links[]=$node->getAttribute('href');
            $text=Crolord_SEO_Core::text($main->textContent,24000);
        }else{
            if(!preg_match('~<main\b[^>]*>(.*?)</main>~is',$html,$match))return array();$main=$match[1];
            if(preg_match('~<([a-z][a-z0-9]*)\b[^>]*\bdata-crolord-seo-description(?:\s*=\s*([\'\"])(.*?)\2)?[^>]*>(.*?)</\1>~is',$main,$lead))$preferred=Crolord_SEO_Core::text(!empty($lead[3])?$lead[3]:$lead[4],120);
            $main=preg_replace('~<(?:section|div)\b[^>]*(?:id\s*=\s*[\'\"]comments[\'\"]|class\s*=\s*[\'\"][^\'\"]*comments-area[^\'\"]*[\'\"])[^>]*>.*$~is','',$main);
            $main=preg_replace('~<(script|style|nav|aside|form|svg|template|button|select|textarea|dialog)\b[^>]*>.*?</\1>~is','',$main);
            // Fallback environments still exclude helper paragraphs and data-source panels.
            $main=preg_replace('~<(p|details)\b[^>]*(?:class\s*=\s*([\'\"])[^\'\"]*(?:screen-reader-text|sr-only|attribution|map-sources|indicator-|chart-empty)[^\'\"]*\2|role\s*=\s*([\'\"])status\3)[^>]*>.*?</\1>~is','',$main);
            if(preg_match_all('~<h1\b[^>]*>(.*?)</h1>~is',$main,$m))foreach($m[1]as$value)$headings[]=Crolord_SEO_Core::text($value,150);
            if(preg_match_all('~<p\b[^>]*>(.*?)</p>~is',$main,$m))foreach($m[1]as$value)$paragraphs[]=Crolord_SEO_Core::text($value,300);
            if(preg_match_all('~<a\b[^>]*href\s*=\s*([\'\"])(.*?)\1~is',$main,$m))$links=$m[2];
            $text=Crolord_SEO_Core::text($main,24000);
        }
        $generic=array(strtolower(Crolord_SEO_Core::text($row['name']??'',80)),strtolower(get_bloginfo('name')));
        $thought='';foreach($headings as$heading)if($heading!==''&&!in_array(strtolower($heading),$generic,true)){$thought=$heading;break;}
        $leads=array();foreach($paragraphs as$p){if($p===''||strlen($p)<15||preg_match('/^(?:请选择|加载|正在|暂无|请先|输入|邮箱|评论|昵称|密码|登录|最多|交互地图需要|启用 JavaScript)/u',$p))continue;$leads[]=$p;if(count($leads)>=3)break;}
        if($preferred)$thought=$preferred;
        if(!$thought)$thought=$leads[0]??'';
        if(!$thought)return array();
        $summary=$thought;if(!$preferred)foreach($leads as$lead)if($lead!==$thought&&strpos($lead,$thought)===false){$summary.=' '.$lead;break;}
        $terms=array();$ids=array();
        foreach(array_unique($links)as$link){$url=Crolord_SEO_Core::public_url(html_entity_decode($link,ENT_QUOTES|ENT_HTML5,'UTF-8'));if(!$url)continue;$id=url_to_postid($url);$post=$id?get_post($id):null;if(!$post||$post->post_type!=='post'||!Crolord_SEO_Core::public_post($post))continue;$ids[$id]=true;if(count($ids)>50)break;
            $text.=' '.Crolord_SEO_Core::text($post->post_title.' '.$post->post_excerpt,500);
            if(function_exists('get_the_terms'))foreach(array('category','post_tag')as$taxonomy){$list=get_the_terms($id,$taxonomy);if(is_array($list))foreach($list as$term)if(!in_array(strtolower($term->name),$generic,true))$terms[]=$term->name;}
        }
        $keywords=self::words($thought.' '.$summary.' '.$text,$terms);
        return array('thought'=>$thought,'description'=>Crolord_SEO_Core::text($summary,120),'keywords'=>$keywords,'linked_posts'=>count($ids),'source_hash'=>hash('sha256',$text.'|'.$summary.'|'.wp_json_encode($keywords)));
    }
    public static function refresh($settings=null) {
        if(Crolord_SEO_Core::conflict()||!get_option('blog_public'))return array('changed'=>array(),'failed'=>0);
        $lock_name='crolord_seo_editorial_lock';$lock=array('until'=>time()+90,'nonce'=>wp_generate_uuid4());$existing=get_option($lock_name);
        if(is_array($existing)&&($existing['until']??0)<time())Crolord_SEO_Discovery::replace_row($lock_name,maybe_serialize($existing));
        if(!add_option($lock_name,$lock,'',false))return array('changed'=>array(),'failed'=>1);
        try{
        $s=$settings?:Crolord_SEO_Core::settings();$old=(array)get_option(self::OPTION,array());$next=$old;$changed=array();$failed=0;
        foreach(Crolord_SEO_Core::sections($s)as$row){$url=Crolord_SEO_Core::public_url($row['url']);if(!$url)continue;
            $response=wp_safe_remote_request($url,array('method'=>'GET','timeout'=>8,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>524288,'cookies'=>array(),'headers'=>array('Cookie'=>'','Cache-Control'=>'no-cache','User-Agent'=>'Crolord-SEO-Editorial/'.CROLORD_SEO_VERSION)));
            $http=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);$parsed=$http===200?self::extract(wp_remote_retrieve_body($response),$row):array();
            if(!$parsed){$failed++;continue;}
            $parsed['at']=time();$parsed['http']=200;$parsed['source_url']=$url;
            if(($old[$url]['source_hash']??'')!==$parsed['source_hash']||($old[$url]['description']??'')!==$parsed['description'])$changed[]=$url;
            $next[$url]=$parsed;
        }
        update_option(self::OPTION,$next,false);update_option('crolord_seo_editorial_refresh_state',array('at'=>time(),'failed'=>$failed),false);return array('changed'=>$changed,'failed'=>$failed);
        }finally{Crolord_SEO_Discovery::replace_row($lock_name,maybe_serialize($lock));}
    }
    public static function refresh_event() {
        $s=Crolord_SEO_Core::settings();$urls=array();foreach(Crolord_SEO_Core::sections($s)as$row)$urls[]=Crolord_SEO_Core::public_url($row['url']);
        Crolord_SEO_Discovery::purge(array_filter($urls));$result=self::refresh($s);
        if($result['changed']){Crolord_SEO_Discovery::purge($result['changed']);Crolord_SEO_Discovery::enqueue(array_merge(array(home_url('/')),$result['changed']));}
    }
    public static function describe($row,$settings=null) {
        $s=$settings?:Crolord_SEO_Core::settings();$url=Crolord_SEO_Core::public_url($row['url']??'');$snapshots=(array)get_option(self::OPTION,array());$source=$url?($snapshots[$url]??array()):array();
        $page=$url?get_post(Crolord_SEO_Core::post_id($url)):null;
        if(!$source&&$page&&Crolord_SEO_Core::public_post($page)){$text=Crolord_SEO_Core::text($page->post_excerpt?:strip_shortcodes($page->post_content),300);$source=array('thought'=>Crolord_SEO_Core::text($page->post_title,100),'description'=>$text,'keywords'=>self::words($page->post_title.' '.$text));}
        $thought=Crolord_SEO_Core::text($source['thought']??$row['name']??'',80);$keywords=array_slice((array)($source['keywords']??array()),0,6);
        $automatic=Crolord_SEO_Core::text($row['name']??'',80)?:($page?Crolord_SEO_Core::text($page->post_title,80):$thought);
        $title_auto=!array_key_exists('title_auto',$row)?empty($row['title']):!empty($row['title_auto']);$description_auto=!array_key_exists('description_auto',$row)||!empty($row['description_auto']);
        return array('keywords'=>$keywords,'thought'=>$thought,'automatic_title'=>$automatic,'title'=>$title_auto||empty($row['title'])?$automatic:Crolord_SEO_Core::text($row['title'],150),'description'=>$description_auto?Crolord_SEO_Core::text($source['description']??'',300):Crolord_SEO_Core::text($row['description']??'',300),'title_auto'=>$title_auto,'description_auto'=>$description_auto,'source_at'=>(int)($source['at']??0),'source_url'=>$url,'linked_posts'=>(int)($source['linked_posts']??0));
    }
}
