<?php
/** Boughs: local installation details and public repository previews. */
if (!defined('ABSPATH')) exit;

function fieldnotes_distribution_repo() { return 'https://github.com/Roliyal/CROlordWebShare'; }

function fieldnotes_component_copy() {
    return array(
        'journal' => array(
            'description' => 'Crolord 是 Roliyal 的 WordPress 主题，承载游记、技术实践、市场观察与物品收藏。',
            'features' => array(
                array('首页阅读', '用一篇图文开启首页，往下继续浏览近期文章。'),
                array('独立栏目', 'About、Wayfarer、Boughs、Markets、Keepsakes 和 Echoes 各自展开。'),
                array('文章阅读', '支持站内搜索、浮动目录与图片放大，排版随屏幕调整。'),
            ),
        ),
        'echoes' => array(
            'description' => '输入口令后开启对话，可以选择模型、启用 MCP 工具并附上资料。',
            'features' => array(
                array('独立入口', '使用访问口令进入，也可随时锁定对话。'),
                array('模型与工具', '从 Auto 或可用模型中选择，已选 MCP 工具会按任务调用。'),
                array('附件与历史', '在对话中处理图片和文档，回看历史或导出本次对话。'),
            ),
        ),
        'wayfarer' => array(
            'description' => '在地图上查看到访区域、城市和关联的旅行笔记。',
            'features' => array(
                array('到访地图', '用颜色标明到访区域，放大地图查看城市。'),
                array('足迹索引', '点足迹图标或搜索城市。展开列表和地点详情时，足迹图标会收起。'),
                array('关联游记', '从地点打开对应笔记，关闭详情便回到地图总览。'),
            ),
        ),
        'comments' => array(
            'description' => '在 WordPress 文章下留言，可以使用邮箱头像、图片表情和分层回复。',
            'features' => array(
                array('头像与资料', '按邮箱匹配头像，也可选用本站头像并记住评论资料。'),
                array('图片表情', '在编辑区挑选表情，跟随评论一起展示。'),
                array('分层回复', '在原留言下继续交流，较长的回复列表可展开查看。'),
            ),
        ),
        'keepsakes' => array(
            'description' => '按使用场景收藏物品，在生活器物栏目里挑选规格和数量。',
            'features' => array(
                array('分类与喜欢', '浏览随身之物、出行装备、工作与阅读、生活器物，给常用物品点喜欢。'),
                array('已选之物', '点商品旁的购物车图标，选好几件后再打开列表确认。'),
                array('规格与数量', '为支持的商品选择规格和数量，再前往京东加购。'),
            ),
        ),
        'publisher' => array(
            'description' => '在 WordPress 预览和管理各平台的文章同步，包括微信朋友圈。',
            'features' => array(
                array('发布前预览', '核对正文、图片、链接和平台各自的呈现方式。'),
                array('同步与回执', '管理微博、抖音、小红书和 X 的同步设置、发布时间与任务回执。'),
                array('微信朋友圈', '为新文章配置朋友圈自动同步，可选择图文、视频或文章卡片。'),
            ),
        ),
        'seo' => array(
            'description' => '配置站点的搜索展示、分享信息和可抓取的页面范围。',
            'features' => array(
                array('搜索展示', '预览站名、标题、摘要、站点标识、图标与栏目链接。'),
                array('抓取白名单', '本站的提交清单包含首页和 About、Wayfarer、Boughs、Markets、Keepsakes、Echoes。'),
                array('站点地图和回执', '查看站点地图，向已配置的搜索服务提交通知并核对回执。'),
            ),
        ),
    );
}

