"""Bounded, server-only Model Studio streaming transport. No implicit retries."""
import json
import math
import queue
import re
import socket
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

DEFAULT_ENDPOINT = 'https://dashscope.aliyuncs.com/compatible-mode/v1'
MAX_RESPONSE = 16 * 1048576
MAX_EVENT = 262144
MAX_OUTPUT = 262144
MAX_ARGUMENTS = 64000
MAX_REQUEST = 12 * 1048576
MAX_TOOL_RESULT = 1048576
MAX_CALLS = 24
MODEL = re.compile(r'[A-Za-z0-9][A-Za-z0-9._/-]{0,99}\Z')
FUNCTION = re.compile(r'[A-Za-z0-9_-]{1,64}\Z')


class BailianError(Exception):
    def __init__(self, message, code='bailian_protocol', status=0):
        super().__init__(message)
        self.code, self.status = code, status


def configuration(value):
    if not isinstance(value, dict) or value.get('enabled') is not True:
        return {'enabled': False, 'fallback': False, 'models': []}
    endpoint = value.get('endpoint', DEFAULT_ENDPOINT)
    key = value.get('api_key', '')
    model = value.get('model', 'qwen-plus')
    models = value.get('models', [model])
    try:
        parsed = urllib.parse.urlsplit(endpoint) if isinstance(endpoint, str) else None
        host = parsed.hostname if parsed else ''
        workspace = re.fullmatch(r'([a-z0-9][a-z0-9-]{0,62})\.cn-beijing\.maas\.aliyuncs\.com', host or '')
        allowed = host == 'dashscope.aliyuncs.com' or bool(workspace and workspace[1] not in ('token-plan', 'trial'))
        valid = parsed and parsed.scheme == 'https' and allowed and parsed.port in (None, 443)
        valid = valid and not parsed.username and not parsed.password and not parsed.query and not parsed.fragment
        valid = valid and parsed.path.rstrip('/') == '/compatible-mode/v1'
    except (TypeError, ValueError):
        valid = False
    if not valid:
        raise BailianError('百炼地址需使用北京地域的官方按量付费接口或业务空间接口。', 'bailian_config')
    if not isinstance(key, str) or not re.fullmatch(r'[!-~]{8,4096}', key):
        raise BailianError('百炼 API Key 尚未配置或格式无效，请在后台检查。', 'bailian_config')
    if not isinstance(model, str) or not MODEL.fullmatch(model):
        raise BailianError('百炼模型标识无效，请在后台检查。', 'bailian_config')
    if not isinstance(models, list) or not 1 <= len(models) <= 24 or any(not isinstance(m, str) or not MODEL.fullmatch(m) for m in models) or model not in models:
        raise BailianError('百炼可用模型配置无效，目标模型须包含在配置列表中。', 'bailian_config')
    return {'enabled': True, 'endpoint': 'https://' + host + '/compatible-mode/v1', 'api_key': key,
            'model': model, 'models': list(dict.fromkeys(models)), 'fallback': value.get('fallback', True) is True}


def _active(deadline, cancelled):
    if cancelled():
        raise BailianError('已停止本次回复，没有自动重发。', 'cancelled')
    if time.monotonic() >= deadline:
        raise BailianError('百炼回复达到处理时限，已保留收到的内容，没有自动重发。', 'request_timeout')


def _http_error(status):
    if status in (401, 403):
        return BailianError('百炼授权未通过，请检查 API Key、地域及模型权限。', 'bailian_auth', status)
    if status == 429:
        return BailianError('百炼请求受限或额度不足，请稍后再试。', 'bailian_rate_limit', status)
    if status in (408, 504):
        return BailianError('百炼服务响应超时，未自动重发。', 'request_timeout', status)
    if status >= 500:
        return BailianError('百炼服务暂不可用，请稍后再试。', 'bailian_unavailable', status)
    if 300 <= status < 400:
        return BailianError('百炼接口返回了重定向，已停止，未将密钥转发到其他地址。', 'bailian_redirect', status)
    return BailianError('百炼未接受本次请求，请检查模型、附件及参数。', 'bailian_invalid_request', status)


class _NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, file, code, message, headers, new_url):
        return None


