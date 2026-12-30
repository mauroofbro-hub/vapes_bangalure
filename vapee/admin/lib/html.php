<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — tiny, lossless HTML scanner.
   Finds elements and their exact character positions so we can change
   one piece of a page (a heading, an image) without re-writing the rest
   of the file. Used by the tagging tool and by "Publish".
   ------------------------------------------------------------------------- */
declare(strict_types=1);

const VH_VOID = ['area','base','br','col','embed','hr','img','input','link','meta','source','track','wbr'];
const VH_RAW  = ['script','style','textarea','title'];

/**
 * Parse HTML into a node tree with offsets.
 * Element: ['type'=>'el','tag','attrs'=>[name=>value],'os','oe','cs','ce','children'=>[], 'parent'=>ref]
 *   os/oe = start/end of the opening tag, cs/ce = start/end of the closing tag (or oe for void)
 * Text:    ['type'=>'text','s','e']
 * Comment: ['type'=>'comment','s','e','text']
 */
function vh_parse(string $html): array {
    $root = ['type' => 'el', 'tag' => '#root', 'attrs' => [], 'os' => 0, 'oe' => 0, 'cs' => strlen($html), 'ce' => strlen($html), 'children' => []];
    $stack = [&$root];
    $len = strlen($html);
    $i = 0;
    while ($i < $len) {
        $lt = strpos($html, '<', $i);
        if ($lt === false) { $lt = $len; }
        if ($lt > $i) {
            $top = &$stack[count($stack) - 1];
            $top['children'][] = ['type' => 'text', 's' => $i, 'e' => $lt];
            unset($top);
        }
        if ($lt >= $len) break;

        // comment
        if (substr_compare($html, '<!--', $lt, 4) === 0) {
            $end = strpos($html, '-->', $lt + 4);
            $end = $end === false ? $len : $end + 3;
            $top = &$stack[count($stack) - 1];
            $top['children'][] = ['type' => 'comment', 's' => $lt, 'e' => $end, 'text' => substr($html, $lt + 4, max(0, $end - $lt - 7))];
            unset($top);
            $i = $end;
            continue;
        }
        // doctype / processing
        if (isset($html[$lt + 1]) && ($html[$lt + 1] === '!' || $html[$lt + 1] === '?')) {
            $end = strpos($html, '>', $lt);
            $i = $end === false ? $len : $end + 1;
            continue;
        }
        // closing tag
        if (isset($html[$lt + 1]) && $html[$lt + 1] === '/') {
            $end = strpos($html, '>', $lt);
            $end = $end === false ? $len : $end + 1;
            $name = strtolower(trim(substr($html, $lt + 2, $end - $lt - 3)));
            // pop to the matching element (tolerant of unclosed tags)
            for ($k = count($stack) - 1; $k > 0; $k--) {
                if ($stack[$k]['tag'] === $name) {
                    for ($m = count($stack) - 1; $m >= $k; $m--) {
                        if ($m === $k) { $stack[$m]['cs'] = $lt; $stack[$m]['ce'] = $end; }
                        else { $stack[$m]['cs'] = $lt; $stack[$m]['ce'] = $lt; }
                        array_pop($stack);
                    }
                    break;
                }
            }
            $i = $end;
            continue;
        }
        // opening tag
        if (!isset($html[$lt + 1]) || !preg_match('/[A-Za-z]/', $html[$lt + 1])) {
            // stray '<' is text
            $top = &$stack[count($stack) - 1];
            $top['children'][] = ['type' => 'text', 's' => $lt, 'e' => $lt + 1];
            unset($top);
            $i = $lt + 1;
            continue;
        }
        $end = vh_tag_end($html, $lt);
        $raw = substr($html, $lt + 1, $end - $lt - 2);
        preg_match('/^([A-Za-z][A-Za-z0-9:-]*)/', $raw, $mm);
        $name = strtolower($mm[1]);
        $attrs = vh_parse_attrs(substr($raw, strlen($mm[1])));
        $selfClose = substr(rtrim($raw), -1) === '/';
        $el = ['type' => 'el', 'tag' => $name, 'attrs' => $attrs, 'os' => $lt, 'oe' => $end, 'cs' => $end, 'ce' => $end, 'children' => []];

        $top = &$stack[count($stack) - 1];
        $top['children'][] = $el;
        $idx = count($top['children']) - 1;

        if (in_array($name, VH_VOID, true) || $selfClose) {
            unset($top);
            $i = $end;
            continue;
        }
        if (in_array($name, VH_RAW, true)) {
            $close = stripos($html, '</' . $name, $end);
            $close = $close === false ? $len : $close;
            $closeEnd = strpos($html, '>', $close);
            $closeEnd = $closeEnd === false ? $len : $closeEnd + 1;
            $top['children'][$idx]['children'][] = ['type' => 'text', 's' => $end, 'e' => $close];
            $top['children'][$idx]['cs'] = $close;
            $top['children'][$idx]['ce'] = $closeEnd;
            unset($top);
            $i = $closeEnd;
            continue;
        }
        $stack[] = &$top['children'][$idx];
        unset($top);
        $i = $end;
    }
    // anything still open closes at EOF
    for ($m = count($stack) - 1; $m > 0; $m--) { $stack[$m]['cs'] = $len; $stack[$m]['ce'] = $len; }
    return $root;
}