function fieldnotes_components() {
    return crolord_request_value(__FUNCTION__, function () {
        $theme = wp_get_theme();
        $copy = fieldnotes_component_copy();
        $components = array(array_merge(array('id' => 'journal', 'name' => $theme->get('Name'), 'kind' => 'WordPress 主题', 'version' => $theme->get('Version'), 'source' => 'themes/crolord', 'active' => true, 'tagline' => ''), $copy['journal']));
        $definitions = array(
            array('echoes', 'Echoes', '对话', 'crolord-chatgpt/crolord-chatgpt.php'),
            array('wayfarer', 'Map', '旅行地图', 'crolord-map/crolord-map.php'),
            array('comments', 'Comment-tools', '评论', 'crolord-comment-tools/crolord-comment-tools.php'),
            array('keepsakes', 'Keepsakes', '日常之物', 'crolord-keepsakes/crolord-keepsakes.php'),
            array('publisher', 'Publisher', '发布', 'crolord-publisher/crolord-publisher.php'),
            array('seo', 'SEO', '搜索与分享', 'crolord-seo/crolord-seo.php'),
        );
        $active = (array) get_option('active_plugins', array());
        $network = is_multisite() ? (array) get_site_option('active_sitewide_plugins', array()) : array();
        foreach ($definitions as $definition) {
            list($id, $name, $kind, $file) = $definition;
            $path = WP_PLUGIN_DIR . '/' . $file;
            $installed = is_readable($path);
            $headers = $installed ? get_file_data($path, array('name' => 'Plugin Name', 'version' => 'Version')) : array();
            $components[] = array_merge(array('id' => $id, 'name' => !empty($headers['name']) ? $headers['name'] : $name, 'kind' => $kind, 'version' => $headers['version'] ?? '', 'source' => 'plugins/' . dirname($file), 'installed' => $installed, 'active' => in_array($file, $active, true) || isset($network[$file]), 'tagline' => ''), $copy[$id]);
        }
        return $components;
    });
}

function fieldnotes_open_source_projects() {
    return array(
        array(
            'mark' => 'cloud', 'title' => '云原生实践', 'name' => 'CROlordCloudNative',
            'description' => '从镜像构建与应用部署，到灰度治理、运行监控与压测。',
            'topics' => 'ACK · SAE · MSE · 可观测',
            'intro' => '按章节记录阿里云容器、Serverless 和微服务的配置与排查过程，配套代码可按场景使用。',
            'features' => array(
                array('构建与部署', 'Jenkins、ACR 镜像和应用配置，以及 ACK 与 SAE 的部署步骤。'),
                array('微服务治理', 'MSE 全链路灰度、限流熔断、服务安全与优雅上下线。'),
                array('观测与压测', '从 Prometheus、Grafana、ARMS 与 SLS 的观测实践继续到 PTS 压测。'),
            ),
            'directories' => array(array('部署实践', '第2章 阿里云 kubernentes 应用部署'), array('服务治理', '第4章 微服务治理实践与挑战'), array('可观测', '第5章 可观测思考与实践')),
        ),
        array(
            'mark' => 'code', 'title' => '代码与示例', 'name' => 'CROlordCodelibrary',
            'description' => '应用配置、结构化日志、SourceMap 与多语言调用链的示例代码。',
            'topics' => 'Vue · Go · Python · Java · C++',
            'intro' => '收录应用部署、微服务治理与可观测代码。每个目录对应一个独立场景，可按 README 准备依赖并启动。',
            'features' => array(
                array('应用与治理', '前后端分离部署、Kubernetes 配置和微服务灰度示例。'),
                array('多语言链路', '用 RUM 与 OpenTelemetry 串起 Vue、Go、Python、Java 和 C++。'),
                array('日志与前端排查', '查看 Java、Go 的结构化日志示例和前端 SourceMap 示例。'),
            ),
            'directories' => array(array('应用构建', 'Chapter2KubernetesApplicationBuild'), array('多语言链路', 'Chapter6Custom/ARMS-Multilingual-Traceid'), array('日志示例', 'Chapter6Custom/ARMS-Log-collect')),
        ),
    );
}

function fieldnotes_work_kind() {
    $kind = isset($_GET['work_kind']) && is_string($_GET['work_kind']) ? sanitize_key(wp_unslash($_GET['work_kind'])) : '';
    return in_array($kind, array('wordpress', 'projects', 'notes'), true) ? $kind : '';
}
function fieldnotes_work_kind_url($kind = '') {
    $url = fieldnotes_section_url('categories');
    return in_array($kind, array('wordpress', 'projects', 'notes'), true) ? add_query_arg('work_kind', $kind, $url) : $url;
}