def _events(request, deadline, cancelled):
    """The caller stays cancellable while one bounded-time reader owns the socket."""
    mailbox, stopped, shared = queue.Queue(maxsize=8), threading.Event(), {}

    def deliver(kind, value=None):
        while not stopped.is_set():
            try:
                mailbox.put((kind, value), timeout=0.1)
                return
            except queue.Full:
                pass

    def read():
        try:
            if stopped.is_set() or cancelled() or time.monotonic() >= deadline:
                return
            opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), _NoRedirect())
            with opener.open(request, timeout=min(15, max(0.1, deadline - time.monotonic()))) as response:
                shared['response'] = response
                status = response.getcode()
                if status != 200:
                    raise _http_error(status)
                if response.headers.get_content_type() != 'text/event-stream':
                    raise BailianError('百炼未返回有效的流式回复，未将其保存为成功。')
                size = 0
                while not stopped.is_set():
                    line = response.readline(MAX_EVENT + 1)
                    if not line:
                        break
                    size += len(line)
                    if size > MAX_RESPONSE or len(line) > MAX_EVENT:
                        raise BailianError('百炼回复超过传输上限，已停止接收。', 'output_limit')
                    deliver('line', line)
                deliver('end')
        except urllib.error.HTTPError as error:
            deliver('error', _http_error(error.code))
            error.close()
        except BailianError as error:
            deliver('error', error)
        except (OSError, TimeoutError, urllib.error.URLError):
            deliver('error', BailianError('无法完成百炼连接，已保留收到的内容，没有自动重发。', 'bailian_unavailable'))
        except Exception:
            deliver('error', BailianError('百炼连接未完成，未将其保存为成功。', 'bailian_unavailable'))

    worker = threading.Thread(target=read, daemon=True, name='echoes-bailian-stream')
    worker.start()
    data, event_size = [], 0
    try:
        while True:
            _active(deadline, cancelled)
            try:
                kind, value = mailbox.get(timeout=min(0.1, max(0.001, deadline - time.monotonic())))
            except queue.Empty:
                continue
            if kind == 'error':
                raise value
            if kind == 'end':
                if data:
                    raise BailianError('百炼回复流提前结束，已保留收到的内容，没有自动重发。')
                return
            try:
                line = value.decode('utf-8').rstrip('\r\n')
            except UnicodeError:
                raise BailianError('百炼回复编码无效，已停止接收。') from None
            if not line:
                if data:
                    yield '\n'.join(data)
                    data, event_size = [], 0
                continue
            if line.startswith('data:'):
                part = line[5:].lstrip(' ')
                event_size += len(part.encode('utf-8'))
                if event_size > MAX_EVENT:
                    raise BailianError('百炼单次回复片段过大，已停止接收。', 'output_limit')
                data.append(part)
    finally:
        # shutdown interrupts a blocked HTTP read without taking BufferedReader's close lock.
        stopped.set()
        response = shared.get('response')
        try:
            response.fp.raw._sock.shutdown(socket.SHUT_RDWR)
        except (AttributeError, OSError, ValueError):
            pass


def _json(value):
    def invalid_constant(value):
        raise ValueError('Non-finite JSON number')
    return json.loads(value, parse_constant=invalid_constant)


def _tools(value):
    if not isinstance(value, list) or len(value) > 128:
        raise BailianError('本次工具清单无效。', 'bailian_invalid_request')
    result, names = [], set()
    for tool in value:
        if not isinstance(tool, dict) or tool.get('type') != 'function' or not isinstance(tool.get('name'), str) or not FUNCTION.fullmatch(tool['name']) or tool['name'] in names or not isinstance(tool.get('inputSchema'), dict):
            raise BailianError('本次工具定义无效。', 'bailian_invalid_request')
        names.add(tool['name'])
        result.append({'type': 'function', 'function': {'name': tool['name'], 'description': str(tool.get('description', ''))[:3000], 'parameters': tool['inputSchema']}})
    return result, names


def _usage(value):
    return {key: item for key in ('prompt_tokens', 'completion_tokens', 'total_tokens')
            for item in [value.get(key)] if isinstance(item, int) and not isinstance(item, bool) and 0 <= item <= 2 ** 63 - 1} if isinstance(value, dict) else {}


