"""Bounded, local output labels. Never rename uploads, blobs or existing metadata."""
import hashlib
import re
import unicodedata

MAX_STEM = 70
MAX_CONTEXT = 2000
GENERIC = {
    'artifact', 'attachment', 'audio', 'chart', 'data', 'document', 'download', 'export', 'file',
    'generated', 'generated-image', 'image', 'img', 'output', 'picture', 'report', 'result',
    'returned-file', 'spreadsheet', 'text', 'untitled', 'video', 'new-document', 'new-file',
}
KINDS = {'docx': 'word-document', 'xlsx': 'spreadsheet', 'pptx': 'presentation', 'csv': 'table',
         'tsv': 'table', 'json': 'data', 'md': 'notes', 'txt': 'text', 'pdf': 'document', 'zip': 'archive'}
# This deliberately small vocabulary is a fallback, not a general translation service.
# A model-supplied descriptive English filename remains the primary naming source.
TOPICS = (
    ('seaside', ('海边', '海岸', 'seaside', 'coastal', 'coast')),
    ('bookstore', ('书店', 'bookstore', 'bookshop')),
    ('ocean', ('海洋', '大海', 'ocean', 'sea')),
    ('sunset', ('日落', '晚霞', 'sunset', 'dusk')),
    ('sunrise', ('日出', 'sunrise', 'dawn')),
    ('mountain', ('山峰', '山脉', '雪山', 'mountain', 'mountains')),
    ('forest', ('森林', '树林', 'forest', 'woodland')),
    ('city', ('城市', '街景', 'city', 'cityscape', 'street')),
    ('garden', ('花园', 'garden')),
    ('flower', ('花朵', '鲜花', 'flower', 'flowers', 'floral')),
    ('cat', ('猫', 'cat', 'kitten')),
    ('dog', ('狗', 'dog', 'puppy')),
    ('portrait', ('肖像', '人像', '头像', 'portrait', 'avatar')),
    ('landscape', ('风景', '山水', 'landscape', 'scenery')),
    ('logo', ('标志', '徽标', 'logo', 'logotype')),
    ('icon', ('图标', 'icon', 'favicon')),
    ('line-art', ('简笔画', '线稿', '线条画', 'line-art', 'line art')),
    ('watercolor', ('水彩', 'watercolor', 'watercolour')),
    ('sketch', ('素描', '速写', 'sketch', 'pencil')),
    ('photography', ('摄影', 'photography', 'photograph', 'photo')),
    ('architecture', ('建筑', 'architecture', 'architectural')),
    ('cloud-native', ('云原生', 'cloud-native', 'cloud native')),
    ('kubernetes', ('kubernetes', 'k8s')),
    ('deployment', ('部署', 'deployment', 'deploy')),
    ('observability', ('可观测', 'observability')),
    ('monitoring', ('监控', 'monitoring')),
    ('message-queue', ('消息队列', 'message-queue', 'message queue')),
    ('ai', ('人工智能', 'ai', 'artificial intelligence')),
    ('market', ('市场', '行情', 'market', 'markets')),
    ('stock', ('股票', '股市', 'stock', 'stocks')),
    ('investment', ('投资', 'investment', 'investing')),
    ('travel', ('旅行', '游记', 'travel', 'journey', 'trip')),
    ('portfolio', ('作品集', 'portfolio')),
    ('budget', ('预算', 'budget')),
    ('revenue', ('营收', '收入', 'revenue')),
    ('sales', ('销售', 'sales')),
    ('forecast', ('预测', 'forecast')),
    ('quarterly', ('季度', 'quarterly')),
    ('annual', ('年度', 'annual')),
    ('analysis', ('分析', 'analysis')),
    ('results', ('业绩', '成果', 'results')),
    ('report', ('报告', 'report')),
    ('guide', ('指南', '教程', 'guide', 'tutorial')),
    ('plan', ('计划', '方案', 'plan', 'planning')),
    ('notes', ('笔记', 'notes')),
    ('meeting', ('会议', 'meeting')),
    ('invoice', ('发票', 'invoice')),
    ('resume', ('简历', 'resume')),
    ('presentation', ('演示', 'presentation', 'slides')),
)