/** Public work previews bundled with the theme. */
function fieldnotes_work_capture($id) {
    $captures = array(
        'journal' => array('', 2880, 1920, '主题预览'),
        'echoes' => array('', 1440, 960, '对话预览'),
        'wayfarer' => array('screens', 1225, 576, '地图与足迹索引'),
        'comments' => array('', 1440, 960, '评论预览'),
        'keepsakes' => array('screens', 728, 415, '器物列表'),
    );
    if (!isset($captures[$id])) return null;
    list($directory, $width, $height, $label) = $captures[$id];
    return array('directory' => $directory, 'width' => $width, 'height' => $height, 'label' => $label);
}

function fieldnotes_work_asset_image($name, $directory, $width, $height, $sizes, $alt, $eager) {
    $path = '/assets/previews/' . ($directory !== '' ? $directory . '/' : '') . $name;
    $theme = get_template_directory();
    $asset = $path . '.webp';
    if (!is_readable($theme . $asset)) return;
    $version = (string) filemtime($theme . $asset);
    $base = get_template_directory_uri();
    $url = add_query_arg('v', $version, $base . $asset);
    $avif = $directory === 'hero' && is_readable($theme . $path . '.avif') && is_readable($theme . $path . '-640.avif');
    if ($avif) {
        $avif_version = (string) filemtime($theme . $path . '.avif');
        $avif_sources = add_query_arg('v', $avif_version, $base . $path . '-640.avif') . ' 640w, ' . add_query_arg('v', $avif_version, $base . $path . '.avif') . ' ' . $width . 'w';
        printf('<picture><source type="image/avif" srcset="%s" sizes="%s">', esc_attr($avif_sources), esc_attr($sizes));
    }
    echo '<img src="' . esc_url($url) . '"';
    if ($width > 640 && is_readable($theme . $path . '-640.webp')) {
        $small = add_query_arg('v', $version, $base . $path . '-640.webp');
        echo ' srcset="' . esc_attr($small . ' 640w, ' . $url . ' ' . $width . 'w') . '" sizes="' . esc_attr($sizes) . '"';
    }
    echo ' width="' . (int) $width . '" height="' . (int) $height . '" alt="' . esc_attr($alt) . '" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async"' . ($eager ? ' fetchpriority="high"' : '') . '>';
    if ($avif) echo '</picture>';
}

function fieldnotes_work_image($work) {
    if (empty($work['capture'])) return;
    $capture = $work['capture'];
    fieldnotes_work_asset_image($work['id'], $capture['directory'], $capture['width'], $capture['height'],
        '(max-width: 600px) calc(100vw - 64px), (max-width: 800px) calc(100vw - 116px), 530px',
        $work['name'] . ' · ' . $capture['label'], false);
}

function fieldnotes_work_items() {
    $items = array();
    $repo = fieldnotes_distribution_repo();
    foreach (fieldnotes_components() as $component) {
        $component['capture'] = fieldnotes_work_capture($component['id']);
        $component['group'] = 'wordpress';
        $component['mark'] = $component['id'] === 'journal' ? 'wordpress' : $component['id'];
        $component['source_url'] = $repo . '/tree/main/' . $component['source'];
        $component['source_label'] = '源码';
        $component['intro'] = $component['description'];
        $items[] = $component;
    }
    foreach (fieldnotes_open_source_projects() as $project) {
        $items[] = array_merge($project, array('id' => $project['name'], 'name' => $project['title'], 'repository' => $project['name'], 'group' => 'projects', 'kind' => 'GitHub', 'version' => '', 'preview' => '', 'capture' => null, 'source_url' => 'https://github.com/Roliyal/' . $project['name'], 'source_label' => 'GitHub', 'release_url' => '', 'active' => false));
    }
    return $items;
}

