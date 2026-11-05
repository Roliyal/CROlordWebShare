<?php
if (!defined('ABSPATH')) exit;
$studies = array(
    'cloud-native' => array('从一次构建，', '走到稳定运行。', '围绕 ACK、SAE、MSE 与可观测，整理从构建到运行的实践。'),
    'codelibrary' => array('把实践，', '留在代码里。', '应用、配置、日志与链路示例，按自己的场景选择与调整。'),
    'journal' => array('把日常写下来，', '让远方慢一点。', ''),
    'echoes' => array('把想法，', '放在这里。', '连接模型与工具，在同一段对话里处理资料，继续思考。'),
    'wayfarer' => array('把路上的片刻，', '收藏在世界的一角。', '从地图上的一枚坐标，重新翻开那时的旅行记录。'),
    'comments' => array('让每次交流，', '自然地继续。', '记住已填写的资料，让头像与回复留在各自的位置。'),
    'keepsakes' => array('生活里的', '长期之选。', '整理长期使用的物品，也保留选择它的细节。'),
    'publisher' => array('写好一篇，', '再从容地发布。', '微博、抖音、小红书与 X，按各平台的方式同步图文或视频。'),
    'seo' => array('让新的内容，', '被慢慢发现。', '标题、摘要与站点标识随内容更新，向搜索引擎自动提交通知。'),
);
if (!isset($studies[$args['id']])) return;
list($first, $second, $summary) = $studies[$args['id']];
?>
<span class="fn-study-copy"<?php if (!empty($args['eager'])) : ?> data-crolord-seo-description="<?php echo esc_attr($first . $second . ($summary !== '' ? ' ' . $summary : '')); ?>"<?php endif; ?>><span class="fn-study-head"><?php echo esc_html($first); ?><br><em><?php echo esc_html($second); ?></em></span><?php if ($summary !== '') : ?><span class="fn-study-summary"><?php echo esc_html($summary); ?></span><?php endif; ?><span class="fn-study-action"><?php echo $args['id'] === 'journal' ? '开始阅读' : '打开看看'; ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></span></span>
<span class="fn-study-photo"><?php fieldnotes_study_image($args['id'], !empty($args['eager'])); ?></span>
