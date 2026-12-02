<?php
if (!defined('ABSPATH')) exit;
$revision = $config['revision'];
$labels = self::task_labels();
?>
<div class="wrap crolord-agent-admin">
    <h1>Roliyal Personal Agent</h1>
    <nav class="nav-tab-wrapper" aria-label="Personal Agent">
        <?php foreach ($tabs as $id => $name) : ?>
            <a class="nav-tab<?php echo $id === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::url($id)); ?>"><?php echo esc_html($name); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (($_GET['saved'] ?? '') === '1') : ?><div class="notice notice-success is-dismissible"><p>设置已保存。</p></div><?php endif; ?>

    <?php if ($tab === 'profile') : ?>
        <p class="agent-profile-intro">记住股票和足迹手记的写作偏好。具体行程与持仓素材放在当次对话里。</p>
        <?php self::form('profile', $revision); ?>
        <div class="agent-profile">
            <?php foreach (self::profile_fields() as $key => $field) : ?>
                <section class="agent-profile-field">
                    <div><h2><label for="agent-profile-<?php echo esc_attr($key); ?>"><?php echo esc_html($field['title']); ?></label></h2>
                        <p class="description"><?php echo esc_html($field['hint']); ?></p></div>
                    <textarea id="agent-profile-<?php echo esc_attr($key); ?>" name="profile[<?php echo esc_attr($key); ?>]" rows="4" maxlength="800"><?php echo esc_textarea($config['preferences'][$key] ?? ''); ?></textarea>
                </section>
            <?php endforeach; ?>
            <details class="agent-profile-shared">
                <summary>共同写作约定</summary>
                <label class="screen-reader-text" for="agent-profile-writing">共同写作约定</label>
                <textarea id="agent-profile-writing" name="profile[writing]" rows="5" maxlength="800"><?php echo esc_textarea($config['preferences']['writing'] ?? ''); ?></textarea>
                <label class="agent-profile-enabled"><input type="checkbox" name="enabled" value="1" <?php checked(!empty($config['enabled'])); ?>> 在 Echoes 中使用这些偏好</label>
            </details>
        </div>
        <?php submit_button('保存个人档案'); ?></form>

    <?php elseif ($tab === 'markets') : ?>
        <?php require __DIR__ . '/settings-market-journal-footer.php'; ?>

    <?php elseif ($tab === 'skills') : ?>
        <p>每类内容保留一份当前写法。也可以在 Echoes 的「写法」面板直接修改。</p>
        <ul class="subsubsub">
            <?php foreach ($config['skills'] as $id => $skill) : ?>
                <?php $version = $skill['versions'][$skill['active']]; ?>
                <li><a <?php if ($id === $selected) echo 'class="current"'; ?> href="<?php echo esc_url(self::url('skills', $id)); ?>"><?php echo esc_html($version['title']); ?></a> <span class="count"><?php echo esc_html($skill['enabled'] ? '启用' : '停用'); ?></span></li>
            <?php endforeach; ?>
        </ul>
        <br class="clear">
        <?php
        $skill = $config['skills'][$selected];
        $version = $skill['versions'][$skill['active']];
        self::form('skill', $revision);
        ?>
        <h2><?php echo esc_html($version['title']); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th><label for="agent-skill-id">标识</label></th><td><input id="agent-skill-id" class="regular-text" name="skill_id" value="<?php echo esc_attr($selected); ?>" readonly></td></tr>
            <tr><th><label for="agent-skill-title">名称</label></th><td><input id="agent-skill-title" class="regular-text" name="title" required value="<?php echo esc_attr($version['title']); ?>"></td></tr>
            <tr><th>自动匹配</th><td><label><input type="checkbox" name="skill_enabled" value="1" <?php checked($skill ? $skill['enabled'] : true); ?>> 启用</label></td></tr>
            <tr><th><label for="agent-skill-triggers">匹配词</label></th><td><textarea id="agent-skill-triggers" class="large-text" name="triggers" rows="3"><?php echo esc_textarea(implode(', ', $version['triggers'])); ?></textarea></td></tr>
            <tr><th><label for="agent-skill-steps">工作流程</label></th><td><textarea id="agent-skill-steps" class="large-text" name="workflow" rows="5" required><?php echo esc_textarea(implode("\n", $version['workflow'])); ?></textarea><p class="description">每行一个步骤，共 2 到 8 步。</p></td></tr>
            <tr><th><label for="agent-skill-instructions">Skill 指令</label></th><td><textarea id="agent-skill-instructions" class="large-text" name="skill_instructions" rows="6" required><?php echo esc_textarea($version['instructions']); ?></textarea></td></tr>
        </table>
        <?php submit_button('保存 Skill'); ?></form>

    <?php elseif ($tab === 'permissions') : ?>
        <p>已通过 Echoes 口令的会话可按任务自动调用只读和高风险工具。「可修改」工具与 WordPress 公开发布需要当次确认。</p>
        <?php if (!$catalog) : ?>
            <p><a href="<?php echo esc_url(admin_url('options-general.php?page=fieldnotes-chatgpt')); ?>">前往 Echoes 配置 MCP</a></p>
        <?php else : ?>
            <?php foreach ($catalog as $id => $server) : ?>
                <?php self::form('policy', $revision); ?>
                <input type="hidden" name="catalog" value="<?php echo esc_attr(hash('sha256', wp_json_encode($catalog))); ?>">
                <input type="hidden" name="server_id" value="<?php echo esc_attr($id); ?>">
                <h2><?php echo esc_html($server['name'] . ' · ' . $id); ?></h2>
                <table class="widefat striped"><thead><tr><th scope="col">工具</th><th scope="col">级别</th></tr></thead><tbody>
                    <?php foreach ($server['tools'] as $index => $tool) :
                        $prior = $config['policy'][$id][$tool] ?? array();
                        $risk = ($prior['url'] ?? '') === $server['url'] ? $prior['risk'] : ''; ?>
                        <tr><th scope="row"><code><?php echo esc_html($tool); ?></code></th><td>
                            <select name="risks[<?php echo (int) $index; ?>]" aria-label="<?php echo esc_attr($tool . ' 权限级别'); ?>">
                                <option value="">未授权</option>
                                <?php foreach (self::risk_labels() as $level => $name) : ?><option value="<?php echo esc_attr($level); ?>" <?php selected($level, $risk); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
                            </select>
                        </td></tr>
                    <?php endforeach; ?>
                </tbody></table>
                <?php submit_button('保存此服务的权限'); ?></form>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'tasks') : ?>
        <p>这里记录已保存的草稿、工具调用与读回验证。</p>
        <?php if (is_wp_error($entries)) : ?><div class="notice notice-error inline"><p><?php echo esc_html($entries->get_error_message()); ?></p></div>
        <?php elseif (empty($entries['tasks'])) : ?><p>当前没有任务记录。</p>
        <?php else : foreach ($entries['tasks'] as $task) : ?>
            <details style="margin:18px 0">
                <summary><?php echo esc_html($task['title'] . ' · ' . ($labels[$task['status']] ?? $task['status'])); ?></summary>
                <p><?php echo esc_html($task['skill']['title'] . ' · ' . wp_date('Y-m-d H:i', (int) $task['updated'])); ?></p>
                <ol><?php foreach ($task['plan'] as $step) : ?><li><?php echo esc_html($step); ?></li><?php endforeach; ?></ol>
                <?php if (!empty($task['receipts'])) : ?><ul>
                    <?php foreach ($task['receipts'] as $receipt) : ?>
                        <li><?php echo esc_html($receipt['server'] . ' · ' . $receipt['tool'] . ' · ' . (self::risk_labels()[$receipt['risk']] ?? $receipt['risk']) . ' · ' . ($labels[$receipt['status']] ?? $receipt['status']) . (!empty($receipt['verified_by']) ? ' · 已关联读回' : '')); ?>
                            <code><?php echo esc_html($receipt['id']); ?></code>
                            <?php if (!empty($receipt['evidence'])) : ?><p><?php echo esc_html($receipt['evidence']); ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul><?php endif; ?>
            </details>
        <?php endforeach; endif; ?>

    <?php endif; ?>
</div>