/** Two public repositories only. No remote work occurs while rendering Boughs. */
function fieldnotes_work_repository_snapshot($key) {
    $snapshots = array(
        'CROlordCloudNative' => array('branch' => 'main', 'tag' => 'toc', 'published' => '2023-03-01', 'sha' => '23e58396eebc34f54e3c00c2f95a01e3741a3131', 'updated' => '2026-01-22'),
        'CROlordCodelibrary' => array('branch' => 'main', 'tag' => '', 'published' => '', 'sha' => 'c16a42455a3d41234c5e9362d698ae44665484b0', 'updated' => '2026-10-20'),
    );
    return $snapshots[$key] ?? null;
}
function fieldnotes_work_repository_cached($key) {
    $snapshot = fieldnotes_work_repository_snapshot($key);
    if (!$snapshot) return null;
    $cached = get_transient('fn_work_repo_v1_' . $key);
    return is_array($cached) ? array_merge($snapshot, array_intersect_key($cached, $snapshot)) : $snapshot;
}
function fieldnotes_work_repository_ajax() {
    $key = isset($_GET['repository']) && is_string($_GET['repository']) ? sanitize_text_field(wp_unslash($_GET['repository'])) : '';
    $data = fieldnotes_work_repository_cached($key);
    if (!$data) wp_send_json_error(array('message' => '未找到这个项目。'), 404);
    $fresh_key = 'fn_work_repo_fresh_v1_' . $key;
    if (get_transient($fresh_key)) wp_send_json_success($data);
    set_transient($fresh_key, 1, MINUTE_IN_SECONDS);
    $base = 'https://api.github.com/repos/Roliyal/' . rawurlencode($key);
    $options = array('timeout' => 3, 'redirection' => 0, 'limit_response_size' => 65536, 'headers' => array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'Crolord-Boughs'));
    $complete = true;
    foreach (array('commits' => '/commits?per_page=1', 'releases' => '/releases?per_page=1') as $kind => $path) {
        $response = wp_safe_remote_get($base . $path, $options);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) { $complete = false; continue; }
        $json = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($json)) { $complete = false; continue; }
        if ($kind === 'commits' && !empty($json[0]['sha']) && preg_match('/^[a-f0-9]{40}$/', $json[0]['sha'])) {
            $date = substr((string) ($json[0]['commit']['committer']['date'] ?? ''), 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $data['sha'] = $json[0]['sha']; $data['updated'] = $date; }
        } elseif ($kind === 'releases') {
            if (!$json) { $data['tag'] = ''; $data['published'] = ''; }
            elseif (isset($json[0]['tag_name'], $json[0]['published_at'])) {
                $tag = sanitize_text_field($json[0]['tag_name']);
                $date = substr((string) $json[0]['published_at'], 0, 10);
                if (strlen($tag) <= 100 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $data['tag'] = $tag; $data['published'] = $date; }
            }
        }
    }
    set_transient('fn_work_repo_v1_' . $key, $data, 7 * DAY_IN_SECONDS);
    set_transient($fresh_key, 1, $complete ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS);
    wp_send_json_success($data);
}
add_action('wp_ajax_fieldnotes_work_repository', 'fieldnotes_work_repository_ajax');
add_action('wp_ajax_nopriv_fieldnotes_work_repository', 'fieldnotes_work_repository_ajax');

function fieldnotes_work_preview($work, $eager = false) {
    $names = array('CROlordCloudNative' => 'cloud-native', 'CROlordCodelibrary' => 'codelibrary');
    $name = $names[$work['id']] ?? $work['id'];
    if (!in_array($name, array('journal', 'echoes', 'wayfarer', 'comments', 'keepsakes', 'publisher', 'seo', 'cloud-native', 'codelibrary'), true)) return;
    echo '<span class="fn-preview fn-product-preview is-' . esc_attr($name) . '" aria-hidden="true">';
    get_template_part('template-parts/work-study', null, array('id' => $name, 'eager' => $eager));
    echo '</span>';
}

function fieldnotes_study_image($name, $eager = false) {
    $sizes = '(max-width:600px) calc(100vw - 44px), (max-width:1200px) calc(50vw - 68px), (min-width:1600px) min(39vw, 860px), 540px';
    if ($name === 'journal') {
        $hero = crolord_home_hero_image();
        if (!empty($hero['avif_srcset'])) printf('<picture><source type="image/avif" srcset="%s" sizes="%s">', esc_attr($hero['avif_srcset']), esc_attr($sizes));
        echo '<img src="' . esc_url($hero['src']) . '" srcset="' . esc_attr($hero['srcset']) . '" sizes="' . esc_attr($sizes) . '" alt="" width="1536" height="1024" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async"' . ($eager ? ' fetchpriority="high"' : '') . '>';
        if (!empty($hero['avif_srcset'])) echo '</picture>';
        return;
    }
    if (!in_array($name, array('cloud-native', 'codelibrary', 'echoes', 'wayfarer', 'comments', 'keepsakes', 'publisher', 'seo'), true)) return;
    fieldnotes_work_asset_image($name, 'hero', 1000, 1250, $sizes, '', $eager);
}
