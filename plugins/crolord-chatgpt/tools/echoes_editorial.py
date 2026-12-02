"""Apply the selected writing workflow to material selection and draft review."""
from datetime import date
from difflib import SequenceMatcher
import base64
import hashlib
from html import escape, unescape
from html.parser import HTMLParser
import json
import math
import re
from urllib.parse import urlsplit

from echoes_events import public_url
from echoes_stock_cards import BUY_TITLE, CARD_TITLES, SECOND_LEVEL, buy_heading, card_markup, card_notes, ensure_buy_heading, note_day, price_text, render_cards, trade_card

PROFILES = {
    'life-writer': ('wayfarer', '从具体场景写起，照片按内容排布。沿用主题字体、图注与原比例图片。选择本次确实到访的 Wayfarer 地点。'),
    'market-analyst': ('markets', '省略主语，按持仓的时间和转折写自然短段。行情解释判断，图表放在相关段落旁，成本与盈亏集中交代一次。'),
}

BOILERPLATE = re.compile(r'^(?:在这个快节奏的时代|在当今(?:的)?(?:时代|社会)|本文将(?:深入)?(?:探讨|剖析|分析|详细介绍)|综上所述[，,：:]|总而言之[，,：:])')
METRIC = re.compile(r'(?<![0-9.])[+-]?\d[\d,.]*\s*(?:[%％]|亿元|万元|元|万股|股|手|个百分点)')
MEDIA_URL = re.compile(r'https?://[^\s<>\u3000-\u303f「」“”【】]+')
TRADE_HEADINGS = re.compile(r'龙虎榜|席位|券商|回购|数据来源|行情来源|板块分析|明日策略')
EDITORIAL_NOTES = re.compile(r'^(?:核验说明|写作说明|生成说明|数据核验)\s*[：:]')
HEADING = re.compile(r'^([#]{1,4})[ \t]+(.+?)\s*$', re.M)
CALENDAR_DATE = (r'(?:(?P<year>\d{4})\s*[年./-]\s*)?(?P<month>\d{1,2})\s*[月./-]\s*'
                 r'(?P<day>\d{1,2})(?!\d)(?:\s*[日号])?')
DATE_CLAIM = re.compile(
    r'(?P<label>截至|截止到|写到|行情截至|行情取到|收盘日(?:是|为|[：:])|'
    r'(?:最新|最近)(?:一个)?交易日(?:是|为|在|[：:]))\s*' + CALENDAR_DATE + r'\s*(?P<close>收盘)?')
ENTRY_CLAIM = re.compile(r'(?<![\d./-])' + CALENDAR_DATE + r'\s*[，,]?\s*[^，,。；;\n]{0,16}?(?:首次买入|买入|买了|建仓|入场)')
WRITTEN_DATE = re.compile(r'(?<![\d./-])(?:19|20)\d{2}\s*(?:年\s*(\d{1,2})\s*月\s*(\d{1,2})\s*[日号]|([-/.])(\d{2})\3(\d{2}))(?!\d)')
MARKET_DATA = re.compile(r'\[roliyal_market_journey data="([A-Za-z0-9+/=]{8,9000})"\]')
STOCK_LAYOUT = re.compile(r'<!-- roliyal-layout ([A-Za-z0-9+/=]{8,3000}) -->')
STOCK_EVENT = re.compile(r'<!-- roliyal-(?:add|sale):')
STOCK_LIST = re.compile(r'(<ul\b[^>]*>)(.*?)(</ul\s*>)', re.I | re.S)
PRICE_IN_TEXT = re.compile(r'(?<![\d.])(\d+(?:\.\d+)?)\s*元')
HOLDING_TITLE = re.compile(r'持有(?:期间|经过)?|持仓(?:期间|经过)?')
CURRENT_HOLDING = re.compile(r'(?:截至|截止到)\s*' + CALENDAR_DATE + r'\s*[，,]\s*(?:这笔仓位)?仍(?:在|继续)持有。\s*')


def claim_matches(claim, day):
    parsed = date.fromisoformat(day)
    return (not claim['year'] or int(claim['year']) == parsed.year) and (int(claim['month']), int(claim['day'])) == (parsed.month, parsed.day)


def repeats_scene(paragraphs):
    if len(paragraphs) < 2:
        return False
    sections = [re.sub(r'\W', '', paragraph) for paragraph in paragraphs]
    ending = sections[-1]
    if not 18 <= len(ending) <= 160:
        return False
    preceding = ''.join(sections[:-1])[-640:]
    blocks = SequenceMatcher(None, preceding, ending, autojunk=False).get_matching_blocks()
    reused = [block.size for block in blocks if block.size >= 3]
    return len(reused) >= 2 and 4 * sum(reused) >= len(ending)


