"""Render Markets cards from a dated snapshot and the author's notes."""
from datetime import date
from decimal import Decimal
from html import escape, unescape
import re


CARD_TITLES = {'holding': '持仓', 'funds': '资金', 'trend': '走势', 'outlook': '判断'}
CARD_TAG = re.compile(r'(?m)^[ \t]*(?:(?P<paragraph><p>)[ \t]*)?\[roliyal_stock_card type="(?P<kind>[a-z]+)"\](?(paragraph)[ \t]*</p>)[ \t]*(?=\r?$)')
SAVED_HOLDING = re.compile(r'<section\b[^>]*\bclass="[^"]*\bstock-card--holding\b[^"]*"[^>]*>.*?</section\s*>', re.I | re.S)
BUY_TITLE = r'(?:(?:首次)?买入(?:记录|经过)?|入场|建仓)(?:\s*[｜|：:]\s*[^<>]+)?'
SECOND_LEVEL = re.compile(r'<h2\b[^>]*>(.*?)</h2\s*>', re.I | re.S)
BUY_PARAGRAPH = re.compile(r'<p\b[^>]*>(?:(?!</p>).)*?(?:买入|买了|建仓|入场)(?:(?!</p>).)*?</p>', re.I | re.S)
RECORD_BLOCK = re.compile(r'<(p|ul|ol)\b[^>]*>.*?</\1\s*>', re.I | re.S)


def card_notes(value, *, compact=False):
    def text(item, maximum):
        return isinstance(item, str) and 1 <= len(item.strip()) <= maximum and not re.search(r'[\[\]<>\r\n]', item)

    fields = {'position'} if compact else {'observations', 'position', 'support', 'resistance'}
    if not isinstance(value, dict) or set(value) - fields:
        raise ValueError('持仓卡只接受本人确认的 position。' if compact else 'stock_cards 只接受 observations、position、support 和 resistance。')
    result = {}
    if 'position' in value:
        if not text(value['position'], 28):
            raise ValueError('仓位只填本人确认的简短记录。')
        result['position'] = value['position'].strip()
    if compact:
        return result
    observations = value.get('observations')
    if not isinstance(observations, list) or not 1 <= len(observations) <= 3 or not all(text(item, 96) for item in observations):
        raise ValueError('判断卡填一到三条具体观察，每条最多 96 个字。')
    result['observations'] = [item.strip() for item in observations]
    for key in ('support', 'resistance'):
        if key not in value:
            continue
        price = value[key]
        if type(price) not in (int, float) or not 0 < price < 10_000_000:
            raise ValueError('支撑和压力需要有依据的价格。')
        result[key] = price
    return result


def price_text(value):
    if value is None:
        return '待核对'
    price = f'{Decimal(str(value)):.4f}'.rstrip('0')
    whole, fraction = price.split('.')
    return whole + '.' + fraction.ljust(2, '0') + ' 元'


def note_day(value):
    day = date.fromisoformat(value)
    return f'{day.month} 月 {day.day} 日'


def buy_heading(content):
    for heading in SECOND_LEVEL.finditer(content):
        text = unescape(re.sub(r'<[^>]+>', '', heading[1])).strip()
        if re.fullmatch(BUY_TITLE, text):
            return heading
    return None


def ensure_buy_heading(content):
    if buy_heading(content):
        return content
    paragraph = BUY_PARAGRAPH.search(content)
    index = paragraph.start() if paragraph else 0
    return content[:index] + '<h2>买入</h2>\n' + content[index:]


