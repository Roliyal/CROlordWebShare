<?php
if (!defined('ABSPATH')) exit;
$studies = array(
    'cloud-native' => array('从一次构建，', '走到稳定运行。', '围绕 ACK、SAE 和 MSE，记录部署、灰度发布、可观测与压测。'),
    'codelibrary' => array('把实践，', '留在代码里。', '从 Vue 到 C++ 的调用链，也有 Go、Java 日志和 SourceMap 示例。'),
    'journal' => array('把日常写下来，', '让远方慢一点。', ''),
    'echoes' => array('把想法，', '放在这里。', '输入口令，选好模型和 MCP 工具，把图片或文档带进对话。'),
    'wayfarer' => array('Wayfarer', '', '沿着足迹索引，找回走过的城市和那时写下的游记。'),
    'comments' => array('让每次交流，', '自然地继续。', '用喜欢的头像和表情，在原来的留言下接着聊。'),
    'keepsakes' => array('生活里的', '长期之选。', '收藏常用之物，选好生活器物后再确认规格和数量。'),
    'publisher' => array('写好一篇，', '再从容地发布。', '预览微博、小红书和微信朋友圈等平台的同步内容。'),
    'seo' => array('让新的内容，', '被慢慢发现。', '预览搜索里的标题、摘要和标识，按白名单提交通知。'),
);
if (!isset($studies[$args['id']])) return;
list($first, $second, $summary) = $studies[$args['id']];
$eager = !empty($args['eager']);
?>
<span class="fn-study-copy"<?php if ($eager) : ?> data-crolord-seo-description="<?php echo esc_attr(trim($first . $second . ' ' . $summary)); ?>"<?php endif; ?>>
    <span class="fn-study-head"><?php echo esc_html($first); ?><?php if ($second !== '') : ?><br><em><?php echo esc_html($second); ?></em><?php endif; ?></span>
    <?php if ($summary !== '') : ?><span class="fn-study-summary"><?php echo esc_html($summary); ?></span><?php endif; ?>
    <span class="fn-study-action"><?php echo $args['id'] === 'journal' ? '开始阅读' : '打开看看'; ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></span>
</span>
<span class="fn-study-photo">
    <?php fieldnotes_study_image($args['id'], $eager); ?>
    <?php if ($args['id'] === 'publisher') : ?><span class="fn-study-wechat" aria-label="微信朋友圈"><?php echo crolord_about_social_icon('wechat'); ?></span><?php endif; ?>
</span>
