<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Echoes_Bailian {
    const ENDPOINT = 'https://dashscope.aliyuncs.com/compatible-mode/v1';
    const HEALTH = 'crolord_echoes_runtime_health';

    public static function defaults() {
        return array('bailian_enabled'=>0,'bailian_endpoint'=>self::ENDPOINT,'bailian_secret'=>'',
            'bailian_models'=>array('qwen-plus','qwen-flash'),'bailian_model'=>'qwen-plus','bailian_fallback'=>1);
    }
    private static function settings($settings = null) {
        if ($settings === null) $settings = get_option(Fieldnotes_ChatGPT::OPTION, array());
        return array_merge(self::defaults(), is_array($settings) ? $settings : array());
    }
    public static function endpoint($value) {
        if (!is_string($value)) return '';
        $value = rtrim(trim($value), '/');
        if (strlen($value)>255 || preg_match('/[\x00-\x20\x7f]/', $value)) return '';
        $url = wp_parse_url($value);
        if (!is_array($url) || ($url['scheme']??'')!=='https' || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || (isset($url['port']) && $url['port']!==443) || ($url['path']??'')!=='/compatible-mode/v1') return '';
        $host = strtolower($url['host']??'');
        if (in_array($host,array('trial.cn-beijing.maas.aliyuncs.com','token-plan.cn-beijing.maas.aliyuncs.com'),true)) return '';
        if ($host!=='dashscope.aliyuncs.com' && !preg_match('/^[a-z0-9][a-z0-9-]{0,62}\.cn-beijing\.maas\.aliyuncs\.com$/D', $host)) return '';
        return 'https://'.$host.'/compatible-mode/v1';
    }
    public static function valid_model_id($value) {
        return is_string($value) && (bool) preg_match('~^(?:bailian/)?[a-zA-Z0-9][a-zA-Z0-9._-]{1,99}$~D', $value);
    }
    private static function raw_model($value) {
        return is_string($value) && (bool) preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,99}$/D', $value);
    }
    public static function sanitize($input, $old) {
        $old = self::settings($old);
        $input = is_array($input) ? $input : array();
        if (!isset($input['bailian_present']) && !array_intersect(array_keys(self::defaults()), array_keys($input)) && !isset($input['bailian_key']) && !isset($input['bailian_clear_key'])) return $old;
        $new = $old;
        $new['bailian_enabled'] = empty($input['bailian_enabled']) ? 0 : 1;
        $new['bailian_fallback'] = empty($input['bailian_fallback']) ? 0 : 1;
        $endpoint = self::endpoint($input['bailian_endpoint']??$old['bailian_endpoint']);
        if ($endpoint==='') {
            add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_endpoint','百炼设置未保存：请使用北京地域的官方 HTTPS 接口或业务空间专属接口。');
            return $old;
        }
        $new['bailian_endpoint'] = $endpoint;
        $models = $input['bailian_models']??$old['bailian_models'];
        if (is_string($models)) $models = preg_split('/[,\s]+/',trim($models));
        if (!is_array($models) || !$models || count($models)>16) {
            add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_models','百炼设置未保存：请填写 1 至 16 个模型 ID。');
            return $old;
        }
        foreach ($models as $model) if (!self::raw_model($model)) {
            add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_models','百炼设置未保存：模型 ID 格式无效。');
            return $old;
        }
        $new['bailian_models'] = array_values(array_unique($models));
        $model = $input['bailian_model']??$old['bailian_model'];
        if (!self::raw_model($model) || !in_array($model,$new['bailian_models'],true)) {
            add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_model','百炼设置未保存：备用模型必须在上面的模型列表中。');
            return $old;
        }
        $new['bailian_model'] = $model;
        if (!empty($input['bailian_clear_key'])) $new['bailian_secret'] = '';
        else {
            $key = $input['bailian_key']??'';
            if (!is_string($key) || strlen($key)>4096 || preg_match('/[\r\n]/',$key) || (trim($key)!=='' && !preg_match('/^[!-~]{8,4096}$/D',trim($key)))) {
                add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_key','百炼设置未保存：API Key 格式无效。');
                return $old;
            }
            $key = trim($key);
            if ($key!=='') {
                $secret = Crolord_Echoes_Account::token($key);
                if ($secret==='') {
                    add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_encrypt','百炼设置未保存：服务器无法加密 API Key。');
                    return $old;
                }
                $new['bailian_secret'] = $secret;
            }
        }
        unset($new['bailian_key']);
        if ($new['bailian_enabled'] && $new['bailian_secret']==='') add_settings_error(Fieldnotes_ChatGPT::OPTION,'bailian_missing_key','百炼设置已保存；填写 API Key 后才会启用，当前 GPT 设置保持不变。','warning');
        return $new;
    }
    public static function configuration($settings = null) {
        $settings = self::settings($settings);
        $endpoint = self::endpoint($settings['bailian_endpoint']);
        $models = $settings['bailian_models'];
        if (empty($settings['bailian_enabled']) || $endpoint==='' || !is_string($settings['bailian_secret']) || $settings['bailian_secret']==='' || !is_array($models) || !$models || count($models)>16) return array('enabled'=>false);
        foreach ($models as $model) if (!self::raw_model($model)) return array('enabled'=>false);
        if (!self::raw_model($settings['bailian_model']) || !in_array($settings['bailian_model'],$models,true)) return array('enabled'=>false);
        $key = Crolord_Echoes_Account::token($settings['bailian_secret'], false);
        if (!preg_match('/^[!-~]{8,4096}$/D',$key)) return array('enabled'=>false);
        return array('enabled'=>true,'endpoint'=>$endpoint,'api_key'=>$key,'models'=>array_values(array_unique($models)),
            'model'=>$settings['bailian_model'],'fallback'=>!empty($settings['bailian_fallback']));
    }
    public static function configured($settings = null) {
        return !empty(self::configuration($settings)['enabled']);
    }
    public static function models($settings = null) {
        $config = self::configuration($settings);
        $models = array();
        foreach ($config['models']??array() as $id) $models[] = array('id'=>'bailian/'.$id,'label'=>'百炼 · '.$id,
            'provider'=>'bailian','default'=>false,'images'=>false,'efforts'=>array(),'defaultEffort'=>'');
        return $models;
    }
    public static function merge_models($native, $settings = null) {
        $models = is_array($native) ? $native : array();
        return array_merge($models, self::models($settings));
    }
    public static function allows_model($id, $settings = null) {
        if (!self::valid_model_id($id)) return false;
        if (strpos($id,'bailian/')!==0) return true;
        $config = self::configuration($settings);
        return !empty($config['enabled']) && in_array(substr($id,8),$config['models'],true);
    }
    public static function runtime_health() {
        $saved = get_transient(self::HEALTH);
        if (is_array($saved) && !empty($saved['ready']) && version_compare((string)($saved['version']??'0'),'1.18.1','>=')) return $saved;
        $health = Crolord_Echoes_Account::request('health',array(),5);
        if (is_wp_error($health)) return $health;
        if (empty($health['ready']) || version_compare((string)($health['version']??'0'),'1.18.1','<')) return new WP_Error('runtime_outdated','Echoes 运行组件版本过旧，请等待自动更新或部署新版镜像。');
        $result = array('ready'=>true,'version'=>(string)$health['version']);
        set_transient(self::HEALTH,$result,30);
        return $result;
    }
}