def trade_card(content, snapshot, trade, *, purchase=False):
    state = trade['state']
    cost = trade.get('cost')
    day = snapshot.get('as_of')
    sale = trade.get('sale')
    detail = ''
    if state == 'holding':
        close = snapshot.get('close')
        if trade.get('entry') and (not day or day < trade['entry']):
            day = close = None
        value = '待核对'
        if cost and close is not None:
            basis = Decimal(cost)
            diff = Decimal(str(close)) - basis
            value = f'{diff / basis:+.2%}'
            detail = f'{diff:+.2f} 元 / 股'
        rows = [('持仓成本', price_text(cost)), ('收盘', price_text(close)), ('浮盈亏', value)]
        status = trade.get('position') or ('' if purchase else '持有中')
        dated = f'{note_day(day)} 收盘' if day else '收盘待核对'
        title = '买入持仓' if purchase else '持仓'
    else:
        day = trade.get('sale_date')
        status = {'reduced': '已减仓', 'sold': '已卖出', 'closed': '已清仓'}[state]
        result = '待核对'
        if sale and cost:
            basis = Decimal(cost)
            diff = Decimal(sale) - basis
            result = f'{diff / basis:+.2%}'
            detail = f'{diff:+.2f} 元 / 股'
            if state == 'closed':
                status += ' · ' + ('价差盈利' if diff > 0 else '价差亏损' if diff < 0 else '价差持平')
        title = '减仓记录' if state == 'reduced' else '交易结果'
        dated = note_day(day) if day else ''
        rows = [('记录成本', price_text(cost)), ('实际卖出价', price_text(sale)), ('按价差（未计费）', result)]
    subtitle = ' · '.join(text for text in (dated, status) if text)
    new_card = card_markup('holding', title, rows, subtitle, detail, True, day if state == 'holding' else None)
    content = SAVED_HOLDING.sub('', content)
    content = CARD_TAG.sub('', content)
    heading = buy_heading(content) if state == 'holding' else None
    record = BUY_PARAGRAPH.search(content) if purchase and heading is None else None
    anchor = record or RECORD_BLOCK.search(content, heading.end() if heading else 0)
    index = anchor.end() if anchor else len(content.partition('\n\n')[0])
    return content[:index] + '\n\n' + new_card + '\n\n' + content[index:].lstrip('\n')


def money_text(value, *, signed=False):
    if value is None:
        return '待同步'
    sign = '-' if value < 0 else '+' if signed and value > 0 else ''
    amount = abs(value)
    for scale, unit in ((100_000_000, '亿元'), (10_000, '万元'), (1, '元')):
        if amount >= scale or scale == 1:
            digits = f'{amount / scale:.2f}'.rstrip('0').rstrip('.')
            return f'{sign}{digits} {unit}'


def render_cards(content, snapshot, notes, *, compact=False):
    used = []
    allowed = {'holding'} if compact else CARD_TITLES.keys()
    placement = '在合适的段落后单独放一次持仓卡。' if compact else '请在相关段落之间各放一次持仓、资金、走势和判断卡片。'

    def render(match):
        kind = match['kind']
        if kind not in allowed or kind in used:
            raise ValueError(placement)
        if notes is None:
            raise ValueError('先用 echoes_article_brief 提交 stock_cards，再放卡片。')
        used.append(kind)
        return render_card(kind, snapshot, notes, compact=compact)

    rendered = CARD_TAG.sub(render, content)
    if '[roliyal_stock_card' in rendered.lower():
        raise ValueError('请把每个卡片标记各放在独立的一行。')
    if notes is not None and set(used) != allowed:
        raise ValueError(placement)
    return rendered


