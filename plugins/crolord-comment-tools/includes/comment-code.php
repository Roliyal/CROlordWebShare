<?php
if (!defined('ABSPATH')) exit;

/** The editor and the server use the same high-confidence source signatures. */
function fct_code_patterns() {
    return array(
        'PHP' => '^<\?(?:php\b|=)',
        'XML' => '^<\?xml\b',
        'HTML' => '^(?:<!doctype[ \t]+html\b|<(?:html|div|section|script|style|template|form|input|button|svg)\b[^>]*>)',
        'TypeScript' => '^(?:(?:export[ \t]+)?(?:interface|type)[ \t]+\w+[ \t]*(?:[={<>]|extends\b)|(?:const|let)[ \t]+[$\w]+[ \t]*:[^=\n]+=)',
        'JavaScript' => '^(?:(?:export[ \t]+(?:default[ \t]+)?)?(?:async[ \t]+)?function[ \t]+\w+[ \t]*\(|(?:const|let|var)[ \t]+[$\w]+[ \t]*=[ \t]*\S|(?:console|document)\.[A-Za-z_$][\w$]*[ \t]*\(|import[ \t]+[^\n]+[ \t]+from[ \t]+["\x27])',
        'Python' => '^(?:#![^\n]*\bpython[0-9.]*\b|(?:(?:async[ \t]+)?def[ \t]+\w+\s*\([^)]*\)|class[ \t]+\w+(?:\([^)]*\))?)[ \t]*(?:->[^\n:]+)?[ \t]*:|from[ \t]+[\w.]+[ \t]+import[ \t]+\w+|(?:print|range)\([^\n]*\)[ \t]*$)',
        'Go' => '^(?:package[ \t]+\w+[ \t]*(?:\n|$)|func[ \t]+(?:\([^)]*\)[ \t]*)?\w+[ \t]*\()',
        'Java' => '^(?:import[ \t]+java\.[\w.*]+[ \t]*;|(?:public[ \t]+)?(?:final[ \t]+)?class[ \t]+\w+[^{\n]*\{|public[ \t]+static[ \t]+void[ \t]+main[ \t]*\()',
        'C++' => '^(?:#include[ \t]*<(?:iostream|string|vector|map|memory|algorithm)>|using[ \t]+namespace[ \t]+std[ \t]*;|std::\w+)',
        'C' => '^(?:#include[ \t]*[<"][\w./-]+\.h[>"]|int[ \t]+main[ \t]*\()',
        'SQL' => '^(?:select[ \t]+[^\n;]+[ \t]+from[ \t]+[\w"\x60\[]|(?:insert[ \t]+into|create[ \t]+table|delete[ \t]+from)[ \t]+\w+|update[ \t]+\w+[ \t]+set[ \t]+\w+)',
        'Shell' => '^(?:#![^\n]*\b(?:ba|z|da|k)?sh\b|\$[ \t]+[A-Za-z][\w-]*[ \t]+|export[ \t]+[A-Za-z_]\w*=|(?:echo|printf)[ \t]+["\x27$]' .
            '|(?:sudo[ \t]+)?(?:ba|z|da|k)?sh[ \t]+[-./$"\x27<>]|(?:sudo[ \t]+)?(?:cat|tee)[ \t]+[^\n]*<<-?[ \t]*["\x27]?[A-Za-z_]' .
            '|(?:sudo[ \t]+)?(?:kubectl|helm|docker|curl|wget|npm|pnpm|yarn|git|make)[ \t]+(?:--?[\w-]+|get|apply|install|run|build|exec|logs|status|clone|push|pull|compose|version|https?://)\b)',
        'Apache' => '^(?:#[ \t]*BEGIN[ \t]+WordPress[ \t]*\r?\n[ \t\r\n]*)?RewriteEngine[ \t]+(?:On|Off)[ \t]*\r?\n[ \t\r\n]*Rewrite(?:Base|Rule|Cond)[ \t]+',
        'YAML' => '^(?:---[ \t]*\n[ \t]*)?(?:apiVersion|kind|services|version|metadata|spec|steps|jobs|receivers|processors|exporters)[ \t]*:[^\n]*\n[ \t]*(?:[A-Za-z_][\w.-]*[ \t]*:|-[ \t])',
        'CSS' => '^(?:[.#][\w-]+|:root|@media[ \t]+[^{\n]+)[^{\n]*\{[ \t\r\n]*[\w-]+[ \t]*:',
    );
}

function fct_code_language($source, $hint = '') {
    $aliases = array(
        'js' => 'JavaScript', 'jsx' => 'JavaScript', 'ts' => 'TypeScript', 'tsx' => 'TypeScript',
        'py' => 'Python', 'golang' => 'Go', 'sh' => 'Shell', 'bash' => 'Shell', 'zsh' => 'Shell',
        'yml' => 'YAML', 'cpp' => 'C++', 'cxx' => 'C++', 'htm' => 'HTML',
        'apacheconf' => 'Apache', 'htaccess' => 'Apache',
        'txt' => 'Code', 'text' => 'Code', 'plaintext' => 'Code',
    );
    $patterns = fct_code_patterns();
    foreach (array_merge(array_keys($patterns), array('JSON')) as $language) {
        $aliases[strtolower($language)] = $language;
    }
    if ($hint !== '' && isset($aliases[strtolower($hint)])) return $aliases[strtolower($hint)];

    $code = trim($source);
    if ($code === '') return '';
    if ($code[0] === '{' || $code[0] === '[') {
        json_decode($code);
        if (json_last_error() === JSON_ERROR_NONE) return 'JSON';
    }
    foreach ($patterns as $language => $pattern) {
        if (preg_match('~' . $pattern . '~i', $code)) return $language;
    }
    return '';
}

