<?php
/** Boughs: local installation details and public repository previews. */
if (!defined('ABSPATH')) exit;

function fieldnotes_distribution_repo() { return 'https://github.com/Roliyal/CROlordWebShare'; }

function fieldnotes_component_copy() {
    return array(
        'journal' => array('description' => '文字、影像与日常，各有舒展的位置。', 'features' => array(array('阅读与记录', '文章、分类、搜索与目录，保持清晰的阅读节奏。'), array('独立页面', '地图、市场观察、日常之物与作品在同一套排版中展开。'), array('轻量呈现', '系统字体、响应式图片与按需交互，适应电脑和手机。'))),
        'echoes' => array('description' => '一处有口令保护的对话空间，连接模型、工具与记录。', 'features' => array(array('独立入口', '先输入访问口令，再进入私人对话空间。'), array('模型与工具', '选择模型、接入 MCP 工具，并在对话中处理文件。'), array('继续对话', '保留会话历史，按原来的上下文继续思考。'))),
        'wayfarer' => array('description' => '把地点放回地图，让一段路与一篇游记相遇。', 'features' => array(array('足迹与区域', '已到访区域、地名和坐标，在同一张地图中呈现。'), array('地点索引', '搜索城市或点选地点，地图随选择平滑切换。'), array('关联游记', '从地点打开对应的旅行笔记，继续阅读。'))),
        'comments' => array('description' => '头像、表情与回复，让交流自然地接着发生。', 'features' => array(array('邮箱头像', '匹配邮箱头像，并记住已填写的评论资料。'), array('图片表情', '编辑时的表情与发表后的显示保持一致。'), array('清楚的对话', '回复放在对应留言下方，其余回复收起，主留言按页浏览。'))),
        'keepsakes' => array('description' => '整理长期使用的物品，也保留选择它的细节。', 'features' => array(array('分类收藏', '按随身、出行、工作和生活整理物品。'), array('规格与数量', '读取支持的商品链接，在详情中选择规格和数量。'), array('购买入口', '确认选择后前往商品页面，收藏与购买各有自己的位置。'))),
        'publisher' => array('description' => '一篇文章，同步到微博、抖音、小红书与 X。', 'features' => array(array('发布前预览', '先核对正文、图片顺序和各平台的呈现方式。'), array('抖音同步', '连接本人创作中心，按平台支持的形式同步图文或视频，并核对作品回执。'), array('按平台安排', '为微博、抖音、小红书和 X 选择内容与同步时间，保留任务记录，结果未确认时不重复发表。'))),
        'seo' => array('description' => '让标题、摘要与站点标识，随内容一起更新。', 'features' => array(array('搜索与分享', '统一首页与文章的标题、摘要、Logo 和结构化信息。'), array('栏目自动读取', '从栏目当前的内容与思想提取关键词，保持搜索说明及时更新。'), array('更新通知与回执', '保存后自动通知已配置的 Google、百度及 IndexNow，逐项查看提交与核对结果。'))),
    );
}

