<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Personal_Agent {
    const OPTION = 'crolord_personal_agent';
    const MENU = 'crolord-personal-agent';
    const NONCE = 'crolord_personal_agent_settings';
    const RUNTIME = '1.22.18';
    const STOCK_COVER_RULE = '让主题为盈亏头图保留原比例、清晰的人物和留白，纸色从四周逐渐淡散到页面底色。用站内预览检查头图与缩略图的过渡。';
    const STOCK_DETAIL_RULE = '以本站「立讯精密，冲高时把两笔都卖了」为行文示例，只参考各阶段如何交代价格位置、当时观察和实际操作。正文用二级标题和短条目，按买入、持有中的变化、实际加减仓和卖出推进。买入注明日期、作者给出的理由和同日已核对的价格位置。持仓跨多个交易日时，用窗口低点、阶段转折或前后收盘的对照说明经过。卖出记录实际成交与部分卖出或清仓，补上同日已核对行情和作者说过的理由或回看。只写会影响判断的量能、资金、支撑压力或实际止损条件。作者没给出动机、股数或风险条件时，沿用核实过的价格和操作记录。新稿自动保存小写英文固定链接，已公开的原手记按原 ID 续写并沿用其链接。';
    const STOCK_VERIFICATION_RULE = '先回读原手记，分别核对首次买入与本次卖出的日期和实际成交均价。每股成本单独核算。按 Markets 未复权日 K 核对各笔成交日期及同日高低区间，成交价缺失、超出区间和行情缺失在对话说明。原文保留历史持有、加仓及减仓经过。部分卖出写「减仓」，确认全部卖出才在最后写「清仓」。清仓同日的持有是清仓前经过。模拟和测试沿用作者标注。';
    const STOCK_PUBLICATION_RULE = '部分卖出、全部卖出或加仓使用核对后的原 WordPress 手记 ID。保留原有买入经过和已确认交易。整理完成后由 Echoes 保存，再用「直接发布」确认，发布到同一篇原手记并读回公开正文。原稿已公开时保留原链接和发布日期。以 WordPress 回执为准，整理完成不能称为已保存或已发布。红包口令存放在本篇设置中，正文和对话回复都不包含口令。表单留空的发出时间从本次发布起计 24 小时。';

    public static function register() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_crolord_personal_agent', array(__CLASS__, 'save'));
        add_filter('fieldnotes_market_holdings', array(__CLASS__, 'market_holdings'));
        add_action('wp_after_insert_post', array('Crolord_Stock_Trade', 'invalidate_published_holdings'), 30, 4);
        add_action('deleted_post', array('Crolord_Stock_Trade', 'invalidate_published_holdings'), 30, 2);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('init', array(__CLASS__, 'migrate_skills'), 20);
    }

    public static function assets($hook) {
        if ($hook !== 'settings_page_' . self::MENU) return;
        wp_enqueue_style('crolord-agent-settings', FIELDNOTES_CHATGPT_URL . 'assets/css/admin.min.css', array(), FIELDNOTES_CHATGPT_VERSION);
        if (($_GET['tab'] ?? '') === 'markets') {
            if (self::can_manage()) Crolord_Market_Journal_Footer::admin_assets();
        }
    }

    public static function market_holdings() {
        return Crolord_Stock_Trade::published_holdings((int) self::config()['owner']);
    }

    public static function profile_fields() {
        return array(
            'stocks' => array('title' => '股票', 'hint' => '持仓过程、操作依据与文章语气。'),
            'wayfarer' => array('title' => '足迹', 'hint' => '旅行与日常的记录方式、图片和地点。'),
        );
    }

    private static function profile_preferences($prior, $defaults) {
        $prior = is_array($prior) ? $prior : array();
        $aliases = array('writing' => array('language', 'writing-tone', 'article-style', 'article-typography', 'site-design', 'editing'),
            'stocks' => array('market-note-style'), 'wayfarer' => array());
        $out = array();
        foreach ($aliases as $key => $old_keys) {
            $value = $prior[$key] ?? null;
            if (!is_string($value)) {
                $parts = array($defaults[$key]);
                foreach ($old_keys as $alias) if (is_string($prior[$alias] ?? null) && trim($prior[$alias]) !== '') $parts[] = trim($prior[$alias]);
                $value = implode("\n", array_unique($parts));
            }
            $out[$key] = strlen($value) > 3500 ? wp_html_excerpt($value, 800, '…') : $value;
        }
        return $out;
    }

    public static function config() {
        static $defaults = null;
        if ($defaults === null) $defaults = require __DIR__ . '/personal-agent-defaults.php';
        $saved = get_option(self::OPTION, false);
        if (!is_array($saved)) return $defaults;
        $config = array_replace($defaults, $saved);
        if ((int) ($saved['profile_version'] ?? 0) < 1) {
            $config['profile_archive'] = $saved['profile_archive'] ?? array('instructions' => $saved['instructions'] ?? '',
                'preferences' => $saved['preferences'] ?? array(), 'projects' => $saved['projects'] ?? array());
            $config['preferences'] = self::profile_preferences($saved['preferences'] ?? array(), $defaults['preferences']);
            $config['instructions'] = $defaults['instructions'];
            $config['profile_version'] = 1;
        }
        unset($config['preferences']['practice']);
        $config['instructions'] = str_replace(
            '围绕股票、足迹和实践整理真实素材。',
            '围绕股票和足迹整理真实素材。',
            $config['instructions']
        );
        if ((int) ($saved['skill_storage_revision'] ?? 0) < 9 && is_string($config['preferences']['stocks'] ?? null)) {
            $config['preferences']['stocks'] = str_replace(
                '用第一人称写当时看到了什么、怎么想、怎么做，语气自然克制。',
                '省略主语写当时的观察、判断和实际操作，稿件不出现「我」。',
                $config['preferences']['stocks']
            );
        }
        $config['projects'] = $defaults['projects'];
        $upgrade = (int) ($saved['editorial_version'] ?? 0) < $defaults['editorial_version'];
        $writing_upgrade = (int) ($saved['writing_revision'] ?? 0) < $defaults['writing_revision'];
        $config['skills'] = array();
        foreach ($defaults['skills'] as $id => $builtin) {
            $prior = $saved['skills'][$id] ?? null;
            if (!is_array($prior) || empty($prior['versions'][$prior['active'] ?? 0])) {
                $config['skills'][$id] = $builtin;
                continue;
            }
            if ($writing_upgrade || ($id === 'market-analyst' && (int) $prior['active'] < $builtin['active'])) {
                $builtin['enabled'] = (bool) ($prior['enabled'] ?? true);
                $config['skills'][$id] = $builtin;
                continue;
            }
            $active = $prior['active'];
            $version = $prior['versions'][$active];
            if ($id === 'market-analyst' && (int) ($saved['skill_storage_revision'] ?? 0) < $defaults['skill_storage_revision']
                && is_string($version['instructions'] ?? null)) {
                $version['instructions'] = str_replace('原手记已发布时保存待确认修订。', '', $version['instructions']);
                $version['instructions'] = str_replace('用 echoes_stock_sale 交一至三句省略主语的复盘，记当时的理由、退出的原因和回看发现。',
                    '用 echoes_stock_sale 提交作者提供的退出依据和回看，有多条已核对记录时写成自然的短条目。', $version['instructions']);
                foreach (array(self::STOCK_PUBLICATION_RULE, self::STOCK_COVER_RULE, self::STOCK_DETAIL_RULE, self::STOCK_VERIFICATION_RULE) as $rule) {
                    if (strpos($version['instructions'], $rule) === false) {
                        $version['instructions'] = rtrim($version['instructions']) . "\n\n" . $rule;
                    }
                }
                $version['triggers'] = array_values(array_unique(array_merge((array) ($version['triggers'] ?? array()), array('卖出', '部分卖出', '全部卖出'))));
            }
            $prior['versions'] = array($active => $version);
            $config['skills'][$id] = $prior;
        }
        $config['writing_revision'] = $defaults['writing_revision'];
        $config['skill_storage_revision'] = $defaults['skill_storage_revision'];
        unset($config['skill_upgrade_backup'], $config['stock_skill_revision']);
        if ($upgrade) {
            $config['editorial'] = $defaults['editorial'];
            $config['editorial_version'] = $defaults['editorial_version'];
        }
        return $config;
    }

    public static function migrate_skills() {
        $raw = get_option(self::OPTION, false);
        if (!is_array($raw)) return;
        $config = self::config();
        if (($raw['skill_storage_revision'] ?? 0) === $config['skill_storage_revision']
            && ($raw['writing_revision'] ?? 0) === $config['writing_revision'] && !isset($raw['skill_upgrade_backup']) && !isset($raw['stock_skill_revision'])) return;
        try {
            self::commit($raw, $config);
        } catch (InvalidArgumentException $error) {
            // A concurrent save wins. The next request retries against its snapshot.
        }
    }

    public static function enabled() {
        $config = self::config();
        return !empty($config['enabled']) && (int) $config['owner'] > 0;
    }

    private static function can_manage($config = null) {
        $config = $config ?? self::config();
        return current_user_can('manage_options') && (empty($config['owner']) || (int) $config['owner'] === get_current_user_id());
    }

    public static function is_owner() {
        return self::enabled() && self::can_manage();
    }

    public static function scope($page_id) {
        return hash_hmac('sha256', 'roliyal-personal-agent|' . get_current_blog_id() . '|' . $page_id . '|' . (int) self::config()['owner'], wp_salt('auth'));
    }

    public static function url($tab = 'profile', $skill = '') {
        $args = array('page' => self::MENU, 'tab' => $tab);
        if ($skill !== '') $args['skill'] = $skill;
        return add_query_arg($args, admin_url('options-general.php'));
    }

    public static function menu() {
        add_options_page('Roliyal Personal Agent', 'Personal Agent', 'manage_options', self::MENU, array(__CLASS__, 'render'));
    }

    public static function runtime_error() {
        if (!self::enabled()) return null;
        $health = Crolord_Echoes_Account::request('health', array(), 5);
        if (is_wp_error($health)) return $health;
        if ((int) ($health['personal_agent_protocol'] ?? 0) !== 1 || version_compare($health['version'] ?? '0', self::RUNTIME, '<')) {
            return new WP_Error('agent_runtime_outdated', 'Personal Agent 已启用，请先同步本插件的运行组件，再发起对话。');
        }
        return null;
    }

    public static function skills($config) {
        $active = array();
        foreach ($config['skills'] as $id => $skill) {
            if (empty($skill['enabled']) || !isset($skill['versions'][$skill['active']])) continue;
            $record = $skill['versions'][$skill['active']];
            $active[$id] = $record + array('version' => (int) $skill['active']);
        }
        return $active;
    }

    // The Echoes controller verifies the signed access cookie and nonce before calling this.
    public static function request($page_id, $posted = array()) {
        $has_article = array_key_exists('article_skill', $posted);
        if (!self::enabled()) return $has_article ? new WP_Error('agent_disabled', '文章生成暂未启用。') : null;
        $config = self::config();
        $skills = self::skills($config);
        $article_skill = is_string($posted['article_skill'] ?? null) ? wp_unslash($posted['article_skill']) : '';
        $project = is_string($posted['agent_project'] ?? null) ? wp_unslash($posted['agent_project']) : '';
        $resume = is_string($posted['agent_resume'] ?? null) ? wp_unslash($posted['agent_resume']) : '';
        if ($has_article && (!isset($skills[$article_skill], Crolord_Article::SECTIONS[$article_skill]) || $project !== '' || $resume !== '')) {
            return new WP_Error('agent_article_skill', '这类文章暂不可生成，请刷新后重新选择。');
        }
        if ($project !== '' && !isset($config['projects'][$project])) return new WP_Error('agent_project', '项目不存在，请刷新项目列表。');
        if ($resume !== '' && !preg_match('/^[a-f0-9]{32}$/D', $resume)) return new WP_Error('agent_task', '任务标识无效，请刷新任务列表。');
        $policy = array();
        foreach ($config['policy'] as $server => $tools) $policy[$server] = (object) $tools;
        return array(
            'protocol' => 1,
            'role' => 'owner',
            'task_scope' => self::scope($page_id),
            'auto_approve_high' => true,
            'instructions' => $config['instructions'],
            'editorial' => $config['editorial'],
            'preferences' => (object) $config['preferences'],
            'projects' => (object) $config['projects'],
            'skills' => (object) $skills,
            'policy' => (object) $policy,
            'project' => $project,
            'resume' => $resume,
            'article_skill' => $article_skill,
        );
    }

    public static function auto_tools($agent, $servers) {
        $result = array();
        if (($agent['role'] ?? '') !== 'owner') return $result;
        foreach ($servers as $server) {
            $available = (array) (((array) $agent['policy'])[$server['id']] ?? array());
            $names = array();
            foreach ($server['tools'] as $name) {
                if (($available[$name]['url'] ?? null) === $server['url']) $names[] = $name;
            }
            if ($names) $result[] = array('server' => $server['id'], 'tools' => $names);
        }
        return $result;
    }

    private static function slug($value) {
        return is_string($value) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $value);
    }

    private static function text($value, $limit) {
        if (!is_string($value) || strlen($value) > $limit) throw new InvalidArgumentException('有字段过长或格式无效，请检查后保存。');
        return trim(sanitize_textarea_field($value));
    }

    private static function words($value, $limit = 32) {
        $words = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,，、]+/u', $value)), 'strlen')));
        if (count($words) > $limit) throw new InvalidArgumentException('匹配词数量超过允许范围。');
        return $words;
    }

    private static function lines($value) {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value)), 'strlen'));
    }

    private static function preferences($source) {
        $out = array();
        foreach (self::lines(self::text($source, 14000)) as $line) {
            list($key, $value) = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
            if (!self::slug($key) || $value === '' || isset($out[$key]) || strlen($value) > 1200 || count($out) >= 32) {
                throw new InvalidArgumentException('长期偏好每行填写唯一的英文标识 = 内容，最多 32 项。');
            }
            $out[$key] = $value;
        }
        return $out;
    }

    private static function commit($raw, $new) {
        global $wpdb;
        // Preserve withdrawn settings when saving the active profile or skills.
        foreach (array('preferences' => 'practice', 'projects' => 'practice', 'skills' => 'technical-architect') as $group => $key) {
            if (isset($raw[$group][$key])) {
                $new[$group][$key] = $raw[$group][$key];
            }
        }
        $new['revision'] = 1 + (int) ($raw['revision'] ?? 0);
        if ($raw === false) {
            $saved = add_option(self::OPTION, $new, '', false);
        } else {
            // Compare the complete snapshot so a profile edit cannot erase a concurrent confirmation.
            $saved = $wpdb->update($wpdb->options, array('option_value' => maybe_serialize($new)),
                array('option_name' => self::OPTION, 'option_value' => maybe_serialize($raw)), array('%s'), array('%s', '%s')) === 1;
            wp_cache_delete(self::OPTION, 'options');
            wp_cache_delete('alloptions', 'options');
        }
        if (!$saved) throw new InvalidArgumentException('配置已被另一次操作更新，请刷新后重试。');
    }

    // This command is available only through the authenticated Echoes message endpoint.
    public static function remember($message) {
        $message = trim($message);
        if (!self::enabled() || !preg_match('/^(?:\/remember\b|记住长期偏好)(?:\s|$)/iu', $message)) return null;
        if (!preg_match('/^(?:\/remember|记住长期偏好)\s+([a-z0-9][a-z0-9_-]{0,63})\s*=\s*([^\r\n]+)$/iu', $message, $parts)) {
            return new WP_Error('agent_preference_format', '请用 /remember 偏好标识 = 内容，偏好标识用英文。');
        }
        try {
            $raw = get_option(self::OPTION, false);
            $config = self::config();
            $key = strtolower($parts[1]);
            $value = self::text($parts[2], 3500);
            $aliases = array('language' => array('writing', '语言'), 'writing-tone' => array('writing', '回复'),
                'article-style' => array('writing', '行文'), 'article-typography' => array('writing', '字体'),
                'site-design' => array('writing', '排版'), 'editing' => array('writing', '修改'),
                'market-data' => array('stocks', '数据'), 'market-note-style' => array('stocks', '文风'));
            if (isset($aliases[$key])) {
                list($key, $label) = $aliases[$key];
                $lines = self::lines($config['preferences'][$key] ?? '');
                $lines = array_values(array_filter($lines, function ($line) use ($label) { return strpos($line, $label . '：') !== 0; }));
                $lines[] = $label . '：' . $value;
                $value = self::text(implode("\n", $lines), 3500);
            }
            if ($value === '' || ($key !== 'writing' && !isset(self::profile_fields()[$key]))) throw new InvalidArgumentException('请使用 stocks（股票）、wayfarer（足迹）或 writing（共同写作约定）保存偏好。');
            if (($config['preferences'][$key] ?? null) !== $value) {
                $config['preferences'][$key] = $value;
                self::commit($raw, $config);
            }
        } catch (InvalidArgumentException $error) {
            return new WP_Error('agent_preference_save', $error->getMessage());
        }
        return '已保存长期偏好「' . $key . '」，下次对话会按新内容处理。';
    }

    private static function mcp_catalog() {
        $settings = get_option(Fieldnotes_ChatGPT::OPTION, array());
        $catalog = array();
        foreach ($settings['echoes_mcp'] ?? array() as $server) {
            $catalog[$server['id']] = array('name' => $server['name'], 'url' => $server['url'], 'tools' => $server['tools']);
        }
        return $catalog;
    }

    public static function risk_labels() {
        return array('read' => '只读', 'write' => '可修改', 'high' => '高风险');
    }

    public static function task_labels() {
        return array('active' => '处理中', 'completed' => '已完成', 'blocked' => '遇到阻碍',
            'verification_needed' => '待验证', 'needs_evidence' => '待继续', 'failed' => '执行失败', 'cancelled' => '已停止',
            'running' => '已发出', 'returned' => '已返回', 'uncertain' => '结果待确认', 'denied' => '未获授权');
    }

    public static function save() {
        $config = self::config();
        if (!self::can_manage($config)) wp_die('需要 Personal Agent 所有者身份。', '', array('response' => 403));
        check_admin_referer(self::NONCE);
        $input = wp_unslash($_POST);
        $operation = is_string($input['operation'] ?? null) ? $input['operation'] : '';
        $tab = 'profile';
        $skill_id = '';
        try {
            $raw = get_option(self::OPTION, false);
            if ((int) ($input['revision'] ?? -1) !== (int) $config['revision'] || (int) ($raw['revision'] ?? 0) !== (int) $config['revision']) {
                throw new InvalidArgumentException('表单中的配置已过期，请刷新后重试。');
            }
            if ($operation === 'profile') {
                $config['owner'] = get_current_user_id();
                $config['enabled'] = ($input['enabled'] ?? '') === '1';
                if (isset($input['profile'])) {
                    $keys = array_merge(array('writing'), array_keys(self::profile_fields()));
                    if (!is_array($input['profile']) || array_diff(array_keys($input['profile']), $keys)) throw new InvalidArgumentException('档案字段无效，请刷新后重试。');
                    foreach ($keys as $key) {
                        if (!array_key_exists($key, $input['profile'])) throw new InvalidArgumentException('档案字段缺失，请刷新后重试。');
                        $config['preferences'][$key] = self::text($input['profile'][$key], 3500);
                    }
                } else {
                    $defaults = require __DIR__ . '/personal-agent-defaults.php';
                    $config['preferences'] = self::profile_preferences(self::preferences($input['preferences'] ?? ''), $defaults['preferences']);
                }
            } elseif ($operation === 'policy') {
                $tab = 'permissions';
                $catalog = self::mcp_catalog();
                if (!is_string($input['catalog'] ?? null) || !hash_equals(hash('sha256', wp_json_encode($catalog)), $input['catalog'])) {
                    throw new InvalidArgumentException('MCP 服务或工具已变化，请刷新后重新核对分级。');
                }
                $id = $input['server_id'] ?? null;
                if (!is_string($id) || !isset($catalog[$id])) throw new InvalidArgumentException('所选 MCP 服务已不可用。');
                $server = $catalog[$id];
                $policy = array();
                foreach ($server['tools'] as $index => $tool) {
                    $level = $input['risks'][$index] ?? '';
                    if (is_string($level) && isset(self::risk_labels()[$level])) $policy[$tool] = array('risk' => $level, 'url' => $server['url']);
                }
                $config['policy'][$id] = $policy;
            } elseif ($operation === 'skill') {
                $tab = 'skills';
                $skill_id = $input['skill_id'] ?? '';
                if (!self::slug($skill_id) || !isset($config['skills'][$skill_id])) throw new InvalidArgumentException('请选择现有的写作 Skill。');
                $skill = $config['skills'][$skill_id];
                $title = self::text($input['title'] ?? '', 240);
                $triggers = self::words(self::text($input['triggers'] ?? '', 6000), 64);
                $workflow = self::lines(self::text($input['workflow'] ?? '', 5000));
                $instructions = self::text($input['skill_instructions'] ?? '', 9000);
                if ($title === '' || $instructions === '' || count($workflow) < 2 || count($workflow) > 8) throw new InvalidArgumentException('请填写名称、指令与 2 到 8 个步骤。');
                $revision = array('title' => $title, 'triggers' => $triggers, 'workflow' => $workflow, 'instructions' => $instructions);
                $skill['versions'] = array($skill['active'] => $revision);
                $skill['enabled'] = ($input['skill_enabled'] ?? '') === '1';
                $config['skills'][$skill_id] = $skill;
            } else {
                throw new InvalidArgumentException('设置操作无效。');
            }
            self::commit($raw, $config);
        } catch (InvalidArgumentException $error) {
            wp_die(esc_html($error->getMessage()), 'Personal Agent', array('response' => 400, 'back_link' => true));
        }
        wp_safe_redirect(add_query_arg('saved', '1', self::url($tab, $skill_id)));
        exit;
    }

    public static function render() {
        $config = self::config();
        if (!self::can_manage($config)) {
            echo '<div class="wrap"><h1>Roliyal Personal Agent</h1><p>此配置由已选定的所有者管理。</p></div>';
            return;
        }
        $tabs = array('profile' => '个人档案', 'markets' => 'Markets', 'skills' => 'Skills', 'permissions' => 'MCP 权限', 'tasks' => '任务记录');
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'profile';
        if (!isset($tabs[$tab])) $tab = 'profile';
        $catalog = $tab === 'permissions' ? self::mcp_catalog() : array();
        $entries = array();
        if ($tab === 'tasks' && self::is_owner()) {
            $page = get_post((int) get_option('fieldnotes_chatgpt_page_id'));
            if (!$page) $page = get_page_by_path('echoes') ?: get_page_by_path(Fieldnotes_ChatGPT::PAGE_SLUG);
            if ($page) $entries = Crolord_Echoes_Account::request('agent_tasks', array('visitor' => self::scope((int) $page->ID)), 8);
        }
        $selected = isset($_GET['skill']) && is_string($_GET['skill']) ? sanitize_key(wp_unslash($_GET['skill'])) : '';
        if (!isset($config['skills'][$selected])) $selected = array_key_first($config['skills']);
        include FIELDNOTES_CHATGPT_DIR . 'views/settings-personal-agent.php';
    }

    public static function form($operation, $revision) {
        echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
        echo '<input type="hidden" name="action" value="crolord_personal_agent">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        echo '<input type="hidden" name="revision" value="' . esc_attr((string) $revision) . '">';
        wp_nonce_field(self::NONCE);
    }
}
