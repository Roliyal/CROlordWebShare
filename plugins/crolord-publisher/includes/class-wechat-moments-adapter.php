<?php
if (!defined('ABSPATH')) { exit; }

/** GeWe-compatible node protocol, not an implementation of the WeChat wire engine.
 * Primary request/response references: https://doc.geweapi.com/llms.txt
 * No automatic slider solving, reconnecting, publishing retries or generic RPC route.
 */
final class Crolord_Publisher_WeChat_Moments_Error extends RuntimeException {
    public $uncertain;
    public function __construct($message, $uncertain = false) {
        parent::__construct($message); $this->uncertain = (bool) $uncertain;
    }
}

final class Crolord_Publisher_WeChat_Moments_Adapter {
    private $endpoint;
    private $token;
    private $app_id;
    private $pinned_account;
    private $config;
    const RESPONSE_LIMIT = 2097152;

    public function __construct($config) {
        $this->config = is_array($config) ? $config : array();
        $endpoint = $this->config['endpoint'] ?? '';
        $token = $this->config['token'] ?? '';
        if (!is_string($endpoint) || !is_string($token) || $endpoint === '' || $token === '') {
            throw new RuntimeException('请先配置微信执行节点及连接令牌。');
        }
        $url = parse_url($endpoint);
        $host = strtolower(trim($url['host'] ?? '', '[]'));
        $loopback = in_array($host, array('127.0.0.1', '::1'), true);
        if (!$url || !in_array($url['scheme'] ?? '', array('https', 'http'), true)
            || (($url['scheme'] ?? '') !== 'https' && !$loopback) || !$host
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $endpoint)
            || (isset($url['port']) && ($url['port'] < 1 || $url['port'] > 65535))) {
            throw new RuntimeException('微信执行节点须使用 HTTPS；本机节点可使用字面回环地址 HTTP。');
        }
        if (strlen($token) > 4096 || preg_match('/[\x00-\x20\x7f]/', $token)) {
            throw new RuntimeException('微信执行节点令牌格式无效。');
        }
        $this->endpoint = rtrim($endpoint, '/');
        if (empty($url['path']) || $url['path'] === '/') $this->endpoint .= '/gewe/v2/api';
        $this->token = $token;
        $this->app_id = $this->identifier($this->config['app_id'] ?? '', true);
        $this->pinned_account = $this->identifier($this->config['account']['id'] ?? '', true);
    }

    private function identifier($value, $empty = false) {
        if ($empty && $value === '') return '';
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[A-Za-z0-9_.@-]{1,160}$/D', (string) $value)) {
            throw new RuntimeException('执行节点未返回有效的账号或会话标识。');
        }
        return (string) $value;
    }
    private function sns_id($value) {
        return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value) ? (string) $value : '';
    }
    private function app_body($extra = array(), $app_id = null) {
        $id = $app_id === null ? $this->app_id : $app_id;
        return array_merge($extra, array('appId' => $this->identifier($id)));
    }
    private function request($route, $body, $publishing = false) {
        $routes = array('/login/getLoginQrCode', '/login/checkLogin', '/login/checkOnline', '/login/logout',
            '/personal/getProfile', '/sns/uploadSnsImage', '/sns/uploadSnsVideo',
            '/sns/sendTextSns', '/sns/sendImgSns', '/sns/sendVideoSns', '/sns/sendUrlSns', '/sns/snsDetails');
        if (!in_array($route, $routes, true)) throw new RuntimeException('该微信执行动作未接入。');
        $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > 1048576) throw new RuntimeException('微信执行请求无效或过大。');
        // The provider declares snsId as a JSON integer. Keep exact decimal digits on the wire,
        // while preserving it as a string in PHP/UI/storage (including unsigned 64-bit IDs).
        if ($route === '/sns/snsDetails' && isset($body['snsId']) && $this->sns_id($body['snsId'])) {
            $json = preg_replace('/"snsId":"([0-9]+)"/', '"snsId":$1', $json, 1);
        }
        $response = wp_remote_request($this->endpoint . $route, array(
            'method' => 'POST', 'timeout' => $publishing ? 40 : 25, 'redirection' => 0, 'sslverify' => true,
            'limit_response_size' => self::RESPONSE_LIMIT + 1, 'cookies' => array(),
            'headers' => array('Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-GEWE-TOKEN' => $this->token),
            'body' => $json,
        ));
        if (is_wp_error($response)) throw new Crolord_Publisher_WeChat_Moments_Error('微信执行节点连接未完成。', $publishing);
        $status = (int) wp_remote_retrieve_response_code($response);
        $raw = wp_remote_retrieve_body($response);
        if (!is_string($raw) || strlen($raw) > self::RESPONSE_LIMIT || $status < 200 || $status >= 300) {
            throw new Crolord_Publisher_WeChat_Moments_Error('微信执行节点未返回完整有效响应（HTTP ' . $status . '）。', $publishing);
        }
        $data = json_decode($raw, true, 48, JSON_BIGINT_AS_STRING);
        if (!is_array($data) || ($data['ret'] ?? null) !== 200) {
            // Do not echo upstream errors: they may contain tokens, QR secrets or user data.
            throw new Crolord_Publisher_WeChat_Moments_Error('微信执行节点拒绝或未确认本次操作，请检查账号与节点状态。', $publishing);
        }
        return $data['data'] ?? null;
    }

    public function start_login() {
        $region = $this->config['region_id'] ?? '';
        $aid = $this->config['aid'] ?? '';
        if ((!is_string($region) && !is_int($region)) || !is_string($aid)
            || ($region !== '' && !preg_match('/^[0-9]{2,8}$/D', (string) $region))
            || ($aid !== '' && !preg_match('/^[0-9]{6}$/D', $aid)) || ($region === '' && $aid === '')) {
            throw new RuntimeException('请先填写执行节点支持的登录地区；使用 AID 时填写有效的六位编号。');
        }
        $data = $this->request('/login/getLoginQrCode', array('appId' => $this->app_id,
            'proxyIp' => '', 'regionId' => $aid !== '' ? '' : (string) $region, 'type' => 'mac', 'aid' => $aid));
        if (!is_array($data)) throw new RuntimeException('节点未返回登录二维码。');
        $app_id = $this->identifier($data['appId'] ?? '');
        if (empty($data['uuid'])) throw new RuntimeException('节点未返回二维码轮询标识 uuid，请核对执行节点接口版本。');
        $uuid = $this->identifier($data['uuid']);
        $qr = $data['qrImgBase64'] ?? '';
        if (!is_string($qr) || strlen($qr) > 1572864 || !preg_match('~^data:image/(?:png|jpe?g);base64,([A-Za-z0-9+/=\r\n]+)$~D', $qr, $match)
            || base64_decode($match[1], true) === false) throw new RuntimeException('节点返回的二维码图像无效。');
        $bytes = base64_decode($match[1], true);
        $size = @getimagesizefromstring($bytes);
        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] > 2048 || $size[1] > 2048
            || !in_array($size['mime'] ?? '', array('image/png', 'image/jpeg'), true)) throw new RuntimeException('节点返回的二维码图像无法安全显示。');
        return array('app_id' => $app_id, 'uuid' => $uuid, 'qr_data_url' => $qr, 'expires_in' => 150);
    }

    public function poll_login($candidate) {
        $app_id = $this->identifier($candidate['app_id'] ?? '');
        $uuid = $this->identifier($candidate['uuid'] ?? '');
        $data = $this->request('/login/checkLogin', $this->app_body(array('uuid' => $uuid, 'proxyIp' => '', 'autoSliding' => false), $app_id));
        $waiting = array('state' => 'waiting', 'account' => array('id' => '', 'name' => ''), 'app_id' => $app_id);
        if (!is_array($data)) return $waiting;
        if (!empty($data['url'])) return array_merge($waiting, array('state' => 'verification_required'));
        // ret=200/status=1 with loginInfo=null only means scanned, not connected.
        if (!is_array($data['loginInfo'] ?? null) || !$data['loginInfo']) return $waiting;
        if ($this->request('/login/checkOnline', $this->app_body(array(), $app_id)) !== true) return $waiting;
        $account = $this->profile($app_id);
        $claimed = $data['loginInfo']['wxid'] ?? $data['loginInfo']['userName'] ?? '';
        if ($claimed !== '' && $this->identifier($claimed) !== $account['id']) throw new RuntimeException('扫码身份与节点在线身份不一致，未保存连接。');
        return array('state' => 'online', 'account' => $account, 'app_id' => $app_id);
    }
    private function profile($app_id = null) {
        $data = $this->request('/personal/getProfile', $this->app_body(array('proxyIp' => ''), $app_id));
        if (!is_array($data)) throw new RuntimeException('节点未返回可核验的本人身份。');
        $id = $this->identifier($data['wxid'] ?? '');
        return array('id' => $id, 'name' => sanitize_text_field(is_string($data['nickName'] ?? null) ? $data['nickName'] : $id));
    }
    public function status() {
        $result = array('state' => 'offline', 'account' => array('id' => '', 'name' => ''), 'checked_at' => time());
        if (!$this->app_id) return $result;
        if ($this->request('/login/checkOnline', $this->app_body()) !== true) return $result;
        $result['account'] = $this->profile(); $result['state'] = 'online';
        return $result;
    }
    public function disconnect() {
        if ($this->app_id) $this->request('/login/logout', $this->app_body());
        return true;
    }

    private function public_url($value) {
        $url = is_string($value) ? parse_url($value) : false;
        $host = strtolower(trim($url['host'] ?? '', '[]'));
        if (!$url || !in_array($url['scheme'] ?? '', array('https', 'http'), true) || !$host
            || isset($url['user']) || isset($url['pass']) || isset($url['fragment']) || strlen($value) > 8192
            || preg_match('/[\x00-\x20\x7f\\\\]/', $value) || $host === 'localhost' || substr($host, -10) === '.localhost'
            || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            throw new RuntimeException('朋友圈素材或链接必须使用可公开访问的 HTTP(S) 地址。');
        }
        return $value;
    }
    private function media_info($info, $image = false) {
        if (!is_array($info)) throw new RuntimeException('节点未返回上传后的媒体信息。');
        $clean = array('fileUrl' => $this->public_url($info['fileUrl'] ?? ''), 'thumbUrl' => $this->public_url($info['thumbUrl'] ?? ''),
            'fileMd5' => strtolower((string) ($info['fileMd5'] ?? '')), 'length' => (int) ($info['length'] ?? 0));
        if (!preg_match('/^[a-f0-9]{32}$/D', $clean['fileMd5']) || $clean['length'] < 1) throw new RuntimeException('上传结果缺少媒体校验信息。');
        if ($image) {
            $clean['width'] = (int) ($info['width'] ?? 0); $clean['height'] = (int) ($info['height'] ?? 0);
            if ($clean['width'] < 1 || $clean['height'] < 1) throw new RuntimeException('上传结果缺少图片尺寸。');
        }
        return $clean;
    }
    public function upload_image($public_url) {
        $data = $this->request('/sns/uploadSnsImage', $this->app_body(array('imgUrls' => array($this->public_url($public_url)))));
        if (!is_array($data) || count($data) !== 1 || !isset($data[0])) throw new RuntimeException('节点未确认这张朋友圈图片的上传结果。');
        return $this->media_info($data[0], true);
    }
    public function upload_video($video_url, $cover_url) {
        return $this->media_info($this->request('/sns/uploadSnsVideo', $this->app_body(array(
            'videoUrl' => $this->public_url($video_url), 'thumbUrl' => $this->public_url($cover_url)))));
    }
    public function publish($payload) {
        if (!is_array($payload) || !is_string($payload['content'] ?? null) || strlen($payload['content']) > 20000) throw new RuntimeException('朋友圈文字内容无效或过长。');
        $type = $payload['type'] ?? ''; $extra = array('content' => $payload['content'], 'privacy' => false,
            'allowWxIds' => array(), 'atWxIds' => array(), 'disableWxIds' => array(), 'allowTagIds' => array(), 'disableTagIds' => array());
        $routes = array('text' => '/sns/sendTextSns', 'images' => '/sns/sendImgSns', 'video' => '/sns/sendVideoSns', 'link' => '/sns/sendUrlSns');
        if (!isset($routes[$type])) throw new RuntimeException('不支持的朋友圈发布类型。');
        if ($type === 'text' && trim($payload['content']) === '') throw new RuntimeException('文字朋友圈不能为空。');
        if ($type === 'images') {
            if (!is_array($payload['images'] ?? null) || count($payload['images']) < 1 || count($payload['images']) > 9) throw new RuntimeException('图片朋友圈须包含 1–9 张已上传图片。');
            $extra['imgInfos'] = array_map(function ($item) { return $this->media_info($item, true); }, $payload['images']);
        } elseif ($type === 'video') $extra['videoInfo'] = $this->media_info($payload['video'] ?? null);
        elseif ($type === 'link') {
            foreach (array('title', 'description') as $key) {
                if (!is_string($payload[$key] ?? null) || strlen($payload[$key]) > 6000) throw new RuntimeException('文章链接的标题或摘要无效。');
                $extra[$key] = $payload[$key];
            }
            if (trim($extra['title']) === '') throw new RuntimeException('文章链接须有标题。');
            $extra['linkUrl'] = $this->public_url($payload['link_url'] ?? ''); $extra['thumbUrl'] = $this->public_url($payload['thumb_url'] ?? '');
        }
        if (!$this->pinned_account) throw new RuntimeException('请先完成并保存微信账号绑定，本次未发表。');
        $status = $this->status();
        if ($status['state'] !== 'online') throw new RuntimeException('微信当前不在线，本次未发表。');
        if ($status['account']['id'] !== $this->pinned_account) throw new RuntimeException('节点在线微信与任务绑定账号不一致，本次未发表。');
        $data = $this->request($routes[$type], $this->app_body($extra), true);
        $id = is_array($data) ? $this->sns_id($data['id'] ?? '') : '';
        if (!$id || !is_string($data['userName'] ?? null) || $data['userName'] !== $status['account']['id'] || (int) ($data['createTime'] ?? 0) < 1) {
            throw new Crolord_Publisher_WeChat_Moments_Error('执行节点未返回可核验的朋友圈发表回执；结果未知，不应自动重发。', true);
        }
        return array('id' => $id, 'account' => $status['account'], 'create_time' => (int) $data['createTime']);
    }

    private function same_media($node, $expected) {
        $hash = strtolower((string) ($expected['fileMd5'] ?? ''));
        foreach (array('md5', 'videomd5') as $attribute) {
            $actual = strtolower((string) $node->url[$attribute]);
            if ($hash && $actual && hash_equals($hash, $actual)) return true;
        }
        return isset($expected['fileUrl']) && (string) $node->url === $expected['fileUrl'];
    }
    public function verify($receipt, $payload) {
        try {
            $id = $this->sns_id($receipt['id'] ?? '');
            if (!$id || !is_string($receipt['account']['id'] ?? null) || (int) ($receipt['create_time'] ?? 0) < 1 || !function_exists('simplexml_load_string')) return false;
            $data = $this->request('/sns/snsDetails', $this->app_body(array('snsId' => $id)));
            if (!is_array($data) || $this->sns_id($data['id'] ?? '') !== $id || ($data['userName'] ?? null) !== $receipt['account']['id']
                || (int) ($data['createTime'] ?? 0) !== (int) ($receipt['create_time'] ?? 0)) return false;
            $source = $data['snsXml'] ?? '';
            if (!is_string($source) || strlen($source) > 1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i', $source)) return false;
            $previous = libxml_use_internal_errors(true);
            try { $xml = simplexml_load_string($source, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA); }
            finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
            if (!$xml || $xml->getName() !== 'TimelineObject' || (string) $xml->id !== $id || (string) $xml->username !== $receipt['account']['id']
                || (int) $xml->createTime !== (int) $receipt['create_time'] || str_replace("\r\n", "\n", (string) $xml->contentDesc) !== str_replace("\r\n", "\n", (string) ($payload['content'] ?? ''))) return false;
            $object = $xml->ContentObject; $media = $object->mediaList->media;
            $styles = array('text' => '2', 'images' => '1', 'video' => '15', 'link' => '3');
            $type = $payload['type'] ?? '';
            if (!isset($styles[$type]) || (string) $object->contentStyle !== $styles[$type]) return false;
            if ($type === 'text') return count($media) === 0;
            if ($type === 'images') {
                $expected = $payload['images'] ?? array();
                if (count($expected) !== count($media) || !$expected) return false;
                foreach ($expected as $index => $image) if ((string) $media[$index]->type !== '2' || !$this->same_media($media[$index], $image)) return false;
                return true;
            }
            if ($type === 'video') return count($media) === 1 && (string) $media[0]->type === '6' && $this->same_media($media[0], $payload['video'] ?? array());
            if ((string) $object->contentUrl !== ($payload['link_url'] ?? '') || (string) $object->title !== ($payload['title'] ?? '')
                || (string) $object->description !== ($payload['description'] ?? '') || count($media) !== 1) return false;
            $thumb = $payload['thumb_url'] ?? '';
            if ($thumb !== '' && ((string) $media[0]->url === $thumb || (string) $media[0]->thumb === $thumb)) return true;
            $thumb_md5 = strtolower((string) ($payload['thumb_md5'] ?? ''));
            return (bool) preg_match('/^[a-f0-9]{32}$/D', $thumb_md5) && $this->same_media($media[0], array('fileMd5' => $thumb_md5));
        } catch (Throwable $error) { return false; }
    }
}