def render_card(kind, snapshot, notes, *, compact=False):
    market = snapshot or {}
    day = market.get('as_of')
    close = market.get('close')
    cost = market.get('cost_per_share')
    detail = ''
    if kind == 'holding':
        settlement = market.get('closed_pnl')
        if settlement:
            basis = 'net' if settlement['fees_known'] else 'gross'
            rows = [('买入成交额', money_text(Decimal(settlement['buy_total']))),
                    ('卖出成交额', money_text(Decimal(settlement['sell_total']))),
                    ('已实现盈亏' if basis == 'net' else '已实现盈亏（未计费）', money_text(Decimal(settlement[f'{basis}_pnl']), signed=True)),
                    ('收益率', f'{Decimal(settlement[f"{basis}_percent"]):+.2f}%')]
        else:
            if compact and (cost is None or close is None or not day):
                raise ValueError('先核对持仓成本与当日收盘，再添加持仓卡。')
            pnl = percent = '待核对'
            if cost is not None and close is not None:
                change = Decimal(str(close)) - Decimal(str(cost))
                pnl = f'{change:+.2f} 元 / 股'
                percent = f'{change / Decimal(str(cost)):+.2%}'
            rows = [('持仓成本', price_text(cost)), ('收盘', price_text(close)), ('每股浮盈亏', pnl), ('浮盈亏比例', percent)]
        name, symbol = market.get('name'), market.get('symbol')
        code = symbol[2:] if symbol and symbol != name else ''
        subtitle = ' · '.join(item for item in (name, code, day, '已清仓' if settlement else notes.get('position')) if item)
        if compact:
            dated = date.fromisoformat(day) if day else None
            when = f'{dated.year} 年 {dated.month} 月 {dated.day} 日' if dated else ''
            if settlement:
                detail = rows[-1][1]
                rows = rows[:-1]
            else:
                when += '收盘'
                detail = pnl
                rows = rows[:2] + [('浮盈亏', percent)]
            subtitle = ' · '.join(item for item in (when, '已清仓' if settlement else notes.get('position')) if item)
    elif kind == 'funds':
        turnover = market.get('turnover')
        rows = [('成交额', money_text(market.get('amount'))),
                ('换手率', f'{turnover:.2f}%' if turnover is not None else '待同步'),
                ('主力净额', money_text(market.get('main_net'), signed=True))]
        subtitle = ' · '.join(item for item in (day, '东方财富' if any(value != '待同步' for _, value in rows) else '') if item)
    elif kind == 'trend':
        averages = market.get('moving_averages', {})
        rows = [('近期低点', price_text(market.get('recent_low', {}).get('price'))), ('前收', price_text(market.get('previous_close')))]
        rows.extend((f'{size} 日线', price_text(averages.get(size))) for size in ('5', '10', '20'))
        for label, key in (('观察支撑', 'support'), ('观察压力', 'resistance')):
            if key not in notes:
                continue
            price = price_text(notes[key])
            match = next((index for index, (_, value) in enumerate(rows) if value == price), None)
            if match is None:
                rows.append((label, price))
            else:
                rows[match] = (f'{rows[match][0]} · {label.removeprefix("观察")}', price)
        subtitle = day or ''
    else:
        rows = []
        subtitle = ''

    return card_markup(kind, CARD_TITLES[kind], rows, subtitle, detail, compact, day, notes.get('observations', ()))


def card_markup(kind, title, rows, subtitle, detail, compact, day=None, observations=()):
    style = ' stock-card--compact' if compact else ''
    dated_holding = f' data-market-date="{escape(day)}"' if kind == 'holding' and day else ''
    parts = [f'<section class="stock-card stock-card--{kind}{style}"{dated_holding}>', '<div class="stock-card__header">',
             f'<div class="stock-card__title">{title}</div>']
    if subtitle:
        parts.append(f'<div class="stock-card__meta">{escape(subtitle)}</div>')
    parts.append('</div>')
    if rows:
        parts.append('<dl class="stock-card__metrics">')
        for index, (label, value) in enumerate(rows):
            note = f' <small class="stock-card__meta">{escape(detail)}</small>' if detail and index == len(rows) - 1 else ''
            parts.append(f'<div class="stock-card__metric"><dt>{label}</dt><dd>{escape(value)}{note}</dd></div>')
        parts.append('</dl>')
    else:
        parts.append('<ul class="stock-card__observations">')
        parts.extend(f'<li>{escape(observation)}</li>' for observation in observations)
        parts.append('</ul>')
    parts.append('</section>')
    return '\n'.join(parts)