def _tool_text(result):
    if not isinstance(result, dict) or not isinstance(result.get('contentItems'), list):
        raise BailianError('工具未返回有效结果，已停止后续调用。', 'bailian_tool')
    texts = []
    for item in result['contentItems']:
        if not isinstance(item, dict) or item.get('type') != 'inputText' or not isinstance(item.get('text'), str):
            raise BailianError('工具结果暂不支持交给百炼，请改用文字结果或下载文件。', 'bailian_tool')
        texts.append(item['text'])
    value = json.dumps({'success': result.get('success') is True, 'text': '\n'.join(texts)}, ensure_ascii=False)
    if len(value.encode()) > MAX_TOOL_RESULT:
        raise BailianError('工具结果超过本次百炼上下文上限，未截断后继续执行。', 'output_limit')
    return value


def complete(config, messages, tools, on_delta, invoke, deadline, cancelled, web_search=False):
    config = configuration(config)
    if not config['enabled']:
        raise BailianError('百炼尚未启用，请在后台配置。', 'bailian_config')
    if isinstance(deadline, bool) or not isinstance(deadline, (int, float)) or not math.isfinite(deadline) or not callable(cancelled):
        raise BailianError('本次请求时限无效。', 'bailian_invalid_request')
    _active(deadline, cancelled)
    if web_search:
        raise BailianError('此百炼通道尚未启用原生联网，请使用已接入的搜索工具。', 'bailian_invalid_request')
    if not isinstance(messages, list) or not 1 <= len(messages) <= 80 or any(not isinstance(m, dict) or m.get('role') not in ('system', 'user', 'assistant') or not isinstance(m.get('content'), (str, list)) for m in messages):
        raise BailianError('百炼对话格式无效。', 'bailian_invalid_request')
    mapped, names = _tools(tools)
    transcript = [dict(m) for m in messages]
    parts, used_ids, count, output_size, usage = [], set(), 0, 0, {}
    actual_model, model_verified = config['model'], False
    for round_index in range(MAX_CALLS + 1):
        _active(deadline, cancelled)
        body = {'model': config['model'], 'messages': transcript, 'stream': True, 'stream_options': {'include_usage': True}}
        if config['model'].startswith(('qwen-plus', 'qwen-flash')):
            body['enable_thinking'] = False
        if mapped:
            body.update(tools=mapped, parallel_tool_calls=False)
        try:
            encoded = json.dumps(body, ensure_ascii=False, allow_nan=False).encode('utf-8')
        except (ValueError, TypeError, RecursionError):
            raise BailianError('百炼请求参数无法编码。', 'bailian_invalid_request') from None
        if len(encoded) > MAX_REQUEST:
            raise BailianError('百炼请求包含过多上下文或附件，请缩小后发送。', 'bailian_invalid_request')
        request = urllib.request.Request(config['endpoint'] + '/chat/completions', data=encoded, method='POST',
                                         headers={'Authorization': 'Bearer ' + config['api_key'], 'Content-Type': 'application/json', 'Accept': 'text/event-stream'})
        finish, done, calls, round_parts, round_usage = None, False, {}, [], {}
        stream = _events(request, deadline, cancelled)
        try:
            for payload in stream:
                _active(deadline, cancelled)
                if payload == '[DONE]':
                    done = True
                    break
                try:
                    record = _json(payload)
                except (ValueError, TypeError, RecursionError):
                    raise BailianError('百炼回复流格式无效，已保留收到的内容。') from None
                if not isinstance(record, dict) or 'error' in record:
                    raise BailianError('百炼返回错误，已保留收到的内容，没有自动重发。', 'bailian_unavailable')
                model = record.get('model')
                if model is not None:
                    if not isinstance(model, str) or not MODEL.fullmatch(model):
                        raise BailianError('百炼返回了无效的模型标识。')
                    if model_verified and model != actual_model:
                        raise BailianError('百炼返回的模型标识不一致，已保留收到的内容，没有自动重发。')
                    actual_model, model_verified = model, True
                if record.get('usage') is not None:
                    round_usage = _usage(record['usage'])
                choices = record.get('choices', [])
                if not isinstance(choices, list) or len(choices) > 1:
                    raise BailianError('百炼返回了非预期的回复分支。')
                if not choices:
                    continue
                choice = choices[0]
                if not isinstance(choice, dict) or choice.get('index', 0) != 0 or not isinstance(choice.get('delta', {}), dict):
                    raise BailianError('百炼回复片段格式无效。')
                delta = choice.get('delta', {})
                text = delta.get('content')
                if finish is not None and (text or delta.get('tool_calls')):
                    raise BailianError('百炼回复在结束标记后仍有正文或工具请求，已停止接收。')
                if text is not None:
                    if not isinstance(text, str):
                        raise BailianError('百炼回复正文格式无效。')
                    if text:
                        output_size += len(text.encode('utf-8'))
                        if output_size > MAX_OUTPUT:
                            raise BailianError('回复超过显示容量，已保留收到的内容。', 'output_limit')
                        if not round_parts and round_index and parts:
                            output_size += 2
                            if output_size > MAX_OUTPUT:
                                raise BailianError('回复超过显示容量，已保留收到的内容。', 'output_limit')
                            parts.append('\n\n'); on_delta('\n\n')
                        round_parts.append(text); parts.append(text); on_delta(text)
                fragments = delta.get('tool_calls', [])
                if not isinstance(fragments, list) or len(fragments) > MAX_CALLS:
                    raise BailianError('百炼工具请求格式无效。')
                for fragment in fragments:
                    if not isinstance(fragment, dict) or not isinstance(fragment.get('index'), int) or isinstance(fragment.get('index'), bool) or not 0 <= fragment['index'] < MAX_CALLS:
                        raise BailianError('百炼工具调用序号无效。')
                    call = calls.setdefault(fragment['index'], {'id': '', 'name': '', 'arguments': ''})
                    function = fragment.get('function', {})
                    if not isinstance(function, dict) or fragment.get('type', 'function') != 'function':
                        raise BailianError('百炼工具调用类型无效。')
                    for key, value in [('id', fragment.get('id')), ('name', function.get('name')), ('arguments', function.get('arguments'))]:
                        if value is None:
                            continue
                        if not isinstance(value, str):
                            raise BailianError('百炼工具调用内容无效。')
                        call[key] += value
                        if len(call[key].encode()) > (MAX_ARGUMENTS if key == 'arguments' else 256):
                            raise BailianError('百炼工具请求超过容量，未执行。', 'output_limit')
                reason = choice.get('finish_reason')
                if reason is not None:
                    if finish is not None and finish != reason:
                        raise BailianError('百炼回复结束状态不一致。')
                    finish = reason
        finally:
            stream.close()
        for key, value in round_usage.items():
            usage[key] = usage.get(key, 0) + value
        if not done or finish not in ('stop', 'tool_calls'):
            code = 'output_limit' if finish == 'length' else 'bailian_protocol'
            raise BailianError('百炼回复尚未完整结束，已保留收到的内容，没有自动重发。', code)
        if finish == 'stop':
            if calls:
                raise BailianError('百炼工具调用未完整结束，未将其保存为成功。')
            result = {'text': ''.join(parts).strip(), 'model': actual_model, 'model_verified': model_verified,
                      'provider': 'bailian', 'tool_calls': count}
            if usage:
                result['usage'] = usage
            return result
        if not calls or count + len(calls) > MAX_CALLS:
            raise BailianError('本轮工具调用达到上限，已停止后续调用。', 'bailian_tool_limit')
        ordered = [calls[index] for index in sorted(calls)]
        validated, ids = [], set()
        for call in ordered:
            if call['name'] not in names or not re.fullmatch(r'[A-Za-z0-9_-]{1,200}', call['id']) or call['id'] in used_ids or call['id'] in ids:
                raise BailianError('百炼请求了未授权或重复的工具，未执行。', 'bailian_tool')
            try:
                arguments = _json(call['arguments'])
            except (ValueError, TypeError, RecursionError):
                raise BailianError('百炼工具参数不是有效 JSON，未执行。', 'bailian_tool') from None
            if not isinstance(arguments, dict):
                raise BailianError('百炼工具参数必须为对象，未执行。', 'bailian_tool')
            ids.add(call['id']); validated.append((call, arguments))
        used_ids.update(ids)
        transcript.append({'role': 'assistant', 'content': ''.join(round_parts) or None, 'tool_calls': [
            {'id': call['id'], 'type': 'function', 'function': {'name': call['name'], 'arguments': call['arguments']}} for call in ordered]})
        for call, arguments in validated:
            _active(deadline, cancelled)
            count += 1
            try:
                tool_result = invoke(call['name'], arguments)
            except BailianError:
                raise
            except Exception:
                raise BailianError('工具执行未完成，已停止后续调用，没有重复执行。', 'bailian_tool') from None
            _active(deadline, cancelled)
            transcript.append({'role': 'tool', 'tool_call_id': call['id'], 'content': _tool_text(tool_result)})
    raise BailianError('本轮工具调用达到上限，已停止后续调用。', 'bailian_tool_limit')