function fieldnotes_components() {
    return crolord_request_value(__FUNCTION__, function () {
        $theme = wp_get_theme();
        $copy = fieldnotes_component_copy();
        $components = array(array_merge(array('id' => 'journal', 'name' => $theme->get('Name'), 'kind' => 'WordPress 主题', 'version' => $theme->get('Version'), 'source' => 'theme/crolord', 'active' => true, 'tagline' => ''), $copy['journal']));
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
        array('mark' => 'cloud', 'title' => '云原生实践', 'name' => 'CROlordCloudNative', 'description' => '应用部署、服务治理与可观测的实践记录。', 'topics' => '云原生 · 微服务 · 可观测', 'intro' => '围绕阿里云的容器、Serverless 与微服务，整理从构建到运行的实践文档。可按自己的环境选择章节，并结合配套代码逐步验证。', 'features' => array(array('构建与部署', 'Jenkins、镜像、ACK 与 SAE 的环境和部署步骤。'), array('微服务治理', 'MSE 灰度、限流熔断、安全与上下线实践。'), array('观测与验证', 'Prometheus、ARMS、SLS、Grafana 与性能压测。')), 'directories' => array(array('部署实践', '第2章 阿里云 kubernentes 应用部署'), array('服务治理', '第4章 微服务治理实践与挑战'), array('可观测', '第5章 可观测思考与实践'))),
        array('mark' => 'code', 'title' => '代码与示例', 'name' => 'CROlordCodelibrary', 'description' => '应用、配置与链路示例，按场景取用。', 'topics' => 'Go · Java · 场景示例', 'intro' => '云原生实践的配套代码库，包含工具链、应用部署、服务治理与可观测示例。各目录是独立场景，需要按对应说明准备依赖；仓库根目录不提供统一构建入口。', 'features' => array(array('应用与配置', '前后端分离、微服务示例及 Kubernetes 配置。'), array('链路与日志', 'Java、Go 的 HTTP、gRPC、结构化日志与链路透传。'), array('按场景运行', '从章节或 README 选择入口，按自己的环境调整资源。')), 'directories' => array(array('应用构建', 'Chapter2KubernetesApplicationBuild'), array('服务治理', 'Chapter4MicroserviceGovern'), array('日志与链路', 'Chapter6Custom'))),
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

/** Current interface captures; attachment data supplies native responsive images. */
function fieldnotes_work_capture($id) {
    $captures = array(
        'journal' => array(334, 1348, 926, 50, 146, 1230, 702, '主题首页'),
        'echoes' => array(317, 1363, 936, 155, 300, 1040, 430, '口令入口'),
        'wayfarer' => array(318, 1348, 926, 46, 153, 1245, 740, '足迹地图'),
        'comments' => array(319, 1348, 926, 122, 253, 1104, 465, '评论编辑器'),
        'keepsakes' => array(320, 1348, 926, 103, 178, 1126, 636, '物品收藏'),
        'publisher' => array(321, 1363, 936, 1083, 248, 265, 430, '文章同步面板'),
    );
    if (!isset($captures[$id])) return null;
    list($attachment, $width, $height, $x, $y, $crop_width, $crop_height, $label) = $captures[$id];
    if (!wp_attachment_is_image($attachment)) return null;
    return array('attachment' => $attachment, 'width' => $width, 'height' => $height, 'x' => $x, 'y' => $y, 'crop_width' => $crop_width, 'crop_height' => $crop_height, 'label' => $label);
}

function fieldnotes_work_image($work, $large = false, $eager = false) {
    if (empty($work['capture'])) return;
    $capture = $work['capture'];
    $style = sprintf('--shot-width:%.5f%%;--shot-x:%.5f%%;--shot-y:%.5f%%;--shot-ratio:%d / %d;--shot-aspect:%.5f;', $capture['width'] / $capture['crop_width'] * 100, -$capture['x'] / $capture['width'] * 100, -$capture['y'] / $capture['height'] * 100, $capture['crop_width'], $capture['crop_height'], $capture['crop_width'] / $capture['crop_height']);
    $scale = $capture['width'] / $capture['crop_width'];
    $sizes = $work['id'] === 'publisher' ? '(max-width: 600px) 680px, 1050px' : sprintf('(max-width: 600px) calc(%.2fvw - %.2fpx), %.0fpx', 100 * $scale, 44 * $scale, ($large ? 650 : 1104) * $scale);
    $attrs = array('class' => 'fn-shot-image', 'alt' => $work['name'] . ' · ' . $capture['label'], 'loading' => $eager ? 'eager' : 'lazy', 'decoding' => 'async', 'sizes' => $sizes);
    if ($eager) $attrs['fetchpriority'] = 'high';
    echo '<span class="fn-shot-frame' . ($capture['crop_height'] > $capture['crop_width'] ? ' is-portrait' : '') . '" style="' . esc_attr($style) . '">';
    echo wp_get_attachment_image($capture['attachment'], $large ? 'full' : 'large', false, $attrs);
    echo '</span>';
}

/** Hidden slides and cropped captures have explicit responsive widths. */
add_filter('wp_get_attachment_image_attributes', function ($attributes) {
    if (isset($attributes['class'], $attributes['sizes']) && strpos(' ' . $attributes['class'] . ' ', ' fn-shot-image ') !== false) $attributes['sizes'] = preg_replace('/^auto\s*,\s*/i', '', $attributes['sizes']);
    return $attributes;
}, 30);

function fieldnotes_work_items() {
    $items = array();
    $repo = fieldnotes_distribution_repo();
    foreach (fieldnotes_components() as $component) {
        $component['capture'] = fieldnotes_work_capture($component['id']);
        $component['preview'] = $component['capture'] ? wp_get_attachment_image_url($component['capture']['attachment'], 'full') : '';
        $component['group'] = 'wordpress';
        $component['mark'] = $component['id'] === 'journal' ? 'wordpress' : $component['id'];
        $component['source_url'] = $repo . '/tree/main/' . $component['source'];
        $component['source_label'] = '源码';
        $component['release_url'] = $component['id'] === 'journal' ? $repo . '/tree/main/dist' : '';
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
    if ($name === 'journal') {
        $hero = crolord_home_hero_image();
        echo '<img src="' . esc_url($hero['src']) . '" srcset="' . esc_attr($hero['srcset']) . '" sizes="(max-width:600px) calc(100vw - 44px), (max-width:1200px) calc(50vw - 68px), 580px" alt="" width="1536" height="1024" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async">';
        return;
    }
    if (!in_array($name, array('cloud-native', 'codelibrary', 'echoes', 'wayfarer', 'comments', 'keepsakes', 'publisher', 'seo'), true)) return;
    $asset = '/assets/previews/hero/' . $name . '.webp';
    $small = '/assets/previews/hero/' . $name . '-640.webp';
    $version = (string) filemtime(get_template_directory() . $asset);
    $base = get_template_directory_uri();
    echo '<img src="' . esc_url(add_query_arg('v', $version, $base . $asset)) . '" srcset="' . esc_url(add_query_arg('v', $version, $base . $small)) . ' 640w, ' . esc_url(add_query_arg('v', $version, $base . $asset)) . ' 1000w" sizes="(max-width:600px) calc(100vw - 44px), (max-width:1200px) calc(50vw - 68px), 580px" alt="" width="1000" height="1250" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async"' . ($eager ? ' fetchpriority="high"' : '') . '>';
}
