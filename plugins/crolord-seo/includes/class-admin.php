<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Admin {
    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_crolord_seo_save', array(__CLASS__, 'save'));
        add_action('wp_ajax_crolord_seo_delivery', array(__CLASS__, 'delivery'));
        add_action('wp_ajax_crolord_seo_inspect_url', array(__CLASS__, 'inspect_url'));
        add_action('wp_ajax_crolord_seo_baidu_transport', array(__CLASS__, 'baidu_transport'));
        add_action('add_meta_boxes', array(__CLASS__, 'boxes'));
        add_action('save_post', array(__CLASS__, 'save_post'), 30, 2);
        add_filter('plugin_action_links_' . plugin_basename(CROLORD_SEO_FILE), array(__CLASS__, 'links'));
    }

    public static function links($links) { array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=crolord-seo')) . '">设置</a>'); return $links; }
    public static function menu() { add_options_page('SEO', 'SEO', 'manage_options', 'crolord-seo', array(__CLASS__, 'page')); }

    public static function assets($hook) {
        $settings = $hook === 'settings_page_crolord-seo';
        if (!$settings) {
            if (!in_array($hook, array('post.php', 'post-new.php'), true)) return;
            $screen = get_current_screen();
            $type = $screen && $screen->post_type ? get_post_type_object($screen->post_type) : null;
            if (!$type || !$type->public || $type->name === 'attachment') return;
        }
        wp_enqueue_style('crolord-seo-admin', plugins_url('assets/admin.css', CROLORD_SEO_FILE), array(), CROLORD_SEO_VERSION);
        if (!$settings) return;
        wp_enqueue_script('crolord-seo-admin', plugins_url('assets/admin.js', CROLORD_SEO_FILE), array(), CROLORD_SEO_VERSION, true);
        wp_enqueue_media();
    }

    public static function input($label, $name, $value, $hint = '', $type = 'text', $extra = '') {
        echo '<label class="cseo-field"><span>' . esc_html($label) . '</span>';
        if ($type === 'textarea') echo '<textarea name="' . esc_attr($name) . '" rows="3" ' . $extra . '>' . esc_textarea($value) . '</textarea>';
        else echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . $extra . '>';
        if ($hint) echo '<small>' . esc_html($hint) . '</small>';
        echo '</label>';
    }

    public static function media($label, $key, $id, $selected, $fallback, $fallback_label) {
        $image = $selected ?: $fallback;
        echo '<div class="cseo-media cseo-brand" data-selected="' . esc_url($selected) . '" data-fallback="' . esc_url($fallback) . '" data-fallback-label="' . esc_attr($fallback_label) . '">';
        echo '<span>' . esc_html($label) . '</span><img alt="' . esc_attr($label) . '" ' . ($image ? 'src="' . esc_url($image) . '"' : 'hidden') . '>';
        echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . absint($id) . '">';
        echo '<small data-image-source>' . esc_html($selected ? '媒体库已选' : $fallback_label) . '</small>';
        echo '<button type="button" class="button cseo-choose" aria-label="' . esc_attr('选择' . $label) . '">选择图片</button>';
        echo '<button type="button" class="button-link cseo-clear"' . ($id ? '' : ' hidden') . '>使用默认</button></div>';
    }

    public static function status_markup($settings = null) {
        $s = $settings ?? Crolord_SEO_Core::settings();
        $status = (array) get_option(Crolord_SEO_Discovery::STATUS, array());
        $engines = Crolord_SEO_Discovery::engines($s);
        $snapshot = Crolord_SEO_Batches::snapshot($s);
        echo '<div class="cseo-deliveries" data-pending="' . $snapshot['pending'] . '" data-next-due="' . $snapshot['next_due'] . '">';
        foreach (Crolord_SEO_Batches::ENGINES as $key => $label) {
            $configured = isset($engines[$key]);
            $v = $status[$key] ?? array();
            echo '<div><strong>' . esc_html($label) . '</strong><span>';
            if (!$configured) { echo '配置：尚未配置</span></div>'; continue; }
            $current = ($v['scope'] ?? 0) === Crolord_SEO_Core::INDEX_SCOPE && isset($v['credential_key']) && hash_equals(Crolord_SEO_Discovery::proof_key($s,$key),(string)$v['credential_key']);
            $check = $current ? ($v['credential_check'] ?? 'unconfirmed') : 'unconfirmed';
            echo '<span class="cseo-proof-line">配置：' . ($key === 'google' ? 'JSON 已保存' : ($key === 'baidu' ? 'Token 已保存' : '本站验证文件已启用')) . '</span>';
            $check_text = $check === 'verified' ? ($key === 'google' ? '授权换取令牌已通过' : ($key === 'baidu' ? '接口已接受此 Token' : '接口已接受验证文件')) : ($check === 'failed' ? '未通过，请按下方原因处理' : '尚未确认有效性');
            echo '<span class="cseo-proof-line">凭据：' . esc_html($check_text) . '</span>';
            if (!$v || !$current) echo '<span class="cseo-proof-line">提交：等待使用当前配置重新检查</span>';
            else {
                $http = (int) ($v['http'] ?? 0);
                $not_started = isset($v['submission_attempted']) && !$v['submission_attempted'];
                echo '<span class="cseo-proof-line">提交：' . esc_html(($v['ok'] ? '已接收 · ' : ($not_started ? '未开始 · ' : '未确认 · ')) . $v['message']) . '</span>';
                if ($key === 'google' && !empty($v['resource']) && in_array($v['resource'],array(home_url('/'),'sc-domain:' . wp_parse_url(home_url('/'),PHP_URL_HOST)),true)) echo '<span class="cseo-proof-line">本次资源：' . esc_html($v['resource']) . (!empty($v['resource_auto_matched']) ? '（自动匹配已授权资源）' : '') . '</span>';
                if ($key === 'baidu' && ($v['transport_mode'] ?? '') === 'official_http') echo '<small>使用已明确授权的百度官方 HTTP 接口</small>';
                if (!empty($v['readback']['fresh'])) echo '<span class="cseo-proof-line">回读：Search Console 已记录本次站点地图提交</span>';
                elseif (!empty($v['readback']['exists'])) echo '<span class="cseo-proof-line">回读：站点地图记录已存在，本次更新时间待确认</span>';
                elseif ($key === 'google' && !empty($v['ok'])) echo '<span class="cseo-proof-line">回读：接口已接收，站点地图记录暂未回读确认</span>';
                if (!empty($v['readback']['last_submitted'])) echo '<small>Google 记录时间：' . esc_html(wp_date('Y-m-d H:i:s',$v['readback']['last_submitted'])) . '</small>';
                if (!empty($v['at'])) echo '<small>' . esc_html(wp_date('Y-m-d H:i:s', $v['at'])) . ' · ' . ($http ? 'HTTP ' . $http : '无 HTTP 响应') . ' · ' . esc_html(($v['stage'] ?? '') === 'authorization' ? '授权阶段' : (($v['stage'] ?? '') === 'credentials' ? '本地凭据检查' : (($v['stage'] ?? '') === 'property' ? '站点权限检查' : '通知阶段'))) . '</small>';
                if (!empty($v['transport']['curl_errno'])) echo '<small>连接错误编号：' . absint($v['transport']['curl_errno']) . '</small>';
                if (isset($v['provider_code'])) echo '<small>接口业务码：' . absint($v['provider_code']) . '</small>';
                if ($key === 'google' && in_array($v['provider_reason'] ?? '',array('SERVICE_DISABLED','API_DISABLED','accessNotConfigured','ACCESS_TOKEN_SCOPE_INSUFFICIENT','insufficientPermissions','forbidden','PERMISSION_DENIED','UNAUTHENTICATED'),true)) echo '<small>Google 原因：' . esc_html($v['provider_reason']) . '</small>';
                if ($key === 'baidu' && in_array($v['provider_reason'] ?? '',array('over quota','site error','empty content','only 2000 urls are allowed once','token is not valid','not found','internal error, please try later'),true)) echo '<small>百度原因：' . esc_html($v['provider_reason']) . '</small>';
                if (isset($v['accepted_count'])) echo '<small>最近一次请求接收：' . absint($v['accepted_count']) . ' / ' . absint($v['count']) . ' 个网址</small>';
                elseif ($key !== 'google' && isset($v['count'])) echo '<small>本次请求：' . absint($v['count']) . ' 个网址，接收数量未确认</small>';
                if (isset($v['quota_remaining'])) echo '<small>百度当日剩余额度：' . absint($v['quota_remaining']) . '</small>';
                if ($key === 'google' && isset($v['sitemap_count'])) {
                    echo '<p class="cseo-count">本次提交 ' . absint($v['sitemap_count']) . ' 份站点地图索引 · 包含 ' . absint($v['child_sitemaps']) . ' 份子地图 · 覆盖 ' . absint($v['coverage_count']) . ' 个公开网址</p>';
                    echo '<small>地图地址：<a href="' . esc_url(Crolord_SEO_Discovery::sitemap_url()) . '" target="_blank" rel="noopener noreferrer">' . esc_html(Crolord_SEO_Discovery::sitemap_url()) . '</a></small>';
                    $rb = $v['readback'] ?? array();
                    if (isset($rb['pending'])) echo '<small>Google 地图处理：' . ($rb['pending'] ? '等待处理' : '已处理') . '</small>';
                    if (isset($rb['reported_urls'])) echo '<small>Google 回读报告的网址数：' . absint($rb['reported_urls']) . '</small>';
                    else echo '<small>Google 尚未在此回读中返回页面数量；本站覆盖数不代表已抓取或收录数。</small>';
                    if (!empty($rb['last_downloaded'])) echo '<small>Google 最近读取：' . esc_html(wp_date('Y-m-d H:i:s',$rb['last_downloaded'])) . '</small>';
                    if (isset($rb['errors'])) echo '<small>Google 地图错误：' . absint($rb['errors']) . ' · 警告：' . absint($rb['warnings'] ?? 0) . '</small>';
                }
            }
            echo '<p class="cseo-official"><a href="' . esc_url(Crolord_SEO_Verification::console($key)) . '" target="_blank" rel="noopener noreferrer">打开' . esc_html($label) . '官方后台 ↗</a></p>';
            if ($key==='baidu') {
                echo '<small>提交方式：普通收录 API。API 回执不会登记为 sitemap 文件；官方「数据反馈」统计去重后的新增链接，不等于本次 API 接收数量。当前接口没有提供单网址后台受理记录查询字段。</small>';
                $quota=Crolord_SEO_Verification::quota($s);if(($quota['until'] ?? 0)>time())echo '<small>百度因配额暂停发送；预计 ' . esc_html(wp_date('Y-m-d H:i:s',$quota['until'])) . ' 后按小批量重新核对。不会反复全站重推。</small>';
                echo '<p><button type="button" class="button cseo-baidu-retry">排队百度未接收的网址</button></p>';
                $fields=$current ? Crolord_SEO_Verification::response_fields($v) : array();if($fields)echo '<details class="cseo-response"><summary>查看接口实际返回的计数字段</summary><pre>' . esc_html(wp_json_encode($fields,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) . '</pre></details>';
                $map = Crolord_SEO_Discovery::sitemap_page_url();
                echo '<details><summary>在百度 sitemap 通道登记文件</summary><p>百度普通收录 API 和 sitemap 登记使用独立通道。</p><p><a href="' . esc_url($map) . '" target="_blank" rel="noopener noreferrer">' . esc_html($map) . '</a></p></details>';
            } elseif ($key==='indexnow') echo '<small>到 Bing Webmaster Tools 的 IndexNow 报告查看提交网址样本、提交时间与来源。官方页面展示范围以 Bing 实际报告为准；本地列表不是官方后台截图。</small>';
            Crolord_SEO_Batches::markup($key, $snapshot['batches'][$key]);
            echo '</span></div>';
        }
        echo '</div>';
        return $snapshot;
    }

    public static function page() {
        if (!current_user_can('manage_options')) return;
        $s = Crolord_SEO_Core::settings();
        $shown = Crolord_SEO_Core::home_info($s);
        $fixed_copy = Crolord_SEO_Core::uses_fixed_search_copy();
        $auto = $fixed_copy ? $shown : Crolord_SEO_Core::home_info(array_replace($s, array('home_mode'=>'auto','home_description_auto'=>1)));
        $saved = isset($_GET['saved']) && $_GET['saved'] === '1';
        $rows = $s['sections'];
        $editorial_rows = array();
        $allowed = Crolord_SEO_Discovery::public_urls();
        echo '<div class="wrap cseo' . ($s['home_mode'] === 'auto' ? ' cseo-is-auto' : '') . '" data-auto-title="' . esc_attr($auto['title']) . '" data-auto-description="' . esc_attr($auto['description']) . '" data-ajax="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('crolord_seo_delivery')) . '" data-saved="' . ($saved ? '1' : '0') . '">';
        echo '<header class="cseo-header"><div><p class="cseo-eyebrow">ROLIYAL · SEARCH</p><h1>SEO</h1><p>管理站点的搜索展示、抓取白名单与提交通知。</p></div><span class="cseo-version">' . esc_html(CROLORD_SEO_VERSION) . '</span></header>';
        if (Crolord_SEO_Core::conflict()) echo '<div class="notice notice-warning inline"><p>检测到其他 SEO 插件，本插件已暂停前台输出与自动提交，避免重复标记。请只保留一个 SEO 插件负责搜索信息。</p></div>';
        if (!get_option('blog_public')) echo '<div class="notice notice-warning inline"><p>阅读设置目前禁止搜索引擎索引。本插件尊重此设置，不提交网址。需要公开时，请先调整 WordPress 阅读设置。</p></div>';
        if ($saved) echo '<div class="notice notice-success inline"><p>已保存，网页标记已更新。正在向已配置的搜索引擎提交更新通知。</p></div>';
        if (isset($_GET['invalid'])) echo '<div class="notice notice-error inline"><p>有一项输入未通过验证，已保留原值。请检查图片尺寸、栏目网址或搜索引擎凭据。</p></div>';
        echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post" id="cseo-form"><input type="hidden" name="action" value="crolord_seo_save">';
        wp_nonce_field('crolord_seo_save');
        echo '<div class="cseo-layout"><main><section class="cseo-card"><h2>站点与首页</h2><p>' . ($fixed_copy ? '首页与栏目使用已确认的搜索文案。' : '自动读取当前站点标题、简介，以及静态首页的最新摘要。文章标题与摘要也随文章保存自动更新。') . '</p><div class="cseo-two">';
        self::input('站点名称', 'site_name', $s['site_name'], '用于搜索结果中的站点名称。', 'text', 'maxlength="100"' . ($fixed_copy ? ' readonly' : ''));
        self::input('站点别名', 'alternate_name', $s['alternate_name'], '可选，例如中文名或常用简称。', 'text', 'maxlength="100"');
        echo '</div>';
        if ($fixed_copy) {
            self::input('首页搜索标题', 'home_title', $shown['title'], '', 'text', 'readonly');
            self::input('首页摘要', 'description', $shown['description'], '', 'textarea', 'readonly');
        } else {
            echo '<label class="cseo-toggle"><input type="checkbox" name="home_auto" value="1" ' . checked($s['home_mode'], 'auto', false) . '> 自动读取最新首页标题</label><div class="cseo-auto-values"><strong>当前标题</strong><div>' . esc_html($auto['title']) . '</div></div><div class="cseo-custom">';
            self::input('首页搜索标题', 'home_title', $s['home_title'], '自定义模式下使用；不会修改首页可见的大标题。', 'text', 'maxlength="150"');
            echo '</div>';
            echo '<input type="hidden" name="home_description_mode_present" value="1"><label class="cseo-toggle"><input type="checkbox" name="home_description_auto" value="1" ' . checked(!empty($s['home_description_auto']), true, false) . '> 自动读取最新首页摘要</label>';
            self::input('首页摘要', 'description', $shown['description'], '可单独填写摘要，首页标题仍可自动读取。搜索引擎可能按查询重新选取摘要。', 'textarea', 'maxlength="500"' . (!empty($s['home_description_auto']) ? ' readonly' : ''));
        }
        self::input('作者 / 站点负责人', 'person_name', $s['person_name'], '', 'text', 'maxlength="100"');
        echo '<div class="cseo-images">';
        $share = Crolord_SEO_Core::image($s);
        $logo = Crolord_SEO_Core::logo_image($s)['url'] ?? '';
        $search_icon = Crolord_SEO_Core::search_icon($s)['url'] ?? '';
        self::media('站点标识 Logo', 'logo_id', $s['logo_id'], Crolord_SEO_Core::attachment_image(absint($s['logo_id']))['url'] ?? '', $share, '跟随默认分享图片');
        self::media('搜索图标 Icon', 'icon_id', $s['icon_id'], Crolord_SEO_Core::icon_attachment(absint($s['icon_id']))['url'] ?? '', Crolord_SEO_Core::search_icon(array())['url'] ?? '', '跟随站点图标');
        self::media('默认分享图片', 'image_id', $s['image_id'], Crolord_SEO_Core::attachment_image(absint($s['image_id']))['url'] ?? '', Crolord_SEO_Core::image(array()), '跟随站点分享图');
        echo '</div><p class="cseo-help">首页图片站点地图使用 Logo。站点仅声明一个搜索图标，浏览器标签页也会使用该图标。图标请使用方形图片，建议 96 × 96 像素以上的 PNG。</p></section>';
        echo '<section class="cseo-card"><h2>栏目与说明</h2><p>' . ($fixed_copy ? '以下栏目按确认顺序输出固定名称和摘要。' : '自动读取每个栏目的公开页面、开场文字与实际关联文章，提取思想、关键词和摘要。保存设置或更新公开内容后自动刷新。') . '</p><div class="cseo-sections">';
        foreach (array_slice($rows,0,8) as $i=>$row) {
            if ($fixed_copy) {
                echo '<div class="cseo-section"><div class="cseo-two">';
                self::input('栏目名称', 'sections[' . $i . '][name]', $row['name'], '', 'text', 'readonly');
                self::input('栏目网址', 'sections[' . $i . '][url]', $row['url'], '', 'url', 'readonly');
                echo '</div>';
                self::input('栏目摘要', 'sections[' . $i . '][description]', $row['description'], '', 'textarea', 'readonly');
                echo '</div>';
                continue;
            }
            $editorial = $editorial_rows[$i] = Crolord_SEO_Editorial::describe($row,$s);
            echo '<div class="cseo-section"><div class="cseo-two">';
            self::input('栏目名称', 'sections[' . $i . '][name]', $row['name'] ?? '', '', 'text', 'maxlength="80" data-row="name"');
            self::input('栏目网址', 'sections[' . $i . '][url]', $row['url'] ?? '', '', 'url', 'readonly');
            echo '</div>';
            echo '<p class="cseo-thought">' . esc_html($editorial['thought']) . '</p><label class="cseo-toggle"><input type="checkbox" name="sections[' . $i . '][description_auto]" value="1" data-row="description-auto" ' . checked($editorial['description_auto'],true,false) . '> 自动提取栏目思想与摘要</label>';
            self::input('栏目摘要', 'sections[' . $i . '][description]', $editorial['description'], '', 'textarea', 'maxlength="300" data-row="description"' . ($editorial['description_auto'] ? ' readonly' : ''));
            echo '<small class="cseo-source">' . ($editorial['source_at'] ? '已从本栏公开页面提取 · ' . esc_html(wp_date('Y-m-d H:i:s',$editorial['source_at'])) . ' · 关联 ' . $editorial['linked_posts'] . ' 篇公开文章' : '保存后自动提取本栏公开页面；读取失败时保留上次有效结果。') . '</small>';
            echo '<div class="cseo-keywords"><span>当前关键词</span>';
            foreach ($editorial['keywords'] as $word) echo '<b>' . esc_html($word) . '</b>';
            echo '</div><label class="cseo-toggle"><input type="checkbox" name="sections[' . $i . '][title_auto]" value="1" data-row="title-auto" ' . checked($editorial['title_auto'],true,false) . '> 自动使用当前栏目名称作为标题</label>';
            self::input('自动搜索标题', 'sections[' . $i . '][generated_title]', $editorial['automatic_title'], '', 'text', 'readonly data-row="generated-title"');
            echo '<div data-row="custom-title"' . ($editorial['title_auto'] ? ' hidden' : '') . '>';
            self::input('手动搜索标题', 'sections[' . $i . '][title]', $row['title'] ?? '', '关闭自动生成后使用。', 'text', 'maxlength="150"');
            echo '</div>';
            echo '</div>';
        }
        echo '</div></section><section class="cseo-card"><h2>抓取与提交白名单</h2><p>当前允许抓取和提交 ' . count($allowed) . ' 个页面。站点地图、校验文件和站点图标资源按精确地址放行。</p><ul class="cseo-allowed-urls">';
        foreach ($allowed as $url) echo '<li><a href="' . esc_url($url) . '">' . esc_html($url) . '</a></li>';
        echo '</ul><div id="cseo-delivery" aria-live="polite">'; self::status_markup($s); echo '</div><div class="cseo-actions"><button type="button" class="button button-primary" id="cseo-full">提交白名单网址</button><button type="button" class="button cseo-check" id="cseo-check">检查凭据（仅首页）</button></div><p id="cseo-check-result" class="cseo-help" aria-live="polite">百度会跳过内容未变且已有有效 API 回执的网址。接口接收、抓取与收录分别核对。</p>';
        echo '<details class="cseo-engine"><summary>Google · Search Console</summary><p>通过 Google 官方接口提交更新后的站点地图。先在 Google Cloud 启用 Search Console API，创建服务账号，并把服务账号邮箱添加到对应 Search Console 站点且给予提交站点地图所需权限；随后在这里保存 JSON 密钥。</p>';
        self::input('Search Console 资源名称', 'google_property', $s['google_property'], '需与后台完全一致，例如 https://roliyal.com/ 或 sc-domain:roliyal.com。');
        echo '<label class="cseo-toggle"><input type="checkbox" name="google_property_auto" value="1" ' . checked($s['google_property_auto'],1,false) . '> 自动匹配此账号已授权的本站网址或域名资源</label><p class="cseo-help">只选择本站已获得完整权限的资源；不创建资源、不增加 Google 权限。</p>';
        self::input('服务账号 JSON 密钥', 'google_credentials', '', $s['google_credentials'] ? '已保存。留空保留原密钥，内容不会回显。' : '仅首次配置；不会使用普通文章不适用的 Indexing API。', 'textarea', 'autocomplete="off" spellcheck="false" placeholder="粘贴服务账号 JSON 密钥" maxlength="12000"');
        if ($s['google_credentials']) {
            $identity = json_decode(Crolord_SEO_Discovery::secret($s['google_credentials'],true,'google'),true);
            if (is_array($identity) && preg_match('/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+\.gserviceaccount\.com$/D',$identity['client_email'] ?? '')) echo '<p class="cseo-help">已保存的服务账号：' . esc_html($identity['client_email']) . '。若站点权限被拒绝，请在对应 Search Console 站点添加此账号及提交权限。</p>';
        }
        echo '<label><input type="checkbox" name="clear_google" value="1"> 移除已保存的 Google 凭据</label><p><a href="https://developers.google.com/webmaster-tools/v1/sitemaps/submit" target="_blank" rel="noopener noreferrer">官方接口说明 ↗</a></p></details>';
        echo '<details class="cseo-engine"><summary>百度 · 主动推送</summary><p>先在百度搜索资源平台验证本站，再填写「普通收录 → API 提交」中的 Token。默认通过 HTTPS 推送；官方 HTTP 地址需要在下方单独明确授权。</p>';
        self::input('百度推送 Token', 'baidu_token', '', $s['baidu_token'] ? '已保存。留空保留原 Token。' : '在百度搜索资源平台取得。', 'password', 'autocomplete="new-password" maxlength="200"');
        if ($s['baidu_token']) {
            $http_allowed = Crolord_SEO_Discovery::baidu_http_allowed($s);
            echo '<div id="cseo-baidu-transport" data-enabled="' . ($http_allowed ? '1' : '0') . '" data-nonce="' . esc_attr(wp_create_nonce(self::baidu_nonce_action($s))) . '"><p data-transport-status>' . ($http_allowed ? '已授权使用百度官方 HTTP 地址；推送 Token 和公开网址会经明文传输。' : '当前使用 HTTPS 并校验证书。若百度接口证书不匹配，不会自动降级。') . '</p><p>百度搜索资源平台官方公布的普通收录地址为 <code>http://data.zz.baidu.com/urls</code>。启用它会将本站推送 Token 与公开网址以明文发送给百度；不影响本站 HTTPS。</p><label data-transport-consent' . ($http_allowed ? ' hidden' : '') . '><input type="checkbox" id="cseo-baidu-http-consent"> 我允许向百度官方 HTTP 接口明文发送本站推送 Token 和公开网址</label><p><button type="button" class="button" id="cseo-baidu-transport-button"' . ($http_allowed ? '' : ' disabled') . '>' . ($http_allowed ? '后续恢复 HTTPS' : '启用官方 HTTP 并试提交') . '</button></p><p class="cseo-help" role="status" id="cseo-baidu-transport-result">只使用已保存的 Token；更换 Token 后需重新授权 HTTP。</p></div>';
        }
        echo '<label><input type="checkbox" name="clear_baidu" value="1"> 移除已保存的百度 Token</label></details>';
        echo '<details class="cseo-engine"><summary>IndexNow · Bing 及参与的搜索引擎</summary><label class="cseo-toggle"><input type="checkbox" name="indexnow_enabled" value="1" ' . checked($s['indexnow_enabled'], 1, false) . '> 自动通知 IndexNow</label><p>启用后自动生成本站验证文件，并向 IndexNow 提交发生变化的公开网址，无需手动上传文件。</p><p class="cseo-help">此通道适用于参与 IndexNow 的搜索引擎，不能代替 Google 和百度各自的配置。</p>';
        if ($s['indexnow_enabled'] && $s['indexnow_key']) echo '<p><a class="cseo-key-link" href="' . esc_url(home_url('/' . $s['indexnow_key'] . '.txt')) . '" target="_blank" rel="noopener noreferrer">查看本站验证文件 ↗</a></p>';
        echo '</details>';
        echo '<details class="cseo-engine"><summary>站点验证标记</summary><p>验证代码只用于证明站点所有权；不等同于自动推送凭据。填写代码值，不要粘贴整段 HTML。</p><div class="cseo-two">';
        foreach (array('google'=>'Google','bing'=>'Bing','baidu'=>'百度') as $key=>$label) self::input($label . ' 验证代码', $key . '_verification', $s[$key . '_verification'], '', 'text', 'maxlength="200"');
        echo '</div></details><p class="cseo-help">站点地图：<a href="' . esc_url(Crolord_SEO_Discovery::sitemap_url()) . '" target="_blank" rel="noopener noreferrer">' . esc_html(Crolord_SEO_Discovery::sitemap_url()) . '</a></p></section></main>';
        echo '<aside><div class="cseo-card cseo-preview"><span class="cseo-eyebrow">搜索展示预览</span><div class="cseo-result-site"><img alt="" data-brand-preview="icon" ' . ($search_icon ? 'src="' . esc_url($search_icon) . '"' : 'hidden') . '><div><strong data-result="site">' . esc_html($s['site_name']) . '</strong><span>' . esc_html(home_url('/')) . '</span></div></div>';
        echo '<div class="cseo-result-summary"><div><div class="cseo-result-title" data-result="title">' . esc_html($shown['title']) . '</div><p data-result="description">' . esc_html($shown['description']) . '</p></div><img alt="首选图片" data-brand-preview="logo" ' . ($logo ? 'src="' . esc_url($logo) . '"' : 'hidden') . '></div><div class="cseo-result-sections">';
        foreach ($rows as $i => $row) { $editorial=$editorial_rows[$i] ?? Crolord_SEO_Editorial::describe($row,$s); echo '<div><strong>' . esc_html($row['name'] ?? '') . '</strong><span>' . esc_html($editorial['description']) . '</span></div>'; }
        echo '</div><small>示意预览。标题、摘要、图标和栏目链接的最终展示由搜索引擎决定。</small></div><div class="cseo-card cseo-save"><button type="submit" class="button button-primary button-hero">保存并提交通知</button><p>仅对白名单内符合公开条件的地址发出通知。</p></div></aside></div></form></div>';
    }

    public static function sanitized($input, $old, &$invalid) {
        $s = $old;
        foreach (array('site_name'=>100,'alternate_name'=>100,'person_name'=>100,'home_title'=>150,'description'=>500) as $key=>$limit) $s[$key] = Crolord_SEO_Core::text($input[$key] ?? '', $limit);
        if (!$s['site_name']) $s['site_name'] = Crolord_SEO_Core::text(get_bloginfo('name'),100);
        if (!$s['person_name']) $s['person_name'] = $s['site_name'];
        if (!$s['home_title']) $s['home_title'] = $s['site_name'];
        $s['home_mode'] = !empty($input['home_auto']) ? 'auto' : 'custom';
        $s['home_description_auto'] = !empty($input[array_key_exists('home_description_mode_present', $input) ? 'home_description_auto' : 'home_auto']) ? 1 : 0;
        foreach (array('logo_id','icon_id','image_id') as $key) {
            if (!array_key_exists($key, $input)) continue;
            $value = $input[$key];
            if (!is_scalar($value) || !preg_match('/^\d+$/D', (string) $value)) { $invalid = true; continue; }
            $id = absint($value);
            $image = $key === 'icon_id' ? Crolord_SEO_Core::icon_attachment($id) : Crolord_SEO_Core::attachment_image($id);
            if ($id && !$image) { $invalid = true; continue; }
            $s[$key] = $id;
        }
        $s['sections'] = array();
        foreach (array_slice((array) ($input['sections'] ?? array()),0,8) as $i=>$row) {
            if (!is_array($row)) { $invalid = true; continue; }
            $name = Crolord_SEO_Core::text($row['name'] ?? '',80);
            if (strtolower($name) === 'journal') continue;
            if (!$name && empty($row['url'])) continue;
            $url = Crolord_SEO_Core::local_url($row['url'] ?? '');
            if (!$name || !$url || $url === home_url('/') || !in_array($url, Crolord_SEO_Core::canonical_urls(), true)) { $invalid = true; if (isset($old['sections'][$i])) $s['sections'][] = $old['sections'][$i]; continue; }
            $s['sections'][] = array('name'=>$name,'url'=>$url,'description'=>Crolord_SEO_Core::text($row['description'] ?? '',300),'title'=>Crolord_SEO_Core::text($row['title'] ?? '',150),'title_auto'=>!empty($row['title_auto']) ? 1 : 0,'description_auto'=>!empty($row['description_auto']) ? 1 : 0);
        }
        $s['sections'] = Crolord_SEO_Core::section_rows($s['sections']);
        foreach (array('google','bing','baidu') as $engine) {
            $key = $engine . '_verification'; $value = $input[$key] ?? '';
            if (!is_string($value) || ($value !== '' && !preg_match('/^[A-Za-z0-9_=.:-]{1,200}$/D', $value))) { $invalid = true; continue; }
            $s[$key] = $value;
        }
        $s['indexnow_enabled'] = !empty($input['indexnow_enabled']) ? 1 : 0;
        $s['google_property_auto'] = !empty($input['google_property_auto']) ? 1 : 0;
        if ($s['indexnow_enabled'] && !$s['indexnow_key']) { try { $s['indexnow_key'] = bin2hex(random_bytes(16)); } catch (Exception $e) { $invalid = true; $s['indexnow_enabled'] = 0; } }
        if (!empty($input['clear_baidu'])) $s['baidu_token'] = '';
        elseif (!empty($input['baidu_token'])) {
            if (!is_string($input['baidu_token']) || !preg_match('/^[A-Za-z0-9_-]{8,200}$/D', $input['baidu_token'])) $invalid = true;
            else { $encrypted = Crolord_SEO_Discovery::secret($input['baidu_token']); if ($encrypted) $s['baidu_token'] = $encrypted; else $invalid = true; }
        }
        $property = $input['google_property'] ?? home_url('/');
        $domain = 'sc-domain:' . wp_parse_url(home_url('/'), PHP_URL_HOST);
        if ($property !== $domain && $property !== home_url('/')) $invalid = true;
        else $s['google_property'] = $property;
        if (!empty($input['clear_google'])) $s['google_credentials'] = '';
        elseif (!empty($input['google_credentials'])) {
            $json = is_string($input['google_credentials']) && strlen($input['google_credentials']) <= 12000 ? json_decode($input['google_credentials'], true) : null;
            if (!is_array($json) || ($json['type'] ?? '') !== 'service_account' || !preg_match('/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+\.gserviceaccount\.com$/D', $json['client_email'] ?? '') || empty($json['private_key']) || !function_exists('openssl_pkey_get_private')) $invalid = true;
            else {
                $key = openssl_pkey_get_private($json['private_key']);
                $details = $key ? openssl_pkey_get_details($key) : false;
                if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) $invalid = true;
                else {
                    $clean = array('type'=>'service_account','client_email'=>$json['client_email'],'private_key'=>$json['private_key']);
                    if (preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $json['private_key_id'] ?? '')) $clean['private_key_id'] = $json['private_key_id'];
                    $encrypted = Crolord_SEO_Discovery::secret(wp_json_encode($clean), false, 'google');
                    if ($encrypted) $s['google_credentials'] = $encrypted; else $invalid = true;
                }
            }
        }
        $s['modified'] = time();
        return Crolord_SEO_Core::lock_home_copy($s);
    }

    public static function save() {
        if (!current_user_can('manage_options')) wp_die('无权修改 SEO 设置。', '', array('response'=>403));
        check_admin_referer('crolord_seo_save');
        $old = Crolord_SEO_Core::settings(); $invalid = false;
        $new = self::sanitized(wp_unslash($_POST), $old, $invalid);
        update_option(Crolord_SEO_Core::OPTION, $new, false);
        Crolord_SEO_Discovery::settings_saved($old, $new);
        wp_safe_redirect(admin_url('options-general.php?page=crolord-seo&saved=1' . ($invalid ? '&invalid=1' : '')));
        exit;
    }

    public static function delivery() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'无权操作。'),403);
        check_ajax_referer('crolord_seo_delivery');
        $full = isset($_POST['full']) && $_POST['full'] === '1';
        $manual = isset($_POST['check']) && $_POST['check'] === '1';
        $baidu = isset($_POST['retry_baidu']) && $_POST['retry_baidu'] === '1';
        if ((int)$full+(int)$manual+(int)$baidu>1) wp_send_json_error(array('message'=>'请选择一项提交操作。'),400);
        if ($baidu) Crolord_SEO_Batches::enqueue_full(false,array('baidu'));
        elseif ($full) Crolord_SEO_Batches::enqueue_full();
        elseif ($manual) Crolord_SEO_Discovery::enqueue(array(home_url('/')));
        $processed = Crolord_SEO_Discovery::run();
        ob_start(); $snapshot = self::status_markup(); $html = ob_get_clean();
        wp_send_json_success(array('html'=>$html,'processed'=>(bool)$processed,'pending'=>$snapshot['pending'],'next_due'=>$snapshot['next_due']));
    }

    public static function inspect_url() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'无权核验。'),403);
        check_ajax_referer('crolord_seo_delivery');
        $url = isset($_POST['url']) && is_string($_POST['url']) ? Crolord_SEO_Core::public_url(wp_unslash($_POST['url'])) : '';
        if (!$url) wp_send_json_error(array('message'=>'只能核验本站公开网址。'),400);
        $result=Crolord_SEO_Verification::inspect($url);
        wp_send_json_success(array('html'=>Crolord_SEO_Verification::inspection_markup($url),'message'=>$result['message'],'confirmed'=>!empty($result['ok'])));
    }

    public static function baidu_nonce_action($s) {
        return 'crolord_seo_baidu_transport_' . hash_hmac('sha256',home_url('/') . '|' . $s['baidu_token'],wp_salt('auth'));
    }

    /** Explicit consent is separate from saving SEO or checking credentials; bound to this saved token. */
    public static function baidu_transport() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'无权修改推送方式。'),403);
        $s = Crolord_SEO_Core::settings();
        check_ajax_referer(self::baidu_nonce_action($s));
        $mode = $_POST['mode'] ?? '';
        if (!in_array($mode,array('official_http','https'),true) || ($mode === 'official_http' && ($_POST['consent'] ?? '') !== 'allow_token_over_http')) wp_send_json_error(array('message'=>'请明确同意 HTTP 明文发送后再操作。'),400);
        if (!$s['baidu_token'] || !Crolord_SEO_Discovery::secret($s['baidu_token'],true)) wp_send_json_error(array('message'=>'请先保存有效的百度推送 Token。'),400);
        $old = get_option(Crolord_SEO_Core::OPTION,array());
        if (!is_array($old) || ($old['baidu_token'] ?? '') !== $s['baidu_token']) wp_send_json_error(array('message'=>'配置刚刚变化，请刷新后再确认。'),409);
        $next = $old;
        $next['baidu_http_consent'] = $mode === 'official_http' ? Crolord_SEO_Discovery::baidu_consent_signature($s) : '';
        if ($next !== $old && !Crolord_SEO_Discovery::replace_row(Crolord_SEO_Core::OPTION,maybe_serialize($old),$next)) wp_send_json_error(array('message'=>'配置已被更新，请刷新后再确认。'),409);
        if ($mode === 'official_http') Crolord_SEO_Discovery::enqueue(array(home_url('/')),array('baidu'));
        $processed = $mode === 'official_http' ? Crolord_SEO_Discovery::run() : false;
        ob_start(); self::status_markup(); $html = ob_get_clean();
        wp_send_json_success(array('html'=>$html,'enabled'=>$mode === 'official_http','processed'=>$processed));
    }

    public static function boxes() {
        foreach (get_post_types(array('public'=>true)) as $type) if ($type !== 'attachment') add_meta_box('crolord-seo', 'SEO', array(__CLASS__, 'box'), $type, 'normal', 'default');
    }

    public static function box($post) {
        $meta = (array) get_post_meta($post->ID, Crolord_SEO_Core::META, true);
        wp_nonce_field('crolord_seo_post', 'crolord_seo_nonce');
        echo '<div class="cseo-post"><p>留空会自动读取当前标题、摘要或正文。保存 / 发布文章后立即更新网页标记，并向已配置的搜索引擎提交通知。</p>';
        self::input('自定义搜索标题', 'crolord_seo[title]', $meta['title'] ?? '', '当前标题：' . Crolord_SEO_Core::text($post->post_title,130), 'text', 'maxlength="150"');
        self::input('自定义摘要', 'crolord_seo[description]', $meta['description'] ?? '', '当前自动摘要：' . Crolord_SEO_Core::text($post->post_excerpt ?: strip_shortcodes($post->post_content),160), 'textarea', 'maxlength="500"');
        echo '<label><input type="checkbox" name="crolord_seo[noindex]" value="1" ' . checked(get_post_meta($post->ID,'_crolord_seo_noindex',true),'1',false) . '> 不索引此页（同时从站点地图与自动推送中排除）</label></div>';
    }

    public static function save_post($id, $post) {
        if (!isset($_POST['crolord_seo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['crolord_seo_nonce'])), 'crolord_seo_post') || !current_user_can('edit_post',$id) || wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
        $input = isset($_POST['crolord_seo']) && is_array($_POST['crolord_seo']) ? wp_unslash($_POST['crolord_seo']) : array();
        update_post_meta($id, Crolord_SEO_Core::META, array('title'=>Crolord_SEO_Core::text($input['title'] ?? '',150),'description'=>Crolord_SEO_Core::text($input['description'] ?? '',500)));
        if (!empty($input['noindex'])) update_post_meta($id,'_crolord_seo_noindex','1'); else delete_post_meta($id,'_crolord_seo_noindex');
        update_post_meta($id,'_crolord_seo_modified',time());
    }
}