def _without_private_text(value):
    value = value[:MAX_CONTEXT]
    value = re.sub(r'(?i)\b(?:https?|file|s3|resource|mcp)://\S+|\bwww\.\S+', ' ', value)
    value = re.sub(r'(?i)\b[A-Z]:[\\/][^\s]+|(?:^|\s)[~/][^\s]+', ' ', value)
    value = re.sub(r'\b(?:[A-Za-z0-9._-]+[\\/]){1,}[^\s]+', ' ', value)
    value = re.sub(r'\b[^\s@]+@[^\s@]+\.[^\s@]+', ' ', value)
    value = re.sub(r'(?i)(?:api[ _-]?key|access[ _-]?key|token|password|passwd|secret|口令|密码|密钥)\s*[:=：]?\s*\S+', ' ', value)
    value = re.sub(r'(?i)\b(?:sk|ak|bearer)[-_ ][A-Za-z0-9._~+/=-]+', ' ', value)
    value = re.sub(r'\b[A-Za-z0-9_-]{32,}\b', ' ', value)
    return value


def naming_context(*values):
    """Only explicit short textual hints; no recursive object/response serialization."""
    result, remaining = [], MAX_CONTEXT
    for value in values:
        if not isinstance(value, str) or not remaining:
            continue
        text = _without_private_text(value[:remaining])
        result.append(text)
        remaining -= min(len(value), remaining)
    return '\n'.join(result)[:MAX_CONTEXT]


def _slug(value):
    value = re.sub(r'([a-z0-9])([A-Z])', r'\1-\2', value)
    value = unicodedata.normalize('NFKD', value).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', '-', value).strip('-')[:MAX_STEM].rstrip('-')


def _descriptive(value):
    if not value or not re.search('[a-z]', value) or value in GENERIC or re.fullmatch(r'con|prn|aux|nul|com[1-9]|lpt[1-9]', value):
        return False
    if re.fullmatch(r'(?:' + '|'.join(GENERIC) + r')(?:-\d+)+', value):
        return False
    if re.fullmatch(r'[a-f0-9-]{16,}|(?:image|file|output|generated)-[a-f0-9-]{8,}', value):
        return False
    return True


def output_name(name, extension, kind='document', context='', digest=''):
    """Return an ASCII content label with the already-validated, unchanged extension."""
    if not isinstance(extension, str) or not re.fullmatch('[a-z0-9]{1,8}', extension):
        raise ValueError('文件扩展名无效。')
    original = name if isinstance(name, str) else ''
    stem = original.rsplit('.', 1)[0] if '.' in original else original
    safe = naming_context(stem)
    if (len(stem) <= 200 and not re.search(r'[\x00-\x1f\x7f/\\%]', stem)
            and safe == stem and stem.isascii()):
        slug = _slug(stem)
        if _descriptive(slug):
            return slug + '.' + extension
    hint = naming_context(stem if safe == stem and not re.search(r'[/\\%]', stem) else '', context).lower()
    matches = []
    for word, terms in TOPICS:
        positions = []
        for term in terms:
            match = re.search(r'(?<![a-z0-9])' + re.escape(term) + r'(?![a-z0-9])', hint) if term.isascii() else re.search(re.escape(term), hint)
            if match:
                positions.append(match.start())
        if positions:
            matches.append((min(positions), word))
    words = [word for _, word in sorted(matches)[:6]]
    slug = _slug('-'.join(words))
    if not _descriptive(slug):
        label = KINDS.get(extension, kind if kind in ('image', 'video', 'audio') else 'document')
        suffix = digest[:10] if isinstance(digest, str) and re.fullmatch(r'[a-f0-9]{10,64}', digest) else hashlib.sha256(hint.encode()).hexdigest()[:10]
        slug = label + '-' + suffix
    return slug + '.' + extension


def unique_name(name, existing):
    """Distinct outputs may share a suggested label, never their download name or blob."""
    taken = {value.casefold() for value in existing if isinstance(value, str)}
    if name.casefold() not in taken:
        return name
    stem, extension = name.rsplit('.', 1)
    for number in range(2, len(taken) + 3):
        suffix = '-' + str(number)
        candidate = stem[:MAX_STEM-len(suffix)].rstrip('-') + suffix + '.' + extension
        if candidate.casefold() not in taken:
            return candidate
    raise ValueError('文件名暂不可用，请重新生成。')