/** End offset (exclusive) of a start tag beginning at $lt, honouring quoted attributes. */
function vh_tag_end(string $html, int $lt): int {
    $len = strlen($html);
    $q = '';
    for ($i = $lt + 1; $i < $len; $i++) {
        $c = $html[$i];
        if ($q !== '') { if ($c === $q) $q = ''; continue; }
        if ($c === '"' || $c === "'") { $q = $c; continue; }
        if ($c === '>') return $i + 1;
    }
    return $len;
}

function vh_parse_attrs(string $s): array {
    $out = [];
    preg_match_all('/([^\s=\/"\'>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $s, $m, PREG_SET_ORDER);
    foreach ($m as $a) {
        $name = strtolower($a[1]);
        $val = $a[2] ?? '';
        if (($a[3] ?? '') !== '') $val = $a[3];
        if (($a[4] ?? '') !== '') $val = $a[4];
        $out[$name] = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return $out;
}

/** Visible text of a node range (tags stripped, <br> → newline, entities decoded, whitespace squashed). */
function vh_text(string $html, int $s, int $e): string {
    $frag = substr($html, $s, $e - $s);
    $frag = preg_replace('/<br\s*\/?>/i', "\n", $frag);
    $frag = strip_tags($frag);
    $frag = html_entity_decode($frag, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = array_map(fn($l) => trim(preg_replace('/[ \t\r\f\v]+/u', ' ', $l)), explode("\n", $frag));
    return trim(implode("\n", array_filter($lines, fn($l) => $l !== '')));
}

/** Escape plain text for HTML; newlines become <br>. */
function vh_text_to_html(string $t): string {
    $t = str_replace(["\r\n", "\r"], "\n", trim($t));
    return implode('<br>', array_map(fn($l) => htmlspecialchars($l, ENT_QUOTES | ENT_HTML5, 'UTF-8'), explode("\n", $t)));
}

/** Set (or add) one attribute inside an opening tag string. */
function vh_set_attr(string $openTag, string $name, string $value): string {
    $v = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $re = '/(\s' . preg_quote($name, '/') . '\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/i';
    if (preg_match($re, $openTag)) {
        return preg_replace_callback($re, fn($m) => $m[1] . '"' . $v . '"', $openTag, 1);
    }
    return preg_replace('/\s*(\/?>)$/', ' ' . $name . '="' . $v . '"$1', $openTag, 1);
}

/** Depth-first walk over element nodes. Callback gets (&$node, $parents). Return false to skip children. */
function vh_walk(array &$node, callable $fn, array $parents = []): void {
    foreach ($node['children'] as &$child) {
        if ($child['type'] !== 'el') continue;
        if ($fn($child, $parents) === false) continue;
        vh_walk($child, $fn, array_merge($parents, [$child]));
    }
}

/** Apply a list of replacements [start, end, newText] to a string (any order). */
function vh_splice(string $html, array $edits): string {
    usort($edits, fn($a, $b) => $b[0] <=> $a[0]);
    foreach ($edits as [$s, $e, $txt]) {
        $html = substr($html, 0, $s) . $txt . substr($html, $e);
    }
    return $html;
}

/* =========================================================================
   PUBLISH — write field values into a page.
   $values: key => value
     text  fields: plain text (newlines allowed)
     image fields: ['src' => ..., 'alt' => ...]
     url   fields: string (href)
   Only keys present in $values are touched; everything else is left as is.
   ========================================================================= */
function vh_apply_values(string $html, array $values): array {
    $tree = vh_parse($html);
    $edits = [];
    $applied = 0;
    vh_walk($tree, function (array &$el) use ($html, $values, &$edits, &$applied) {
        $a = $el['attrs'];
        if (isset($a['data-cms']) && array_key_exists($a['data-cms'], $values)) {
            $val = $values[$a['data-cms']];
            if ($el['tag'] === 'img' && is_array($val)) {
                $open = substr($html, $el['os'], $el['oe'] - $el['os']);
                if (!empty($val['src'])) $open = vh_set_attr($open, 'src', (string)$val['src']);
                if (isset($val['alt'])) $open = vh_set_attr($open, 'alt', (string)$val['alt']);
                $edits[] = [$el['os'], $el['oe'], $open];
                $applied++;
            } elseif (is_string($val) && $el['tag'] !== 'img') {
                $edits[] = [$el['oe'], $el['cs'], vh_text_to_html($val)];
                $applied++;
            }
        }
        if (isset($a['data-cms-href']) && array_key_exists($a['data-cms-href'], $values) && is_string($values[$a['data-cms-href']])) {
            // href lives in the opening tag; merge with a text edit on the same element if any
            $open = substr($html, $el['os'], $el['oe'] - $el['os']);
            foreach ($edits as $k => $ed) { if ($ed[0] === $el['os'] && $ed[1] === $el['oe']) { $open = $ed[2]; unset($edits[$k]); } }
            $edits[] = [$el['os'], $el['oe'], vh_set_attr($open, 'href', $values[$a['data-cms-href']])];
            $applied++;
        }
        return true;
    });
    return [vh_splice($html, array_values($edits)), $applied];
}

/** Non-destructively update or inject page-level <head> SEO tags on publish. */
function vh_apply_seo(string $html, ?array $seo): string {
    if (!$seo) return $html;
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $setOrInsertMeta = static function (string $doc, string $attr, string $name, string $content) use ($esc): string {
        if ($content === '') return $doc;
        $val = $esc($content);
        $re = '/<meta\b[^>]*\b' . preg_quote($attr, '/') . '\s*=\s*["\']' . preg_quote($name, '/') . '["\'][^>]*>/i';
        $tag = '<meta ' . $attr . '="' . $esc($name) . '" content="' . $val . '">';
        if (preg_match($re, $doc)) {
            return preg_replace_callback($re, static fn() => $tag, $doc, 1);
        }
        return preg_replace('#</head>#i', "  $tag\n</head>", $doc, 1);
    };

    $title = trim((string)($seo['meta_title'] ?? ''));
    if ($title !== '' && preg_match('#<title[^>]*>.*?</title>#is', $html)) {
        $html = preg_replace_callback('#(<title[^>]*>).*?(</title>)#is', static fn($m) => $m[1] . $esc($title) . $m[2], $html, 1);
    }
    $html = $setOrInsertMeta($html, 'name', 'description', trim((string)($seo['meta_description'] ?? '')));
    $html = $setOrInsertMeta($html, 'name', 'robots', trim((string)($seo['robots'] ?? '')));
    $html = $setOrInsertMeta($html, 'property', 'og:title', trim((string)($seo['og_title'] ?? '')));
    $html = $setOrInsertMeta($html, 'property', 'og:description', trim((string)($seo['og_description'] ?? '')));
    $html = $setOrInsertMeta($html, 'property', 'og:image', trim((string)($seo['og_image'] ?? '')));

    $canon = trim((string)($seo['canonical_url'] ?? ''));
    if ($canon !== '') {
        $tag = '<link rel="canonical" href="' . $esc($canon) . '">';
        $reCanon = '/<link\b[^>]*\brel\s*=\s*["\']canonical["\'][^>]*>/i';
        if (preg_match($reCanon, $html)) {
            $html = preg_replace_callback($reCanon, static fn() => $tag, $html, 1);
        } else {
            $html = preg_replace('#</head>#i', "  $tag\n</head>", $html, 1);
        }
    }
    return $html;
}