class ArticleMarkup(HTMLParser):
    def __init__(self, *, read_lists=False):
        super().__init__(convert_charrefs=True)
        self.blocks = []
        self.headings = []
        self.list_headings = set()
        self.images = []
        self.links = []
        self.card_types = []
        self.holding_day = None
        self.rules = set()
        self.has_first_person = False
        self.text_tags = ('p', 'h1', 'h2', 'h3', 'h4', 'li') if read_lists else ('p', 'h1', 'h2', 'h3', 'h4')
        self.current = None
        self.words = []
        self.literal = 0

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if any('我' in (attrs.get(key) or '') for key in ('title', 'alt', 'aria-label')):
            self.has_first_person = True
        if tag in ('script', 'style', 'iframe') or 'style' in attrs or any(k.startswith('on') for k in attrs):
            self.rules.add('用 CROLord 的原生文章样式，移除脚本、嵌入框与行内样式。')
        if tag in ('pre', 'script', 'style', 'svg'):
            self.literal += 1
        if self.literal:
            return
        classes = (attrs.get('class') or '').split()
        if 'stock-card' in classes:
            kinds = [kind for kind in CARD_TITLES if f'stock-card--{kind}' in classes]
            self.card_types.append(kinds[0] if tag == 'section' and len(kinds) == 1 else None)
            if kinds == ['holding']:
                self.holding_day = attrs.get('data-market-date')
        if tag in self.text_tags and not (tag == 'p' and self.current == 'li'):
            self.current, self.words = tag, []
        if tag == 'img':
            self.images.append((attrs.get('src'), attrs.get('alt', '')))
        if tag == 'a' and attrs.get('href'):
            self.links.append(attrs['href'])

    def handle_endtag(self, tag):
        if self.literal:
            if tag in ('pre', 'script', 'style', 'svg'):
                self.literal -= 1
            return
        if tag != self.current:
            return
        text = ''.join(self.words).strip()
        if text:
            if tag in ('p', 'li'):
                self.blocks.append(text)
                if tag == 'li' and self.headings:
                    self.list_headings.add(self.headings[-1])
            else:
                self.headings.append((tag, text))
        self.current = None

    def handle_data(self, text):
        if '我' in text:
            self.has_first_person = True
        if self.current and not self.literal:
            self.words.append(text)


