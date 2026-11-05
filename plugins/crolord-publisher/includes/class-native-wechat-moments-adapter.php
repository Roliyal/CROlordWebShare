<?php
if (!defined('ABSPATH')) { exit; }

/** Publisher's self-hosted native execution node. No vendor account or generic RPC. */
final class Crolord_Publisher_Native_WeChat_Moments_Adapter {
    private $endpoint;
    private $token;
    private $account;
    const RESPONSE_LIMIT = 2097152;
    public function __construct($config) {
        $this->endpoint = Crolord_Publisher_Moments_Service::endpoint($config['endpoint'] ?? '');
        $this->token = $config['token'] ?? '';
        if (!is_string($this->token) || $this->token === '' || strlen($this->token) > 4096 || preg_match('/[\x00-\x20\x7f]/', $this->token)) throw new RuntimeException('请先保存原生执行节点连接密钥。');
        $this->account = $this->identifier($config['account']['id'] ?? '', true);
    }
    private function identifier($id, $empty = false) {
        if ($empty && $id === '') return '';
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_.@-]{1,160}$/D', $id)) throw new RuntimeException('原生节点返回的账号或登录标识无效。');
        return $id;
    }
    private function job_id($id) {
        if (!is_string($id) || !preg_match('/^(?:[a-f0-9]{64}|[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/iD', $id)) throw new RuntimeException('执行任务编号无效。');
        return $id;
    }
    private function request($route, $body = array(), $publishing = false, $get = false) {
        if (!in_array($route, array('/v1/login','/v1/login/poll','/v1/status','/v1/disconnect','/v1/media/image','/v1/media/video','/v1/moments'), true)
            && !preg_match('~^/v1/jobs/(?:[a-f0-9]{64}|[a-f0-9-]{36})$~iD', $route)) throw new RuntimeException('该原生执行动作未接入。');
        $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > (strpos($route,'/v1/media/') === 0 ? 16*1024*1024 : 65536)) throw new RuntimeException('原生节点请求过大。');
        $headers = array('Content-Type'=>'application/json','Accept'=>'application/json','Authorization'=>'Bearer ' . $this->token);
        if ($publishing) $headers['Idempotency-Key'] = $this->job_id($body['client_request_id'] ?? '');
        $args = array('method'=>$get ? 'GET' : 'POST','timeout'=>$publishing ? 40 : 25,'redirection'=>0,'sslverify'=>true,
            'limit_response_size'=>self::RESPONSE_LIMIT + 1,'cookies'=>array(),'headers'=>$headers);
        if (!$get) $args['body'] = $json;
        $response = wp_remote_request($this->endpoint . $route, $args);
        if (is_wp_error($response)) throw new Crolord_Publisher_WeChat_Moments_Error('原生执行节点连接未完成。', $publishing);
        $status = (int) wp_remote_retrieve_response_code($response); $raw = wp_remote_retrieve_body($response);
        if (!is_string($raw) || strlen($raw) > self::RESPONSE_LIMIT || $status < 200 || $status >= 300) throw new Crolord_Publisher_WeChat_Moments_Error('原生执行节点未完成本次操作（HTTP ' . $status . '）。', $publishing);
        $data = json_decode($raw, true, 48, JSON_BIGINT_AS_STRING);
        if (!is_array($data) || isset($data['error'])) throw new Crolord_Publisher_WeChat_Moments_Error('原生执行节点未返回有效响应。', $publishing);
        return $data;
    }
    private function account($data) {
        $id = $this->identifier($data['id'] ?? '');
        return array('id'=>$id,'name'=>sanitize_text_field(is_string($data['name'] ?? null) ? $data['name'] : $id));
    }
    public function start_login() {
        $data = $this->request('/v1/login', array('client_request_id'=>wp_generate_uuid4()));
        $id = $this->identifier($data['login_id'] ?? ''); $qr = $data['qr_data_url'] ?? '';
        if (!is_string($qr) || strlen($qr) > 1572864 || !preg_match('~^data:image/(?:png|jpe?g);base64,([A-Za-z0-9+/=\r\n]+)$~D', $qr, $m)) throw new RuntimeException('原生节点未返回有效二维码。');
        $bytes = base64_decode($m[1], true); $size = $bytes !== false ? @getimagesizefromstring($bytes) : false;
        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] > 2048 || $size[1] > 2048 || !in_array($size['mime'] ?? '', array('image/png','image/jpeg'), true)) throw new RuntimeException('二维码图像无法安全显示。');
        return array('app_id'=>$id,'uuid'=>$id,'qr_data_url'=>str_replace(array("\r","\n"), '', $qr),'expires_in'=>min(150,max(1,(int)($data['expires_in'] ?? 150))));
    }
    public function poll_login($candidate) {
        $id = $this->identifier($candidate['uuid'] ?? '');
        $data = $this->request('/v1/login/poll', array('login_id'=>$id));
        $state = $data['state'] ?? 'waiting'; if ($state === 'pending') $state = 'waiting';
        if (!in_array($state, array('waiting','scanned','online','expired','failed','verification_required'), true)) $state = 'waiting';
        $result = array('state'=>$state,'app_id'=>$id,'account'=>array('id'=>'','name'=>''));
        if ($state === 'online') {
            $result['account'] = $this->account($data['account'] ?? array());
            $status = $this->status();
            if ($status['state'] !== 'online' || $status['account']['id'] !== $result['account']['id']) throw new RuntimeException('扫码本人身份与在线身份不一致，未保存连接。');
            $result['capabilities'] = $status['capabilities'];
        }
        return $result;
    }
    public static function capabilities($data) {
        $result = array('experimental'=>!empty($data['experimental']));
        foreach (array('text','images','video','link') as $format) {
            $item = $data[$format] ?? array();
            $result[$format] = array('implemented'=>is_array($item) && ($item['implemented'] ?? false) === true,
                'enabled'=>is_array($item) && ($item['enabled'] ?? false) === true,
                'verified'=>is_array($item) && ($item['verified'] ?? false) === true);
        }
        return $result;
    }
    public function status() {
        $data = $this->request('/v1/status'); $remote = $data['state'] ?? '';
        $state = $remote === 'online' ? 'online' : ($remote === 'offline' ? 'offline' : 'unavailable');
        return array('state'=>$state,'account'=>$state === 'online' ? $this->account($data['account'] ?? array()) : array('id'=>'','name'=>''),
            'checked_at'=>time(),'capabilities'=>self::capabilities($data['capabilities'] ?? array()));
    }
    public function assert_supported($type, $status = null) {
        if (!in_array($type, array('text','images','video','link'), true)) throw new RuntimeException('朋友圈类型无效。');
        if ($status === null) $status = $this->status();
        $cap = $status['capabilities'][$type] ?? array();
        if (($cap['implemented'] ?? false) !== true || ($cap['enabled'] ?? false) !== true) throw new RuntimeException('该节点尚未启用此类朋友圈发布；请查看节点能力状态。');
    }
    public function disconnect() { $this->request('/v1/disconnect'); return true; }
    private function media_bytes($media, $video = false, $limit = 0) {
        if (!is_array($media) || empty($media['id']) || empty($media['sha256'])) throw new RuntimeException('原生节点只接受已核验的本站媒体。');
        $file = Crolord_Publisher_Media::local((int) $media['id']); clearstatcache(true,$file); $length = filesize($file);
        if (!$limit) $limit = ($video ? 8 : 10) * 1024 * 1024;
        if (!$length || $length > $limit) throw new RuntimeException('媒体已改变或过大。');
        $bytes = file_get_contents($file,false,null,0,$limit+1);
        if (!is_string($bytes) || strlen($bytes) !== $length || !hash_equals($media['sha256'],hash('sha256',$bytes))) throw new RuntimeException('媒体读取未完成。');
        return array('base64'=>base64_encode($bytes),'sha256'=>$media['sha256'],'mime'=>$video ? 'video/mp4' : wp_get_image_mime($file));
    }
    private function media_info($data, $kind) {
        if (!is_array($data) || ($data['kind'] ?? '') !== $kind) throw new RuntimeException('原生节点媒体回执类型不一致。');
        $result = array('ref'=>$this->identifier($data['ref'] ?? ''),'kind'=>$kind,'file_url'=>$this->public_url($data['file_url'] ?? '',true),
            'thumb_url'=>$this->public_url($data['thumb_url'] ?? '',true),'md5'=>strtolower((string)($data['md5'] ?? '')),'length'=>(int)($data['length'] ?? 0));
        if (!preg_match('/^[a-f0-9]{32}$/D',$result['md5']) || $result['length'] < 1) throw new RuntimeException('原生节点媒体回执缺少校验信息。');
        foreach (array('width','height') as $key) { $result[$key] = (int)($data[$key] ?? 0); if ($kind === 'image' && $result[$key] < 1) throw new RuntimeException('原生节点媒体回执缺少图片尺寸。'); }
        if ($kind === 'video') {
            $result['duration_seconds'] = (float)($data['duration_seconds'] ?? 0);
            $public = strtolower((string)($data['video_md5'] ?? ''));
            if (!preg_match('/^[a-f0-9]{32}$/D',$public)) throw new RuntimeException('原生节点视频回执的公开媒体摘要无效。');
            $result['video_md5'] = $public;
        }
        return $result;
    }
    public function upload_image($media, $intent = '') {
        $body = array('client_request_id'=>$this->job_id($intent),'account_id'=>$this->account,'image'=>$this->media_bytes($media));
        return $this->media_info($this->request('/v1/media/image',$body),'image');
    }
    public function upload_video($video, $cover, $intent = '') {
        $body = array('client_request_id'=>$this->job_id($intent),'account_id'=>$this->account,'video'=>$this->media_bytes($video,true),'cover'=>$this->media_bytes($cover,false,2*1024*1024));
        return $this->media_info($this->request('/v1/media/video',$body),'video');
    }
    private function public_url($value, $media = false) {
        $p = is_string($value) ? parse_url($value) : false; $host = trim($p['host'] ?? '', '[]');
        if (!$p || !in_array($p['scheme'] ?? '', $media ? array('https','http') : array('https'), true) || !$host || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || strlen($value) > 8192 || preg_match('/[\x00-\x20\x7f\\\\]/',$value)
            || strtolower($host) === 'localhost' || substr(strtolower($host),-10) === '.localhost' || (filter_var($host,FILTER_VALIDATE_IP) && !filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))) throw new RuntimeException('文章及分享图需要公开的 HTTPS 链接。');
        return $value;
    }
    private function diagnostic($data) {
        $pairs = array(
            'sns_gate_rejected'=>'gate','sns_request_invalid'=>'request','sns_before_submit_failed'=>'before_submit',
            'sns_transport_failed'=>'transport','sns_handshake_failed'=>'handshake','sns_packet_failed'=>'packet',
            'sns_exchange_failed'=>'exchange','sns_envelope_failed'=>'envelope','sns_decrypt_failed'=>'decrypt',
            'raw_receipt_write_failed'=>'response_custody','sns_service_rejected'=>'response_base','sns_response_base_invalid'=>'response_base',
            'sns_object_invalid'=>'object','sns_identity_mismatch'=>'identity','sns_xml_invalid'=>'xml',
            'legacy_unknown'=>'legacy','interrupted'=>'journal','job_record_unreadable'=>'journal',
            'receipt_captured'=>'receipt','receipt_parsed'=>'receipt','receipt_incomplete'=>'receipt',
            'raw_receipt_missing'=>'repair','raw_receipt_mismatch'=>'repair','raw_receipt_invalid'=>'repair',
            'node_error'=>'internal','readback_failed'=>'readback','readback_mismatch'=>'readback','readback_matched'=>'readback'
        );
        $item = is_array($data['diagnostic'] ?? null) ? $data['diagnostic'] : array();
        $code = $item['code'] ?? 'legacy_unknown'; $stage = $item['stage'] ?? 'legacy';
        if (!is_string($code) || !isset($pairs[$code]) || !is_string($stage) || $pairs[$code] !== $stage) { $code = 'node_error'; $stage = 'internal'; }
        $result = array('outcome'=>'unknown','diagnostic_code'=>$code,'diagnostic_stage'=>$stage,'has_raw_receipt'=>($data['has_raw_receipt'] ?? false) === true);
        $server = $item['server_code'] ?? null;
        if (is_int($server) && $server >= -2147483648 && $server <= 2147483647) $result['server_code'] = $server;
        return $result;
    }
    public static function result_message($receipt) {
        $outcome = $receipt['outcome'] ?? 'unknown';
        if ($outcome === 'rejected') return '微信已明确拒绝本次发表（微信返回码 ' . (int)($receipt['rejection']['return_code'] ?? 0) . '）。不会自动重发。';
        if ($outcome === 'preparation_failed') return '执行节点已在最终发表前停止，没有提交朋友圈发表请求。不会自动重发。';
        if ($outcome === 'accepted') return '节点已返回朋友圈编号，内容回读尚未核验。不会自动重发。';
        if (($receipt['diagnostic_code'] ?? '') === 'legacy_unknown') return '旧版节点未保留足以判断发表结果的回执；结果仍未知，不会自动重发。';
        return '节点尚未确认可核验的本人朋友圈回执，发表结果仍未知。不会自动重发。';
    }
    private function receipt($data, $job_id) {
        if (($data['job_id'] ?? '') !== $job_id) throw new RuntimeException('原生节点返回的任务编号不一致。');
        $receipt = array_merge(array('job_id'=>$job_id,'id'=>'','account'=>array('id'=>$this->account,'name'=>''),'create_time'=>0),$this->diagnostic($data));
        $outcome = is_array($data['outcome'] ?? null) ? $data['outcome'] : array();
        $code = $outcome['return_code'] ?? null; $failed = in_array($data['status'] ?? '',array('failed','rejected'),true);
        if ($failed && ($outcome['state'] ?? '') === 'rejected' && ($outcome['evidence'] ?? '') === 'authenticated_base_response'
            && $receipt['has_raw_receipt'] && $receipt['diagnostic_stage'] === 'response_base' && $receipt['diagnostic_code'] === 'sns_service_rejected'
            && is_int($code) && $code !== 0 && $code >= -2147483648 && $code <= 2147483647 && ($receipt['server_code'] ?? null) === $code) {
            $receipt['outcome'] = 'rejected'; $receipt['rejection'] = array('evidence'=>'authenticated_base_response','return_code'=>$code); return $receipt;
        }
        if ($failed && ($outcome['state'] ?? '') === 'not_submitted' && ($outcome['evidence'] ?? '') === 'before_final_handoff'
            && ($data['has_raw_receipt'] ?? null) === false && !array_key_exists('return_code',$outcome) && !isset($receipt['server_code'])
            && in_array($receipt['diagnostic_stage'],array('gate','request','before_submit','handshake','packet'),true)) {
            $receipt['outcome'] = 'preparation_failed'; $receipt['not_submitted'] = array('evidence'=>'before_final_handoff'); return $receipt;
        }
        if (!in_array($data['status'] ?? '',array('accepted','succeeded'),true)) return $receipt;
        $id = $data['id'] ?? '';
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,19}$/D',(string)$id) || ($data['author'] ?? '') !== $this->account || (int)($data['create_time'] ?? 0) < 1) return $receipt;
        $receipt['id'] = (string)$id; $receipt['create_time'] = (int)$data['create_time']; $receipt['outcome'] = 'accepted'; return $receipt;
    }
    public function publish($payload) {
        $id = $this->job_id($payload['client_request_id'] ?? ''); $type = $payload['type'] ?? '';
        $status = $this->status(); $this->assert_supported($type,$status);
        if (!$this->account || $status['state'] !== 'online' || $status['account']['id'] !== $this->account) throw new RuntimeException('原生节点的在线账号与绑定账号不一致，本次未发表。');
        $body = array('client_request_id'=>$id,'account_id'=>$this->account,'format'=>$type,'text'=>$payload['content'] ?? '');
        if (!is_string($body['text']) || strlen($body['text']) > 20000 || ($type === 'text' && trim($body['text']) === '')) throw new RuntimeException('朋友圈文字无效。');
        if ($type === 'images') {
            if (!is_array($payload['images'] ?? null) || count($payload['images']) < 1 || count($payload['images']) > 9) throw new RuntimeException('图片朋友圈须有 1–9 张已上传图片。');
            $body['images'] = array(); foreach ($payload['images'] as $item) $body['images'][] = $this->media_info($item,'image')['ref'];
        }
        if ($type === 'video') $body['video'] = $this->media_info($payload['video'] ?? array(),'video')['ref'];
        if ($type === 'link') $body['link'] = array('url'=>$this->public_url($payload['link_url'] ?? ''),'title'=>$payload['title'] ?? '',
            'description'=>$payload['description'] ?? '','thumb_url'=>$this->public_url($payload['thumb_url'] ?? ''));
        return $this->receipt($this->request('/v1/moments',$body,true),$id);
    }
    private function same_media($node, $expected) {
        $hash = strtolower((string)($expected['md5'] ?? ''));
        $actual = strtolower((string)$node->url['md5']);
        $video = strtolower((string)$node->url['videomd5']);
        if (($expected['kind'] ?? '') === 'video') {
            $video_hash = strtolower((string)($expected['video_md5'] ?? ''));
            return $hash !== '' && $video_hash !== '' && $actual !== '' && $video !== '' && hash_equals($hash,$actual) && hash_equals($video_hash,$video);
        }
        if ($hash && $actual) return hash_equals($hash,$actual) && $video === '';
        if ($hash && $video) return false;
        return !empty($expected['file_url']) && (string)$node->url === $expected['file_url'];
    }
    private function verified_readback($receipt, $payload, $data) {
        try {
            if (!$this->account || ($receipt['account']['id'] ?? '') !== $this->account) return false;
            $job = $this->job_id($receipt['job_id'] ?? $payload['client_request_id'] ?? '');
            if (($payload['client_request_id'] ?? '') !== $job) return false;
            if (!in_array($data['status'] ?? '',array('accepted','succeeded'),true)) return false;
            $actual = $this->receipt($data,$job); $id = $actual['id'];
            if (!$id || (!empty($receipt['id']) && $receipt['id'] !== $id) || (!empty($receipt['create_time']) && $receipt['create_time'] !== $actual['create_time'])) return false;
            $source = $data['object_xml'] ?? '';
            if (!is_string($source) || strlen($source) > 1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i',$source) || !function_exists('simplexml_load_string')) return false;
            $previous = libxml_use_internal_errors(true);
            try { $xml = simplexml_load_string($source,'SimpleXMLElement',LIBXML_NONET|LIBXML_NOCDATA); }
            finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
            if (!$xml || $xml->getName() !== 'TimelineObject' || (string)$xml->id !== $id || (string)$xml->username !== $this->account || (int)$xml->createTime !== $actual['create_time']
                || str_replace("\r\n","\n",(string)$xml->contentDesc) !== str_replace("\r\n","\n",$payload['content'] ?? '')) return false;
            $object = $xml->ContentObject; $type = $payload['type'] ?? ''; $styles = array('text'=>'2','link'=>'3','images'=>'1','video'=>'15');
            if (!isset($styles[$type]) || (string)$object->contentStyle !== $styles[$type]) return false;
            if ($type === 'text' && count($object->mediaList->media) !== 0) return false;
            if ($type === 'link' && ((string)$object->contentUrl !== ($payload['link_url'] ?? '') || (string)$object->title !== ($payload['title'] ?? '') || (string)$object->description !== ($payload['description'] ?? ''))) return false;
            if ($type === 'images') {
                $media = $object->mediaList->media; $expected = $payload['images'] ?? array();
                if (!$expected || count($media) !== count($expected)) return false;
                foreach ($expected as $index=>$item) if ((string)$media[$index]->type !== '2' || !$this->same_media($media[$index],$item)) return false;
            }
            if ($type === 'video') { $media = $object->mediaList->media; if (count($media) !== 1 || (string)$media[0]->type !== '6' || !$this->same_media($media[0],$payload['video'] ?? array())) return false; }
            if ($type === 'link') {
                $media = $object->mediaList->media; $thumb = $payload['thumb_url'] ?? '';
                if (!$thumb || count($media) !== 1) return false;
                $hash = $payload['thumb_md5'] ?? ''; $advertised = (string)$media[0]->url['md5'] !== '' || (string)$media[0]->url['videomd5'] !== '';
                if ($hash && $advertised) { if (!$this->same_media($media[0],array('md5'=>$hash))) return false; }
                elseif ((string)$media[0]->url !== $thumb && (string)$media[0]->thumb !== $thumb && !$this->same_media($media[0],array('md5'=>$hash))) return false;
            }
            return $actual;
        } catch (Throwable $e) { return false; }
    }
    public function inspect_job($receipt, $payload) {
        if (!$this->account || ($receipt['account']['id'] ?? '') !== $this->account) throw new RuntimeException('任务绑定账号不一致，未读取其他账号的结果。');
        $job = $this->job_id($receipt['job_id'] ?? $payload['client_request_id'] ?? '');
        if (($payload['client_request_id'] ?? '') !== $job) throw new RuntimeException('任务请求编号不一致，未读取其他任务结果。');
        $data = $this->request('/v1/jobs/' . $job,array(),false,true);
        $actual = $this->receipt($data,$job);
        if ($actual['outcome'] === 'accepted' && ((!empty($receipt['id']) && $receipt['id'] !== $actual['id']) || (!empty($receipt['create_time']) && $receipt['create_time'] !== $actual['create_time']))) {
            return array_merge($receipt,array('outcome'=>'unknown','diagnostic_code'=>'sns_identity_mismatch','diagnostic_stage'=>'identity'));
        }
        if (in_array($actual['outcome'],array('rejected','preparation_failed','unknown'),true)) return $actual;
        $verified = $this->verified_readback($receipt,$payload,$data);
        if ($verified !== false) { $verified['outcome'] = 'confirmed'; return $verified; }
        return $actual;
    }
    public function readback($receipt,$payload) {
        try { $result = $this->inspect_job($receipt,$payload); return ($result['outcome'] ?? '') === 'confirmed' ? $result : false; }
        catch (Throwable $e) { return false; }
    }
    public function verify($receipt,$payload) { return $this->readback($receipt,$payload) !== false; }
}
