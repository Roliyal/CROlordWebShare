<?php
if (!defined('ABSPATH')) exit;
$icon = function ($name, $size = 20) {
    $paths = array(
        'arrow' => '<path d="M12 19V5m-6 6 6-6 6 6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'new' => '<path d="M12 4H7a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-5"/><path d="M11 13.5l.6-3 6.6-6.6a1.9 1.9 0 0 1 2.7 2.7l-6.6 6.6-3.3.3Z"/>',
        'tools' => '<path d="M9 4a3 3 0 1 0 0 6h1v4H9a3 3 0 1 0 3 3v-1h4v1a3 3 0 1 0 3-3h-1v-4h1a3 3 0 1 0-3-3v1h-4V7a3 3 0 0 0-3-3Z"/>',
        'eye' => '<path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/>',
        'chevron' => '<path d="m9 5 7 7-7 7"/>',
        'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'stock' => '<path d="M5 15v3m0-8v2m7-2v8m0-13v2m7 4v7m0-13v3"/><path d="M3.5 12h3v3h-3zM10.5 7h3v3h-3zM17.5 8h3v3h-3z"/>',
        'wayfarer' => '<path d="M19.2 9.4c0 5-7.2 10.7-7.2 10.7S4.8 14.4 4.8 9.4a7.2 7.2 0 1 1 14.4 0Z"/><circle cx="12" cy="9.5" r="2.3"/>',
        'photo' => '<rect x="3.5" y="4.5" width="17" height="15" rx="3"/><circle cx="8.5" cy="9" r="1.5"/><path d="m4 17 5-4 3 2.5 3.5-4 5 4.5"/>',
        'calendar' => '<rect x="3.5" y="5.5" width="17" height="15" rx="2.5"/><path d="M7.5 3.5v4m9-4v4m-13 3h17"/>',
    );
    echo '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
};
?>
<section class="fnchat fnchat-shared is-welcome" data-ready="<?php echo $backend_ready ? '1' : '0'; ?>" data-state="<?php echo $authorized && $this->transport_allowed() ? 'conversation' : 'gate'; ?>" aria-label="Echoes 口令对话">
    <?php if (!$authorized || !$this->transport_allowed()) : ?>
        <div class="fnchat-gate">
            <div class="fnchat-gate-intro">
                <h2>为思绪，<br><span>留一处回响。</span></h2>
                <p class="fnchat-gate-copy">文字、影像，和未完成的念头。<br>在这里，慢慢找到彼此的联系。</p>
            </div>
            <div class="fnchat-gate-entry">
                <span class="fnchat-gate-symbol" aria-hidden="true"><?php $icon('lock', 24); ?></span>
                <?php if (!$this->transport_allowed()) : ?>
                    <p class="fnchat-notice">HTTP 测试已关闭。请使用 HTTPS，或在后台开启 HTTP 测试。</p>
                <?php elseif (!$password_ready || !$page_id) : ?>
                    <p class="fnchat-notice">这处空间尚未准备好。
                    <?php if (current_user_can('manage_options')) : ?><a href="<?php echo esc_url(admin_url('options-general.php?page=fieldnotes-chatgpt')); ?>">完成接入设置</a><?php endif; ?></p>
                <?php else : ?>
                    <form class="fnchat-unlock" novalidate>
                        <h3>欢迎回来。</h3>
                        <label for="fnchat-password">用口令，打开这处空间</label>
                        <div class="fnchat-password-field">
                            <input id="fnchat-password" name="password" type="password" autocomplete="current-password" placeholder="访问口令" maxlength="512" required aria-describedby="fnchat-unlock-status">
                            <button class="fnchat-show-password" type="button" aria-label="显示口令" aria-pressed="false" data-show="显示口令" data-hide="隐藏口令"><?php $icon('eye'); ?></button>
                        </div>
                        <button class="fnchat-enter" type="submit"><span>进入对话</span><?php $icon('chevron', 18); ?></button>
                        <p id="fnchat-unlock-status" class="fnchat-form-status" role="status" aria-live="polite"></p>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php else : ?>
        <?php
        $article_topics = Crolord_Personal_Agent::enabled() ? array_intersect_key(
            require __DIR__ . '/article-topics.php',
            Crolord_Personal_Agent::skills(Crolord_Personal_Agent::config())
        ) : array();
        ?>
        <aside class="fnchat-history-panel" id="fnchat-history" hidden aria-label="历史对话"><header><div><strong>历史对话</strong></div><button type="button" class="fnchat-history-close fnchat-icon-button" aria-label="关闭历史"><?php $icon('close',18); ?></button></header><div class="fnchat-history-list"></div></aside><div class="fnchat-shell">
            <header class="fnchat-toolbar" aria-label="对话操作">
                <?php if ($article_topics) : ?>
                    <div class="fnchat-article-launchers" role="group" aria-label="写作入口">
                        <?php foreach ($article_topics as $skill => $topic) : ?>
                            <button type="button" class="fnchat-icon-button<?php if ($skill === 'market-analyst') echo ' fnchat-stock-entry'; ?>" data-article-topic="<?php echo esc_attr($skill); ?>" aria-haspopup="dialog" aria-controls="fnchat-article-dialog" aria-label="<?php echo esc_attr($topic['title']); ?>" title="<?php echo esc_attr($topic['title']); ?>"><?php $icon($topic['icon'], 18); ?></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="fnchat-tools">
                    <button type="button" class="fnchat-history-toggle fnchat-icon-button" aria-label="历史对话" aria-expanded="false" aria-controls="fnchat-history"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v5l3 2"/></svg></button>
                    <button class="fnchat-export fnchat-icon-button" type="button" aria-label="导出本次对话" title="导出对话"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 15v5h14v-5"/></svg></button>
                    <button class="fnchat-clear fnchat-icon-button" type="button" aria-label="开启新对话" title="新对话"><?php $icon('new', 19); ?><span>新对话</span></button>
                    <button class="fnchat-lock fnchat-icon-button" type="button" aria-label="锁定这处空间" title="锁定"><?php $icon('lock', 18); ?></button>
                </div>
            </header>
            <?php if (!$backend_ready) : ?>
                <p class="fnchat-notice">ChatGPT 尚未连接，暂时无法发送消息。<?php if (current_user_can('manage_options')) : ?><a href="<?php echo esc_url(admin_url('options-general.php?page=fieldnotes-chatgpt')); ?>">连接 ChatGPT</a><?php endif; ?></p>
            <?php endif; ?>
            <button type="button" class="fnchat-earlier" hidden>查看更早的消息</button><div class="fnchat-log" role="log" aria-label="对话记录" aria-live="polite" aria-relevant="additions" tabindex="0">
                <div class="fnchat-welcome">
                    <div class="fnchat-orbit" aria-hidden="true"><svg viewBox="0 0 180 110" fill="none"><ellipse cx="90" cy="55" rx="66" ry="26" transform="rotate(-24 90 55)" stroke="#d2d2d7" stroke-width=".8"/><ellipse cx="90" cy="55" rx="43" ry="43" stroke="#b7b7bc" stroke-width=".8"/><path d="M90 12v86M47 55h86" stroke="#e5e5e8" stroke-width=".8"/><circle cx="127" cy="32" r="4" fill="#1d1d1f"/></svg></div>
                    <p class="fnchat-eyebrow">一方思考的留白</p>
                    <h2>把想法，<span>放在这里。</span></h2>
                    <p class="fnchat-welcome-copy">一段文字，一张照片，或一个尚未成形的念头。</p>
                    <?php if ($article_topics) : ?><div class="fnchat-prompts" role="group" aria-label="手记快捷入口">
                        <?php foreach ($article_topics as $skill => $topic) : ?>
                            <button type="button" data-article-topic="<?php echo esc_attr($skill); ?>" aria-haspopup="dialog" aria-controls="fnchat-article-dialog">
                                <span class="fnchat-prompt-copy">
                                    <strong><?php echo esc_html($topic['label']); ?></strong>
                                    <small><?php echo esc_html($topic['description']); ?></small>
                                </span>
                                <?php $icon('chevron', 14); ?>
                            </button>
                        <?php endforeach; ?>
                    </div><?php endif; ?>
                </div>
            </div>
            <button class="fnchat-latest fnchat-icon-button" type="button" hidden aria-label="回到最新消息">↓ 最新消息</button><div class="fnchat-composer-area">
                <div class="fnchat-connect-panel" id="fnchat-connections" hidden>
                    <div class="fnchat-connect-heading"><strong>MCP tools</strong><button class="fnchat-close-connections fnchat-icon-button" type="button" aria-label="关闭工具列表"><?php $icon('close', 16); ?></button></div>
                    <p class="fnchat-tools-help">选中的 MCP 工具按任务自动调用。</p>
                    <label class="screen-reader-text" for="fnchat-tool-search">搜索工具</label><input id="fnchat-tool-search" class="fnchat-tool-search" type="search" placeholder="搜索工具名称或用途" autocomplete="off">
                    <div class="fnchat-tools-selection"><span class="fnchat-selection-count">已选 0 / 0</span><button type="button" data-tools-bulk="all">全选</button><button type="button" data-tools-bulk="none">取消全选</button></div>
                    <div class="fnchat-connect-list"></div>
                </div>
                <form class="fnchat-compose" enctype="multipart/form-data">
                    <div class="fnchat-attachments" aria-label="待发送附件" hidden></div>
                    <label class="screen-reader-text" for="fnchat-message">输入消息</label>
                    <textarea id="fnchat-message" name="message" rows="2" maxlength="5000" placeholder="把此刻的念头，留在这里…" aria-describedby="fnchat-compose-status" <?php disabled(!$backend_ready); ?>></textarea>
                    <div class="fnchat-compose-bottom">
                        <div class="fnchat-compose-actions">
                            <button class="fnchat-attach fnchat-icon-button" type="button" aria-label="添加附件" title="添加附件" <?php disabled(!$backend_ready || empty($settings['uploads_enabled'])); ?>><?php $icon('plus', 21); ?></button>
                            <button class="fnchat-connections-toggle" type="button" aria-expanded="false" aria-controls="fnchat-connections"><?php $icon('tools', 17); ?><span>MCP tools</span><small class="fnchat-tool-count" hidden>0</small></button>
                            <div class="fnchat-product fnchat-model-controls"><label><span class="screen-reader-text">模型</span><select class="fnchat-model" aria-label="模型"><option value="">读取模型…</option></select></label><label><span class="screen-reader-text">推理强度</span><select class="fnchat-effort" aria-label="推理强度"><option value="">默认强度</option></select></label></div>
                        </div>
                        <button class="fnchat-send" type="submit" aria-label="发送消息" <?php disabled(!$backend_ready); ?>><?php $icon('arrow', 20); ?></button>
                    </div>
                    <input class="fnchat-file-input" type="file" multiple hidden accept=".jpg,.jpeg,.png,.webp,.gif,.svg,.pdf,.txt,.md,.csv,.tsv,.json,.log,.docx,.pptx,.xlsx">
                    <div class="fnchat-drop-label" hidden>放在这里，加入对话</div>
                </form>
                <p id="fnchat-compose-status" class="fnchat-form-status" role="status" aria-live="polite"></p>
                <button class="fnchat-reauth" type="button" hidden>重新验证口令</button>
            </div>
        </div>
        <dialog class="fnchat-preview" aria-labelledby="fnchat-file-preview-title">
            <div class="fnchat-preview-inner"><header><strong id="fnchat-file-preview-title" class="fnchat-preview-title"></strong><button class="fnchat-preview-close fnchat-icon-button" type="button" aria-label="关闭预览"><?php $icon('close'); ?></button></header><div class="fnchat-preview-content"></div></div>
        </dialog>
        <?php if ($article_topics) : ?>
            <?php require __DIR__ . '/article-form.php'; ?>
        <?php endif; ?>
        <dialog class="fnchat-article-dialog fnchat-publication-dialog" id="fnchat-publication" aria-labelledby="fnchat-publication-title">
            <header class="fnchat-article-header"><h2 id="fnchat-publication-title">发布到 Roliyal</h2></header>
            <p class="fnchat-publication-article" data-publication-article hidden></p>
            <p class="fnchat-article-status" data-publication-status role="status" aria-live="polite"></p>
            <footer class="fnchat-article-footer">
                <button type="button" class="fnchat-copy" data-publication-close autofocus>取消</button>
                <a class="fnchat-copy" data-publication-url target="_blank" rel="noopener noreferrer" hidden>查看已发布文章</a>
                <button type="button" class="fnchat-article-submit" data-publication-confirm hidden>确认发布</button>
            </footer>
        </dialog>
    <?php endif; ?>
</section>
