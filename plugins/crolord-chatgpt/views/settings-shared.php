<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap echoes-settings">
    <header class="echoes-settings-header">
        <h1>Echoes</h1>
        <nav aria-label="Echoes">
            <a class="button" href="<?php echo esc_url(Crolord_Personal_Agent::url()); ?>">Roliyal Personal Agent</a>
            <?php if ($page) : ?><a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(get_permalink($page)); ?>">打开 Echoes</a><?php endif; ?>
        </nav>
    </header>
    <?php settings_errors(); ?>
    
    <section data-echoes-account>
        <h2>ChatGPT 账号</h2>
        <p data-account-status role="status"><?php echo !empty($account['connected'])?esc_html('已登录 '.($account['email']??'ChatGPT').' · '.($account['plan']??'').''):esc_html($account['message']??'尚未登录。点击下面的按钮开始。'); ?></p>
        <button type="button" class="button button-primary" data-account-login>登录 ChatGPT</button>
        <button type="button" class="button" data-account-refresh>检查登录状态</button>
        <button type="button" class="button" data-account-logout <?php if(empty($account['connected']))echo 'hidden'; ?>>退出账号</button>
        <p><a data-account-url target="_blank" rel="noopener noreferrer" hidden>打开 OpenAI 官方登录页</a></p>
        <code data-account-code style="font-size:22px;letter-spacing:.1em" hidden></code>

        
        <?php $bridge_key=defined('CROLORD_ECHOES_BRIDGE_KEY_FILE')?CROLORD_ECHOES_BRIDGE_KEY_FILE:'/var/lib/crolord-echoes/bridge.key'; ?>
        <?php if(is_readable($bridge_key)) : ?><p class="description">服务器组件已配置，无需重复安装。运行版本：<?php echo esc_html($account['version']??'尚未读取'); ?>。点击“检查登录状态”可确认连接。</p>
        <?php elseif(empty($account['connected'])) : ?><details style="margin-top:16px"><summary>首次安装服务器组件</summary><p>Docker 版已包含运行组件，由镜像自动启动，无需执行下面的安装命令。若无法连接，请检查容器启动日志与持久化目录权限。</p><p>直接安装在 Linux 服务器时，需要 Node.js 20+、Python 3.9+，运行一次：</p><pre style="white-space:pre-wrap">sudo bash /var/www/html/wp-content/plugins/crolord-chatgpt/tools/install-server.sh</pre><p>组件只监听本机 17683 端口，无需开放公网端口。安装后回到本页点击登录。</p></details><?php endif; ?>
    </section>
    <form action="options.php" method="post" data-mcp-form>
    <?php settings_fields(self::GROUP); ?>
    <?php $bailian_config=class_exists('Crolord_Echoes_Bailian')?Crolord_Echoes_Bailian::configuration($settings):array('enabled'=>false);$available_models=class_exists('Crolord_Echoes_Bailian')?Crolord_Echoes_Bailian::merge_models($account['models']??array(),$settings):($account['models']??array()); ?>
    <table class="form-table" role="presentation">
     <tr><th><label for="fnchat-password-setting">页面独立口令</label></th><td><input id="fnchat-password-setting" type="password" autocomplete="new-password" maxlength="512" name="<?php echo esc_attr(self::OPTION); ?>[page_password]"><p class="description">留空沿用原口令，填写新值会使旧访问会话失效。至少 8 个字符。</p></td></tr>
     <tr><th><label for="fnchat-model">默认模型</label></th><td><select id="fnchat-model" name="<?php echo esc_attr(self::OPTION); ?>[model]"><option value=""><?php echo !empty($bailian_config['enabled'])&&!empty($bailian_config['fallback'])?'自动：GPT 优先，百炼备用':'自动：优先 GPT‑6.1 Sol（账号可用时）'; ?></option><?php foreach($available_models as $model): ?><option value="<?php echo esc_attr($model['id']); ?>" <?php selected($settings['model'],$model['id']); ?>><?php echo esc_html($model['label'].' · '.$model['id']); ?></option><?php endforeach; ?><?php if($settings['model']!==''&&!in_array($settings['model'],array_column($available_models,'id'),true)): ?><option selected value="<?php echo esc_attr($settings['model']); ?>"><?php echo esc_html($settings['model'].'（当前不可用）'); ?></option><?php endif; ?></select><p class="description">GPT 列表来自当前账号，百炼列表来自下面的配置。回复会标明实际使用的模型与切换状态。</p></td></tr>
     <tr><th><label for="fnchat-default-effort">默认推理强度</label></th><td><select id="fnchat-default-effort" name="<?php echo esc_attr(self::OPTION); ?>[effort]" data-saved="<?php echo esc_attr($settings['effort']); ?>"><option value="">模型默认</option></select><p class="description">high、max 等按模型提供的能力显示，前台可以单独选择。</p></td></tr>
     <tr><th>联网搜索</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[web_search_enabled]" value="1" <?php checked(!empty($settings['web_search_enabled'])); ?>> 允许使用账号支持的官方联网搜索</label></td></tr>
     <tr><th>附件限制</th><td><label>每份 <input type="number" min="1" max="128" name="<?php echo esc_attr(self::OPTION); ?>[max_file_mb]" value="<?php echo (int)$settings['max_file_mb']; ?>"> MB</label> <label>每条最多 <input type="number" min="1" max="12" name="<?php echo esc_attr(self::OPTION); ?>[max_files]" value="<?php echo (int)$settings['max_files']; ?>"> 份</label></td></tr>
     <tr><th>回复文件</th><td><label>每份最多 <input type="number" min="1" max="256" name="<?php echo esc_attr(self::OPTION); ?>[artifact_mb]" value="<?php echo (int)$settings['artifact_mb']; ?>"> MB</label> <label>暂存 <input type="number" min="1" max="30" name="<?php echo esc_attr(self::OPTION); ?>[artifact_days]" value="<?php echo (int)$settings['artifact_days']; ?>"> 天</label><p class="description">文件在设定期限内可预览与下载。</p></td></tr>
     <tr><th><label for="fnchat-instructions">回复偏好</label></th><td><textarea id="fnchat-instructions" class="large-text" rows="4" name="<?php echo esc_attr(self::OPTION); ?>[instructions]"><?php echo esc_textarea($settings['instructions']); ?></textarea></td></tr>
     <tr><th><label for="fnchat-timeout">请求时限</label></th><td><input id="fnchat-timeout" type="number" min="15" max="1800" name="<?php echo esc_attr(self::OPTION); ?>[request_timeout]" value="<?php echo (int)$settings['request_timeout']; ?>"> 秒</td></tr>
     <tr><th>HTTP 测试</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[allow_http_testing]" value="1" <?php checked(!empty($settings['allow_http_testing'])); ?>> 允许现有 HTTP 测试站验证口令与发送文字</label></td></tr>
    </table>
    <h2>阿里百炼</h2>
    <input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[bailian_present]" value="1">
    <table class="form-table" role="presentation">
     <tr><th>模型接口</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[bailian_enabled]" value="1" <?php checked(!empty($settings['bailian_enabled'])); ?>> 启用阿里百炼</label><p class="description">保存 API Key 后生效。<?php echo !empty($bailian_config['enabled'])?'当前已配置。':'当前未启用有效配置，原 GPT 服务继续沿用。'; ?></p></td></tr>
     <tr><th><label for="fnchat-bailian-endpoint">接口地址</label></th><td><input id="fnchat-bailian-endpoint" class="large-text" type="url" maxlength="255" name="<?php echo esc_attr(self::OPTION); ?>[bailian_endpoint]" value="<?php echo esc_attr($settings['bailian_endpoint']??Crolord_Echoes_Bailian::ENDPOINT); ?>"><p class="description">使用北京地域的 API Key；支持默认 DashScope 地址或北京业务空间的专属 HTTPS 地址。</p></td></tr>
     <tr><th><label for="fnchat-bailian-key">API Key</label></th><td><input id="fnchat-bailian-key" class="regular-text" type="password" autocomplete="new-password" maxlength="4096" name="<?php echo esc_attr(self::OPTION); ?>[bailian_key]" value="" placeholder="<?php echo empty($settings['bailian_secret'])?'填写百炼 API Key':'已保存，留空保留'; ?>"><p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[bailian_clear_key]" value="1"> 清除已保存的 API Key</label></p><p class="description">密钥加密保存在本站，只由服务器调用百炼，不发送给访客浏览器。</p></td></tr>
     <tr><th><label for="fnchat-bailian-models">可选模型</label></th><td><textarea id="fnchat-bailian-models" class="large-text" rows="3" name="<?php echo esc_attr(self::OPTION); ?>[bailian_models]"><?php echo esc_textarea(implode("\n",is_array($settings['bailian_models']??null)?$settings['bailian_models']:array('qwen-plus','qwen-flash'))); ?></textarea><p class="description">填写账号已开通的模型 ID，每行一个，最多 16 个。默认提供 qwen-plus、qwen-flash，是否可用取决于百炼账号授权。</p></td></tr>
     <tr><th><label for="fnchat-bailian-model">备用模型</label></th><td><input id="fnchat-bailian-model" class="regular-text" type="text" maxlength="100" name="<?php echo esc_attr(self::OPTION); ?>[bailian_model]" value="<?php echo esc_attr($settings['bailian_model']??'qwen-plus'); ?>"><p class="description">必须填写上面列表中的模型 ID。</p></td></tr>
     <tr><th>自动切换</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[bailian_fallback]" value="1" <?php checked(!isset($settings['bailian_fallback'])||!empty($settings['bailian_fallback'])); ?>> GPT 明确不可用时切换到百炼</label><p class="description">启用后，同一请求及其对话上下文可以转交百炼处理，按百炼账号计费。已产生回复或工具操作的请求会保留结果，避免重复执行；切换时显示实际提供方。</p></td></tr>
    </table>
    <h2>附件与 MCP 工具</h2>
    
    
    
    <input type="hidden" data-mcp-json name="<?php echo esc_attr(self::OPTION); ?>[echoes_mcp_json]" value="">
    <div data-mcp-servers><?php $rows=is_array($settings['echoes_mcp']??null)?$settings['echoes_mcp']:array();if(!$rows)$rows=array(array());foreach($rows as $server)include __DIR__.'/settings-mcp-row.php'; ?></div>
    <template data-mcp-template><?php $server=array();include __DIR__.'/settings-mcp-row.php'; ?></template>
    <p><button type="button" class="button" data-mcp-add>添加 MCP 服务</button> <span data-mcp-count></span></p>
    <noscript><p>编辑 MCP 需要启用 JavaScript，否则保留原配置。</p></noscript>
    <?php submit_button('保存设置'); ?></form>
    
</div>