class ArticleWorkflow:
    def __init__(self, skill, has_material, message, context=None, *, daily_chart=False, compact_holding=False, sectioned_stock=False):
        self.skill = skill
        self.collection, self.guidance = PROFILES.get(skill, ('', '保留原作者的语言和真实信息，按实际主题组织段落。'))
        self.sources = {'用户素材'} if has_material else set()
        self.evidence_urls = set()
        self.photos = set()
        self.brief = None
        context = context or {}
        self.market = context.get('market') if skill == 'market-analyst' else None
        self.trade = (self.market or {}).get('trade') or {}
        self.daily_chart = skill == 'market-analyst' and daily_chart
        self.compact_holding = self.daily_chart and compact_holding
        self.sectioned_stock = skill == 'market-analyst' and sectioned_stock
        if self.sectioned_stock:
            self.guidance = '用买入、持有或加减仓、卖出等小标题和短条目。省略主语写操作和当时的判断，数据只留能说明这笔交易的几项。'
        self.places = context.get('places', []) if skill == 'life-writer' else []
        self.place_ids = None
        self.journey = None
        self.market_snapshot = None
        self.market_story = {}
        self.stock_cards = None
        self.closed_pnl = None
        request = re.split(r'(?:素材|原文|材料)\s*[：:]', message, maxsplit=1)[0]
        self.detailed = bool(re.search(r'详尽|详细|完整(?:列出|分析|表格)|逐项|逐笔|所有数据|全文|逐字|原样', request))

    def add_material(self, messages):
        for message in messages:
            if message.get('role') == 'user':
                self.photos.update(url.rstrip(').,，。') for url in MEDIA_URL.findall(message['content']))

    def prepare(self, arguments, urls):
        focus, evidence = arguments.get('focus'), arguments.get('evidence')
        if not isinstance(focus, str) or not 5 <= len(focus.strip()) <= 180:
            raise ValueError('请用一句具体判断、问题或场景概括全文。')
        if not isinstance(evidence, list) or not 1 <= len(evidence) <= (8 if self.detailed else 5):
            raise ValueError('请选择支持主线的关键材料。通常一到五条，完整分析可保留八条重点。')
        allowed = self.sources | set(urls)
        chosen = []
        evidence_urls = set()
        for item in evidence:
            if not isinstance(item, dict) or not isinstance(item.get('source'), str) or item['source'] not in allowed or not isinstance(item.get('detail'), str) or not 2 <= len(item['detail'].strip()) <= 420:
                raise ValueError('每条材料需要具体内容与本轮来源。source 可逐字填写：' + '、'.join(sorted(self.sources)) + '，或本轮已读网页的原始 URL。')
            detail = item['detail'].strip()
            if detail in chosen:
                raise ValueError('保留一次相同证据即可。')
            chosen.append(detail)
            if public_url(item['source']):
                evidence_urls.add(item['source'])
        places = arguments.get('place_ids')
        if self.skill == 'life-writer' and places is not None:
            valid = {item['id'] for item in self.places}
            if not isinstance(places, list) or len(places) > 8 or not all(type(i) is int and i in valid for i in places):
                raise ValueError('只从本轮提供的 Wayfarer 地点中选取实际到访的 ID。')
            self.place_ids = list(dict.fromkeys(places))
        if self.skill == 'market-analyst':
            if self.daily_chart and not self.compact_holding and 'stock_cards' in arguments:
                raise ValueError('用 focus 和 evidence 组织自然段，日 K 由 Markets 数据自动生成。')
            self.stock_cards = card_notes(arguments['stock_cards'], compact=self.compact_holding) if 'stock_cards' in arguments else None
        self.evidence_urls = evidence_urls
        self.brief = (focus.strip(), tuple(chosen))
        return f'已确定主线并选定 {len(chosen)} 条材料。{self.guidance}'

    def market_window(self, arguments):
        if not self.market:
            raise ValueError('需要一个可确认的沪深北股票代码，才能读取对应的 Markets 记录。')
        data = self.market
        scope = data.get('date_scope')
        locked = isinstance(scope, dict)
        if locked:
            start, end = scope.get('entry'), scope.get('article_date')
        else:
            start, end = arguments.get('start'), arguments.get('end')
        if any(day is not None and not self.valid_journey_date(day) for day in (start, end)):
            raise ValueError('入场日和记录截止日使用 YYYY-MM-DD 格式。')
        closed_through = data.get('closed_through') or '9999-12-31'
        bars = [row for row in data.get('bars', []) if isinstance(row, list) and len(row) >= 4
                and self.valid_journey_date(row[0]) and row[0] <= closed_through
                and all(type(x) in (int, float) and math.isfinite(x) and x > 0 for x in row[1:4])]
        bars.sort(key=lambda row: row[0])
        trade_day = scope.get('trade_day') if locked else None
        cutoff = max(end or '', trade_day) if self.valid_journey_date(trade_day) else end
        if start and cutoff and start > cutoff:
            raise ValueError('入场日不能晚于记录截止日。')
        if not locked and cutoff and cutoff > closed_through:
            raise ValueError('所选日期还没有完成收盘，请使用最近已收盘交易日。')
        limit = min(cutoff or closed_through, closed_through)
        through = [row for row in bars if row[0] <= limit]
        current = self.price_context(through)
        market_as_of = current['as_of'] if current else None
        if locked:
            end = market_as_of
        else:
            end = cutoff or market_as_of
        notes = [note for note in data['notes'] if not locked or not cutoff or not note.get('published') or note['published'] <= cutoff]
        result = {key: data.get(key) for key in ('symbol', 'url', 'notes_status')}
        result['notes'] = notes
        snapshot = {'symbol': data['symbol'], 'note_ids': [note['id'] for note in notes]}
        if locked:
            dates = {'today': scope['today'], 'entry': start, 'article_date': scope['article_date'], 'market_as_of': market_as_of}
            result['dates'] = snapshot['date_scope'] = dates
        reference = arguments.get('cost_reference')
        if self.trade.get('state'):
            reference = {'price': self.trade['cost']} if (self.trade.get('cost') and market_as_of and (not start or start <= market_as_of)) else None
        if reference is not None:
            if locked and (not end or start and start > end):
                raise ValueError('所取行情没有覆盖买入后的收盘，不能按这次持仓计算浮盈亏。请不传 cost_reference，再读取实际收盘。')
            if not isinstance(reference, dict) or not end or (reference.get('as_of') != end and not (locked and 'as_of' not in reference)):
                raise ValueError(f'成本参照日期须对应本轮行情日 {end}。在日期已锁定的请求中也可以只填 price。')
            snapshot['cost_reference'] = {'price': self.journey_price(reference.get('price')), 'as_of': end}
        frame = {'name': data.get('name') or data['symbol'], 'symbol': data['symbol'], 'source': data.get('source'), 'as_of': end}
        if current:
            frame.update(current, previous_close=through[-2][1] if len(through) > 1 else None)
        if reference is not None:
            frame['cost_per_share'] = snapshot['cost_reference']['price']
        daily = data.get('daily') or {}
        if current:
            frame.update(self.session_metrics(daily, current['as_of'], current['close']))
        if self.valid_journey_date(trade_day):
            at_trade = [row for row in through if row[0] <= trade_day]
            if at_trade and at_trade[-1][0] == trade_day:
                trade_session = self.price_context(at_trade)
                trade_session.update(self.session_metrics(daily, trade_day, trade_session['close']))
                result['trade_session'] = trade_session
        self.market_snapshot = frame
        result.update(market_snapshot=frame, current_context=current, source=data.get('source'), stale=data.get('stale', False))
        if self.trade.get('state'):
            result['trade'] = self.trade
            result['trade_checks'] = data.get('trade_checks', {})
        if self.daily_chart and current:
            visible = [row for row in through if not start or start > market_as_of or row[0] >= start][-16:]
            daily_k = []
            for day, close, high, low, *extra in visible:
                if len(extra) < 2 or type(extra[1]) not in (int, float) or not low <= min(close, extra[1]) <= max(close, extra[1]) <= high:
                    continue
                volume = extra[0] if type(extra[0]) in (int, float) and math.isfinite(extra[0]) and extra[0] >= 0 else None
                daily_k.append([day, extra[1], high, low, close, volume])
            if daily_k and daily_k[-1][0] == current['as_of']:
                snapshot['daily_k'] = daily_k
                result['daily_k'] = daily_k
        if locked and start and end and start > end:
            result['window_status'] = '已核对的收盘早于首次买入，当前交易尚无可用收盘记录。'
        elif not start or not end:
            result['window_status'] = '已按实际交易日获取收盘快照。完整持仓波动需要真实入场日。' if current else '尚未取到指定日期的收盘行情。'
        else:
            first, last = date.fromisoformat(start), date.fromisoformat(end)
            result.update(start=start, end=end, calendar_days=(last - first).days)
            holding = [row for row in through if start <= row[0]]
            result['entry_context'] = self.price_context([row for row in bars if row[0] < start])
            if holding:
                if self.sectioned_stock and holding[0][0] == start:
                    entry_session = self.price_context([row for row in through if row[0] <= start])
                    entry_session.update(self.session_metrics(daily, start, entry_session['close']))
                    result['entry_session'] = entry_session
                lowest = min(holding, key=lambda row: row[3])
                highest = max(holding, key=lambda row: row[2])
                complete = bars[0][0] <= start and end <= bars[-1][0]
                result.update(window_status='covered' if complete else 'partial', observed_from=holding[0][0],
                              observed_to=holding[-1][0], trading_days=len(holding),
                              period_low={'date': lowest[0], 'price': lowest[3]},
                              period_high={'date': highest[0], 'price': highest[2]},
                              first_close=holding[0][1], last_close=holding[-1][1])
                available_sources = self.sources | ({'Markets 拿捏历程'} if notes else set())
                size = min(32, len(holding))
                if size > 1:
                    indices = {round(i * (len(holding) - 1) / (size - 1)) for i in range(size)}
                    events = arguments.get('events', [])
                    if not isinstance(events, list) or len(events) > 16:
                        raise ValueError('最多提供16条有真实记录的操作。')
                    selected_events = []
                    for event in events:
                        if not isinstance(event, dict) or event.get('action') not in ('buy', 'add', 'reduce', 'sell') or event.get('source') not in available_sources:
                            raise ValueError('操作只使用本轮用户素材或已读 Markets 记录，并写明 source。')
                        day = event.get('date')
                        if not self.valid_journey_date(day) or not start <= day <= end:
                            raise ValueError('操作日期须为持有窗口内真实日期。')
                        item = {'date': day, 'action': event['action']}
                        if event.get('price') is not None:
                            item['price'] = self.journey_price(event['price'])
                        selected_events.append(item)
                        indices.update(i for i, row in enumerate(holding) if row[0] == day)
                    history = arguments.get('cost_history', [])
                    if not isinstance(history, list) or len(history) > 16:
                        raise ValueError('成本变化最多16条，只填实际持仓记录。')
                    cost_history = []
                    for item in history:
                        if not isinstance(item, dict) or item.get('source') not in available_sources:
                            raise ValueError('成本变化需要本轮已核对的真实记录来源。')
                        day = item.get('date')
                        if not self.valid_journey_date(day) or not start <= day <= end or (cost_history and day <= cost_history[-1]['date']):
                            raise ValueError('成本记录按真实日期递增，并位于持有窗口内。')
                        cost_history.append({'date': day, 'price': self.journey_price(item.get('price'))})
                        indices.update(i for i, row in enumerate(holding) if row[0] == day)
                    if cost_history:
                        snapshot['cost_history'] = cost_history
                    sampled = [holding[i] for i in sorted(indices)]
                    snapshot.update(first=holding[0][0], last=holding[-1][0],
                                    dates=[row[0] for row in sampled], chart=[row[1] for row in sampled], events=selected_events)
            else:
                result['window_status'] = 'unavailable'
        self.journey = snapshot
        self.market_story = result
        if notes or current:
            self.sources.add('Markets 拿捏历程')
        return result

    def review_market_dates(self, text):
        dates = (self.journey or {}).get('date_scope')
        if not dates:
            return []
        if re.search(r'今天|昨天|昨日|前天|截至目前', text):
            return ['这篇手记可在日后回看。请把行情和交易中的相对日期改成已核对的具体日期。']
        for claim in DATE_CLAIM.finditer(text):
            market_day = dates['market_as_of']
            is_close = claim['close'] or claim['label'] not in ('截至', '截止到', '写到')
            allowed = [market_day] if is_close else [dates['article_date'], market_day]
            if not any(claim_matches(claim, day) for day in filter(None, allowed)):
                return [f'正文里的「{claim[0].strip()}」与核对结果不一致。WordPress 文章日期为 {dates["article_date"]}，实际收盘日为 {market_day or "待核实"}。']
        if dates['entry'] and not any(claim_matches(claim, dates['entry']) for claim in ENTRY_CLAIM.finditer(text)):
            return [f'请在买入记录中保留作者已确认的首次买入日 {dates["entry"]}，例如以实际日期接买入动作。']
        return []

    @staticmethod
    def valid_journey_date(value):
        if not isinstance(value, str) or not re.fullmatch(r'\d{4}-\d{2}-\d{2}', value):
            return False
        try:
            date.fromisoformat(value)
        except ValueError:
            return False
        return True

    @staticmethod
    def journey_price(value):
        try:
            price = float(value)
        except (ValueError, TypeError):
            raise ValueError('价格需要可核实的正数。') from None
        if isinstance(value, bool) or not math.isfinite(price) or not 0 < price < 10000000:
            raise ValueError('价格需要可核实的正数。')
        return price

    @staticmethod
    def session_metrics(daily, day, close):
        metrics = daily.get(day, {}) if isinstance(daily, dict) else {}
        matches = {}
        if type(metrics.get('main_net')) in (int, float) and type(metrics.get('flow_close')) in (int, float) and abs(metrics['flow_close'] - close) < 0.005:
            matches['main_net'] = metrics['main_net']
        if type(metrics.get('close')) in (int, float) and abs(metrics['close'] - close) < 0.005:
            matches.update({key: metrics[key] for key in ('amount', 'turnover') if type(metrics.get(key)) in (int, float)})
        return matches

    @staticmethod
    def price_context(bars):
        if not bars:
            return None
        last = bars[-1]
        averages = {str(size): round(sum(row[1] for row in bars[-size:]) / size, 4)
                    for size in (5, 10, 20) if len(bars) >= size}
        recent = bars[-5:]
        low = min(recent, key=lambda row: row[3])
        high = max(recent, key=lambda row: row[2])
        result = {'as_of': last[0], 'close': last[1], 'moving_averages': averages,
                  'open': last[5] if len(last) > 5 else None, 'high': last[2], 'low': last[3],
                  'volume': last[4] if len(last) > 4 else None,
                  'recent_low': {'date': low[0], 'price': low[3], 'sessions': len(recent)},
                  'recent_high': {'date': high[0], 'price': high[2], 'sessions': len(recent)}}
        if len(bars) >= 6 and all(len(row) >= 5 and type(row[4]) in (int, float) and math.isfinite(row[4]) and row[4] >= 0 for row in bars[-6:]):
            previous_volume = sum(row[4] for row in bars[-6:-1]) / 5
            if previous_volume > 0:
                result['volume_vs_previous5'] = round(last[4] / previous_volume, 4)
        return result

    def render_stock_cards(self, content):
        if self.skill != 'market-analyst':
            return content
        if STOCK_EVENT.search(content):
            return content
        if self.trade.get('state'):
            return trade_card(content, self.market_snapshot or {}, self.trade)
        snapshot = {**(self.market_snapshot or {}), 'closed_pnl': self.closed_pnl}
        return render_cards(content, snapshot, self.stock_cards, compact=self.compact_holding)

    @staticmethod
    def stock_section_list(content, heading):
        next_heading = SECOND_LEVEL.search(content, heading.end())
        return STOCK_LIST.search(content, heading.end(), next_heading.start() if next_heading else len(content))

    @staticmethod
    def stock_prices(section):
        if not section:
            return set()
        text = unescape(re.sub(r'<[^>]+>', '', section[2]))
        return {float(price) for price in PRICE_IN_TEXT.findall(text)}

    def enrich_purchase(self, content, *, entry_only=False):
        if not self.sectioned_stock or (not entry_only and self.trade.get('state') != 'holding'):
            return content
        entry = self.market_story.get('entry_session')
        heading = buy_heading(content)
        buy = self.stock_section_list(content, heading) if heading else None
        if not buy or not entry:
            return content
        if not self.stock_prices(buy).intersection((entry['low'], entry['high'], entry['close'])):
            context = f'{note_day(entry["as_of"])}盘中最低到 {price_text(entry["low"])}，收在 {price_text(entry["close"])}。'
            content = content[:buy.start(3)] + f'<li>{context}</li>\n' + content[buy.start(3):]
        if entry_only or self.market_story.get('trading_days', 0) < 2:
            return content
        low = self.market_story['period_low']
        high = self.market_story['period_high']
        last_day = self.market_story['end']
        last_close = self.market_story['last_close']
        holding_heading = next((item for item in SECOND_LEVEL.finditer(content) if HOLDING_TITLE.fullmatch(item[1].strip())), None)
        holding = self.stock_section_list(content, holding_heading) if holding_heading else None
        prices = self.stock_prices(holding)
        if prices.intersection({low['price'], high['price']} - {last_close}):
            return content
        context = f'这一段的最低价出现在 {note_day(low["date"])}，盘中到过 {price_text(low["price"])}。'
        if last_close not in prices and last_day != low['date']:
            context += f'到 {note_day(last_day)}，收在 {price_text(last_close)}。'
        if low['price'] in prices:
            if high['price'] in prices:
                return content
            context = f'这一段的最高价出现在 {note_day(high["date"])}，盘中到过 {price_text(high["price"])}。'
        item = f'<li>{context}</li>\n'
        if holding:
            return content[:holding.start(3)] + item + content[holding.start(3):]
        index = holding_heading.end() if holding_heading else self.stock_section_list(content, buy_heading(content)).end()
        title = '' if holding_heading else '<h2>持有</h2>\n'
        return content[:index] + '\n\n' + title + '<ul>\n' + item + '</ul>\n\n' + content[index:].lstrip('\n')

    def proofread(self, content, *, short_dates=True):
        if self.skill != 'market-analyst':
            return content
        def edit(part):
            part = re.sub(r'((?:看作|认为是|觉得(?:只是)?|当成|以为(?:是)?|只是|判断为|理解成)\s*[“"「]?)吸盘', r'\1洗盘', part)
            if short_dates:
                part = WRITTEN_DATE.sub(lambda m: f'{int(m[1] or m[4])} 月 {int(m[2] or m[5])} 日', part)
            return part.replace('仍继续持有', '仍在持有')
        parts = re.split(r'(<!--.*?-->|<[^>]*>|\[roliyal_[^\]]*\])', content, flags=re.S)
        return ''.join(edit(part) if index % 2 == 0 else part for index, part in enumerate(parts))

    def saved_journey(self, tag):
        try:
            data = json.loads(base64.b64decode(tag[1], validate=True)) if tag else {}
        except (ValueError, UnicodeError):
            return {}
        return data if isinstance(data, dict) and data.get('symbol') == self.market['symbol'] else {}

    def purchase_snapshot(self, original, entry):
        if not self.valid_journey_date(entry):
            return {}
        for row in self.saved_journey(MARKET_DATA.search(original)).get('daily_k') or []:
            if isinstance(row, list) and len(row) == 6 and row[0] == entry and type(row[4]) in (int, float) and math.isfinite(row[4]) and row[4] > 0:
                return {'as_of': entry, 'close': row[4]}
        scope = self.market.get('date_scope') or {}
        if entry <= min(scope.get('article_date') or entry, scope.get('closed_through') or self.market.get('closed_through') or entry):
            for row in self.market.get('bars') or []:
                if isinstance(row, list) and len(row) >= 2 and row[0] == entry and type(row[1]) in (int, float) and math.isfinite(row[1]) and row[1] > 0:
                    return {'as_of': entry, 'close': row[1]}
        return {}

    def refresh_stock_chart(self, chart):
        if not (self.market.get('date_scope') or {}).get('trade_day') or not self.market.get('bars'):
            return chart
        if self.journey is None:
            self.market_window({})
        series = self.journey.get('daily_k') or []
        if not series:
            return chart
        old_days = [row[0] for row in self.saved_journey(MARKET_DATA.search(chart)).get('daily_k') or []
                    if isinstance(row, list) and row and self.valid_journey_date(row[0])]
        if old_days and max(old_days) > series[-1][0]:
            return chart
        data = base64.b64encode(json.dumps(self.journey, ensure_ascii=False, separators=(',', ':')).encode()).decode()
        return '[roliyal_market_journey data="' + data + '"]'

    def check_stock_copy(self, content='', title='', excerpt='', *, markup=None):
        if self.skill != 'market-analyst':
            return
        if markup is None:
            markup = ArticleMarkup()
            markup.feed(content)
        if markup.has_first_person or any('我' in unescape(text) for text in (title, excerpt) if isinstance(text, str)):
            raise ValueError('股票手记的标题、摘要、正文、图注和交易卡不得出现「我」。保留实际操作和判断，改成省略主语的写法。')

    def stock_note(self, text):
        note = self.proofread(text.strip())
        self.check_stock_copy(note)
        if re.search(r'[<>]|\[roliyal_', note) or EDITORIAL_NOTES.match(note):
            raise ValueError('只填写可直接放进手记的文字。')
        return escape(' '.join(note.split()))

    def stock_recap(self, summary, label):
        items = [self.stock_note(line) for line in summary.splitlines() if line.strip()]
        if not items:
            return ''
        items[0] = f'<strong>{label}</strong> {items[0]}'
        return ''.join(f'\n<li>{item}</li>' for item in items)

    def trade_day_observation(self, day, fill):
        if self.journey is None and self.market.get('bars'):
            self.market_window({})
        snapshot = self.market_story.get('trade_session') or self.market_snapshot or {}
        close = snapshot.get('close')
        if snapshot.get('as_of') != day or close is None:
            return ''
        difference = round(close - float(fill), 4)
        label = '模拟成交价' if self.trade.get('origin') == 'simulation' else '成交价'
        comparison = (f'，比{label}{"高" if difference > 0 else "低"} {price_text(abs(difference))}'
                      if difference else f'，与这笔{label}一致')
        return f'\n<li>当天收在 {price_text(close)}{comparison}。</li>'

    def date_holding_before_close(self, content, day):
        for heading in SECOND_LEVEL.finditer(content):
            if not HOLDING_TITLE.fullmatch(heading[1].strip()):
                continue
            section = self.stock_section_list(content, heading)
            if not section:
                continue
            def edit(item):
                current = CURRENT_HOLDING.match(item[2].lstrip())
                if not current or not claim_matches(current, day):
                    return item[0]
                remainder = item[2].lstrip()[current.end():]
                return item[1] + note_day(day) + '清仓前，仍持有这笔仓位。' + remainder + item[3]
            revised = re.sub(r'(<li\b[^>]*>)(\s*.*?)(</li\s*>)', edit, section[2], flags=re.I | re.S)
            if revised != section[2]:
                return content[:section.start(2)] + revised + content[section.end(2):]
        return content

    def append_add(self, original, summary):
        trade = self.trade
        day = trade['add_date']
        details = self.trade_day_observation(day, trade['add_price']) + self.stock_recap(summary, '当时怎么想')
        action = '模拟加仓' if trade.get('origin') == 'simulation' else '加仓'
        record = (f'<h2>加仓</h2>\n<ul>\n<li><time datetime="{day}">{note_day(day)}</time>，以每股 {price_text(trade["add_price"])}{action}。</li>'
                  f'{details}\n</ul>')
        prices = [('实际加仓价', price_text(trade['add_price'])), ('加仓后每股成本', price_text(trade.get('cost')))]
        record += '\n\n' + card_markup('holding', '加仓记录', prices, note_day(day), '', True)
        return self.append_stock_record(original, 'add', day, [day, trade['add_price']], record)

    def append_sale(self, original, summary):
        trade = self.trade
        selling_day, selling_time = trade['sale_date'], trade.get('sale_time')
        action = {'closed': '清仓', 'reduced': '卖出部分仓位', 'sold': '卖出一笔'}[trade['state']]
        if trade.get('origin') == 'simulation':
            action = '模拟' + action
        stamp = selling_day + ('T' + selling_time if selling_time else '')
        shown = note_day(selling_day)
        heading = {'closed': '清仓', 'reduced': '减仓', 'sold': '卖出'}[trade['state']]
        recap = self.trade_day_observation(selling_day, trade['sale']) + self.stock_recap(summary, '回头看')
        record = (f'<h2>{heading}</h2>\n<ul>\n<li><time datetime="{stamp}">{shown}</time>，以每股 {price_text(trade["sale"])}{action}。</li>'
                  f'{recap}\n</ul>')
        return self.append_stock_record(original, 'sale', selling_day, [selling_day, selling_time, trade['sale'], trade['state']], trade_card(record, {}, trade))

    def append_stock_record(self, original, operation, day, identity, record):
        trade = self.trade
        event_id = hashlib.sha256(json.dumps(identity).encode()).hexdigest()[:16]
        section = f'<!-- roliyal-{operation}:{event_id} -->\n{record.rstrip()}\n<!-- /roliyal-{operation} -->'
        original = self.proofread(original)
        metadata = STOCK_LAYOUT.search(original)
        try:
            layout = json.loads(base64.b64decode(metadata[1], validate=True)) if metadata else None
        except (ValueError, UnicodeError):
            layout = None
        if not isinstance(layout, dict):
            layout = {'skill': 'market-analyst', 'symbol': self.market['symbol']}
        old_trade = layout.get('trade') or (self.market.get('stock_update') or {}).get('original_trade') or {}
        date_key = operation + '_date'
        day_key = operation + '_days'
        days = [value for value in [*(layout.get(day_key) or []), old_trade.get(date_key), day] if self.valid_journey_date(value)]
        layout[day_key] = sorted(set(days))[-24:]
        latest = {**old_trade, 'state': trade['state']}
        for field in ('entry', 'buy_price', 'origin', 'position'):
            if trade.get(field):
                latest[field] = trade[field]
        latest.pop('cost', None)
        if trade.get('cost'):
            latest['cost'] = trade['cost']
        if operation == 'add':
            latest.setdefault('entry_cost', old_trade.get('cost') or trade.get('prior_cost'))
            latest.setdefault('entry_position', old_trade.get('position'))
            latest.pop('position', None)
            latest.update(add_date=day, add_price=trade['add_price'])
        else:
            latest.update(sale_date=day, sale=trade['sale'])
            latest.pop('sale_time', None)
            if trade.get('sale_time'):
                latest['sale_time'] = trade['sale_time']
        layout['trade'] = latest
        layout['stock_cover'] = True
        purchase = {**latest, 'state': 'holding', 'cost': latest.get('entry_cost', latest.get('cost')),
                    'position': latest.get('entry_position', latest.get('position'))}
        buy_day = self.purchase_snapshot(original, purchase.get('entry'))
        stored_chart = MARKET_DATA.search(original)
        chart = self.refresh_stock_chart(stored_chart[0] if stored_chart else '')
        original = MARKET_DATA.sub('', original)
        original = STOCK_LAYOUT.sub('', original).replace('<!-- roliyal-article -->', '').strip()
        marker = STOCK_EVENT.search(original)
        boundary = marker.start() if marker else len(original)
        before, after = original[:boundary], original[boundary:]
        if operation == 'sale' and trade['state'] == 'closed':
            before = self.date_holding_before_close(before, day)
        opening = self.enrich_purchase(ensure_buy_heading(before), entry_only=True)
        original = trade_card(opening, buy_day, purchase, purchase=True).rstrip() + ('\n\n' + after if after else '')
        event = re.compile(f'<!-- roliyal-{operation}:{event_id} -->.*?<!-- /roliyal-{operation} -->', re.S)
        original = event.sub(lambda _: section, original, 1) if event.search(original) else original + '\n\n' + section
        if chart:
            original += '\n\n' + chart
        self.check_stock_copy(original, excerpt=layout.get('summary', ''))
        data = base64.b64encode(json.dumps(layout, ensure_ascii=False, separators=(',', ':')).encode()).decode()
        return '<!-- roliyal-article -->\n<!-- roliyal-layout ' + data + ' -->\n' + original

    def review(self, content, title='', *, excerpt='', original=None, wordpress=False):
        if self.brief is None:
            raise ValueError('请先调用 echoes_article_brief，确定主线并筛选材料，再检查正文。')
        content = self.proofread(content, short_dates=False)
        if wordpress:
            content = self.render_stock_cards(content)
        markup = ArticleMarkup(read_lists=self.sectioned_stock)
        markup.feed(content)
        self.check_stock_copy(title=title, excerpt=excerpt, markup=markup)
        if not markup.blocks and not re.search(r'<(?:p|figure|pre|table)\b', content, re.I):
            plain = re.sub(r'(?ms)^(?:```|~~~).*?^(?:```|~~~)[^\n]*', '', content)
            markup.blocks = [part.strip() for part in re.split(r'\n\s*\n', plain) if part.strip() and not part.lstrip().startswith('#')]
            markup.headings = [('h' + str(len(marker)), text.strip()) for marker, text in HEADING.findall(plain)]
        issues = sorted(markup.rules)
        if any(tag == 'h1' or heading == title for tag, heading in markup.headings):
            issues.append('标题已由 WordPress 显示。正文中的章节从二级标题开始，去掉重复标题。')
        dense = [p for p in markup.blocks if len(p) > 360 and len(re.findall(r'[。！？]', p)) >= 4]
        if not self.detailed and dense:
            issues.append('把过长的段落按叙事或判断分开，给图文留出阅读节奏。')
        if not self.detailed and any(BOILERPLATE.match(p) for p in markup.blocks):
            issues.append('直接写具体事实或结论，删去套话式开头或总结。')
        substantial = [p for p in markup.blocks if len(p) > 24]
        if len(set(substantial)) != len(substantial):
            issues.append('正文有重复段落，请只保留一次。')
        if self.skill == 'life-writer' and not self.detailed and repeats_scene(markup.blocks):
            issues.append('结尾重复了前文的动作或场景细节。把新内容合并到前段，写到最后一个新细节就收笔。')
        if self.skill == 'market-analyst' and not self.detailed and any(len(set(METRIC.findall(p))) >= 9 for p in markup.blocks):
            issues.append('有段落堆叠了多个指标，只保留能支撑判断和操作条件的数字。')
        if self.skill == 'market-analyst':
            if self.sectioned_stock and wordpress and original is None and self.trade.get('state') == 'holding':
                if not any(tag == 'h2' and re.fullmatch(BUY_TITLE, heading) for tag, heading in markup.list_headings):
                    issues.append('请保留「买入」二级标题，在其下用短条目记买入日和理由。')
            if self.compact_holding and any(EDITORIAL_NOTES.match(paragraph) for paragraph in markup.blocks):
                issues.append('核验和写作说明留在对话，正文只保留交易经过与判断。')
            if wordpress and self.compact_holding:
                recorded_trades = original and STOCK_EVENT.search(original)
                if any(kind != 'holding' for kind in markup.card_types) or (len(markup.card_types) > 1 and not recorded_trades):
                    issues.append('普通持有手记保留一张持仓卡，已有交易记录使用各自的卡片。')
            elif wordpress and markup.card_types and (None in markup.card_types or len(set(markup.card_types)) != len(markup.card_types)):
                issues.append('给用到的股票卡片保留正确类型。同一种卡片出现一次即可。')
            if (self.stock_cards is not None or markup.card_types) and re.search(r'(?im)<blockquote\b|^[ \t]*>', content):
                issues.append('把股票数字放在对应卡片里，正文使用原生文字和列表。')
            if self.market and self.journey is None:
                issues.append('先调用 echoes_market_journey 读取同标的 Markets 手记和已确认的持有窗口。')
            issues.extend(self.review_market_dates('\n'.join([title, *markup.blocks, *(heading for _, heading in markup.headings)])))
            dates = (self.journey or {}).get('date_scope')
            if wordpress and dates and 'holding' in markup.card_types and not self.trade.get('state') and not self.closed_pnl and markup.holding_day != dates['market_as_of']:
                issues.append('持仓卡的收盘日与本次 Markets 日 K 不一致，请使用本轮快照重新生成这张持仓卡。')
            if any(TRADE_HEADINGS.search(heading) for _, heading in markup.headings):
                issues.append('将行情嵌入实际持仓转折，省去渠道、席位、回购或策略播报小节。')
            own_host = urlsplit(self.market.get('url', '')).hostname if self.market else None
            external = {url for url in markup.links if public_url(url) and urlsplit(url).hostname != own_host}
            if len(external) > 2 or external - self.evidence_urls:
                issues.append('舆论或公告最多链接两条本轮在 echoes_article_brief 核对过的原始来源。')
        original_images = set()
        if original:
            previous = ArticleMarkup()
            previous.feed(original)
            original_images.update(previous.images)
        seen = set()
        for src, alt in markup.images:
            if (src, alt) not in original_images:
                if not (public_url(src) and src in self.photos) or not isinstance(alt, str) or not alt.strip():
                    issues.append('新配图需要已核对的媒体地址，并填写简短、具体的替代文字。')
                    break
            if src in seen:
                issues.append('同一张图重复插入，请在最相关的段落旁保留一次。')
                break
            seen.add(src)
        if any(not public_url(url) and not re.match(r'^(?:/(?!/)|#|mailto:)', url) for url in markup.links):
            issues.append('检查正文链接，使用可访问的网址或原文锚点。')
        if issues:
            raise ValueError('正文检查需要调整。' + ' '.join(issues))
        return f'正文已检查。{len(markup.blocks)} 段，{len(markup.headings)} 个小节，{len(markup.images)} 张图片。'