function fct_comment_code_block($source, $language) {
    // Double-encode entities so a literal &lt; or &amp; also round-trips.
    return '<pre data-fct-language="' . esc_attr($language ?: 'Code') . '"><code>' .
        htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>';
}

function fct_format_comment_code($content) {
    if (!is_string($content)) return $content;
    $source = str_replace(array("\r\n", "\r"), "\n", wp_unslash($content));
    if (strlen($source) > 65535) return $content;

    if (strpos($source, '```') !== false) {
        $formatted = preg_replace_callback(
            '~^[ \t]{0,3}(\x60{3,})[ \t]*([a-zA-Z0-9_+.-]{0,32})[ \t]*\n([\s\S]*?)\n[ \t]{0,3}\1\x60*[ \t]*$~m',
            static function ($match) {
                if (trim($match[3]) === '') return $match[0];
                return fct_comment_code_block($match[3], fct_code_language($match[3], $match[2]));
            },
            $source
        );
        if (is_string($formatted) && $formatted !== $source) return wp_slash($formatted);
    }

    $language = fct_code_language($source);
    return $language ? wp_slash(fct_comment_code_block($source, $language)) : $content;
}
// Escape source before WordPress' comment HTML filter can remove angle brackets.
add_filter('pre_comment_content', 'fct_format_comment_code', 5);

function fct_comment_code_tags($tags, $context) {
    if ($context === 'pre_comment_content') {
        $tags['pre'] = $tags['pre'] ?? array();
        $names = array_merge(array_keys(fct_code_patterns()), array('JSON', 'Code'));
        $tags['pre']['data-fct-language'] = array('values' => array_map('strtolower', $names));
        $tags['code'] = $tags['code'] ?? array();
    }
    return $tags;
}
add_filter('wp_kses_allowed_html', 'fct_comment_code_tags', 10, 2);

function fct_legacy_comment_code($content) {
    if (strlen($content) > 65535 || strpos($content, '<pre') !== false) return '';
    if (stripos($content, 'RewriteEngine') === false && strpos($content, '<<') === false && strpos($content, '&lt;&lt;') === false) return '';

    $source = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $source = str_replace(array("\r\n", "\r"), "\n", $source);
    $language = fct_code_language($source);
    if ($language === 'Apache') return fct_comment_code_block($source, $language);

    // A matched heredoc delimiter is a strong signal that an old plain comment is shell code.
    if ($language !== 'Shell' ||
        !preg_match('~\A[ \t\n]*[^\n]*?<<-?[ \t]*(["\x27]?)([A-Za-z_]\w*)\1[ \t]*\n~', $source, $marker) ||
        !preg_match('~^\t*' . preg_quote($marker[2], '~') . '[ \t]*$~m', $source)) return '';

    return fct_comment_code_block($source, $language);
}

function fct_render_comment_code($content, $comment = null) {
    if (is_admin() || is_feed()) return $content;
    $source = $comment->comment_content ?? $content;
    $legacy = fct_legacy_comment_code($source);
    if ($legacy !== '') $source = $content = $legacy;
    if (strpos($content, '<pre data-fct-language=') === false) return $content;

    $pattern = '~<pre data-fct-language="([a-zA-Z0-9+]+)"><code>([^<]*)</code></pre>~';
    preg_match_all($pattern, $source, $stored, PREG_SET_ORDER);
    $index = 0;
    $label = esc_attr__('复制代码', 'crolord-comment-tools');
    $icons = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' .
        '<path class="fct-copy-glyph" d="M8 16H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2"/><rect class="fct-copy-glyph" x="8" y="8" width="12" height="12" rx="2"/><path class="fct-copy-check" d="m5 12 4 4L19 6"/></svg>';
    return preg_replace_callback($pattern, static function ($block) use (&$index, $stored, $label, $icons) {
        $original = $stored[$index++] ?? null;
        $code = $block[2];
        // Keep source spelling even if WordPress corrected a product name while formatting.
        if ($original && capital_P_dangit($original[0]) === $block[0]) $code = $original[2];

        return '<div class="fct-comment-code"><div class="fct-code-toolbar"><span class="fct-code-language">' . esc_html($block[1]) . '</span>' .
            '<span class="fct-code-status" role="status"></span>' .
            '<button class="fct-code-copy" type="button" aria-label="' . $label . '" title="' . $label . '">' . $icons . '</button></div>' .
            '<pre data-fct-language="' . esc_attr($block[1]) . '"><code tabindex="0">' . $code . '</code></pre></div>';
    }, $content);
}
add_filter('comment_text', 'fct_render_comment_code', 40, 2);
