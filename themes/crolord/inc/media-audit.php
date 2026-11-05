<?php
/** Admin-only, read-only media reference audit. Never deletes or exposes source values. */
if (!defined('ABSPATH')) exit;

function crolord_media_audit_mark($blob, $label, &$entries, $depth = 0) {
    if ($depth > 20) return;
    if (is_array($blob)) {
        foreach ($blob as $value) crolord_media_audit_mark($value, $label, $entries, $depth + 1);
        return;
    }
    if (is_int($blob) || (is_string($blob) && ctype_digit($blob))) {
        if (isset($entries[(int) $blob])) $entries[(int) $blob]['references'][$label] = true;
        return;
    }
    if (!is_string($blob) || $blob === '') return;
    if ($depth < 20) {
        $decoded = json_decode($blob, true);
        if (is_array($decoded)) crolord_media_audit_mark($decoded, $label, $entries, $depth + 1);
        elseif (is_serialized($blob)) {
            $decoded = @unserialize($blob, array('allowed_classes'=>false));
            if (is_array($decoded) || is_string($decoded) || is_int($decoded)) crolord_media_audit_mark($decoded, $label, $entries, $depth + 1);
        }
    }
    $blob = str_replace(array('\\/', '\\u002F'), '/', rawurldecode($blob));
    foreach ($entries as $id => &$entry) {
        if (isset($entry['references'][$label])) continue;
        $found = (bool) preg_match('/(?:wp-image-|attachment[_-]|["\x27](?:id|attachment_id|image_id|media_id)["\x27]\s*:\s*["\x27]?)' . (int) $id . '(?![0-9])/', $blob);
        if (!$found) foreach ($entry['needles'] as $needle) {
            if ($needle !== '' && strpos($blob, $needle) !== false) { $found = true; break; }
        }
        if ($found) $entry['references'][$label] = true;
    }
    unset($entry);
}

function crolord_media_audit_page() {
    if (!current_user_can('manage_options')) return;
    global $wpdb;
    $entries = array(); $complete = true;
    $ids = get_posts(array('post_type'=>'attachment', 'post_status'=>array('inherit','private','publish'), 'posts_per_page'=>-1, 'fields'=>'ids', 'orderby'=>'ID', 'order'=>'ASC', 'no_found_rows'=>true));
    foreach ($ids as $id) {
        $meta = wp_get_attachment_metadata($id);
        $relative = (string) get_post_meta($id, '_wp_attached_file', true);
        $needles = $relative !== '' ? array($relative, wp_basename($relative)) : array();
        foreach ((array) ($meta['sizes'] ?? array()) as $size) if (!empty($size['file'])) $needles[] = $size['file'];
        $entries[(int) $id] = array('title'=>get_the_title($id), 'file'=>$relative, 'needles'=>array_unique($needles), 'references'=>array());
    }
    // Attachment metadata is deliberately excluded: an image's own sizes are not usage.
    $sources = array(
        array("SELECT ID AS cursor_id, CONCAT_WS(' ',post_content,post_excerpt) AS source_value FROM {$wpdb->posts} WHERE post_type<>'attachment' AND ID>%d ORDER BY ID LIMIT 500", '文章、页面或历史版本'),
        array("SELECT m.meta_id AS cursor_id,m.meta_value AS source_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type<>'attachment' AND m.meta_id>%d ORDER BY m.meta_id LIMIT 500", '内容字段或菜单'),
        array("SELECT option_id AS cursor_id,option_value AS source_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_id>%d ORDER BY option_id LIMIT 500", '站点设置或保留记录'),
        array("SELECT meta_id AS cursor_id,meta_value AS source_value FROM {$wpdb->termmeta} WHERE meta_id>%d ORDER BY meta_id LIMIT 500", '分类字段'),
    );
    $jobs = $wpdb->prefix . 'crolord_publisher_jobs';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($jobs))) === $jobs) {
        $sources[] = array("SELECT id AS cursor_id,payload AS source_value FROM {$jobs} WHERE id>%d ORDER BY id LIMIT 500", 'Publisher 任务快照');
    } elseif (class_exists('Crolord_Publisher_Store')) $complete = false;
    foreach ($sources as $source) {
        $cursor = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare($source[0], $cursor), ARRAY_A);
            if ($wpdb->last_error || !is_array($rows)) { $complete = false; break; }
            foreach ($rows as $row) {
                $cursor = (int) $row['cursor_id'];
                crolord_media_audit_mark($row['source_value'], $source[1], $entries);
            }
        } while (count($rows) === 500);
    }
    // Includes the theme's hard-coded project preview IDs and plugin defaults.
    $directories = array(get_template_directory());
    foreach ((array) get_option('active_plugins', array()) as $plugin) {
        $directory = dirname(WP_PLUGIN_DIR . '/' . $plugin);
        if ($directory !== WP_PLUGIN_DIR && is_dir($directory)) $directories[] = $directory;
    }
    foreach (array_unique($directories) as $directory) {
        try {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->isLink() || $file->getSize() > 4194304 || !preg_match('/\.(?:php|css|js|json|html|svg)$/i', $file->getFilename())) continue;
                $data = file_get_contents($file->getPathname());
                if ($data === false) { $complete = false; continue; }
                crolord_media_audit_mark($data, '主题或插件代码', $entries);
                if (strtolower($file->getExtension()) === 'php') foreach (token_get_all($data) as $token) {
                    if (is_array($token) && $token[0] === T_LNUMBER) crolord_media_audit_mark($token[1], '主题或插件代码', $entries);
                }
            }
        } catch (UnexpectedValueException $error) { $complete = false; }
    }
    $candidates = array_filter($entries, function ($entry) { return !$entry['references']; });
    echo '<section class="crolord-media-audit"><h2>媒体引用结果</h2><p>已检查 ' . count($entries) . ' 个附件。';
    echo $complete ? '其中 ' . count($candidates) . ' 个未找到引用，可逐项复核。' : '有一项来源未能完整读取，当前不能确认未引用附件。';
    echo '历史版本与 Publisher 任务引用一并保留；数字匹配采取保守规则，可能多保留。此检查不会删除文件。</p><table class="widefat striped"><thead><tr><th>ID</th><th>媒体</th><th>文件</th><th>引用来源</th></tr></thead><tbody>';
    foreach ($entries as $id => $entry) {
        echo '<tr data-media-id="' . (int) $id . '" data-unreferenced="' . ($complete && !$entry['references'] ? '1' : '0') . '"><td>' . (int) $id . '</td><td><a href="' . esc_url(get_edit_post_link($id)) . '">' . esc_html($entry['title']) . '</a></td><td>' . esc_html($entry['file']) . '</td><td>' . esc_html($entry['references'] ? implode('、', array_keys($entry['references'])) : ($complete ? '未找到引用，待复核' : '未确认')) . '</td></tr>';
    }
    echo '</tbody></table></section>';
}
