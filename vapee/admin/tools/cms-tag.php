<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — tagging tool (run from the command line, NOT the web)

     php admin/tools/cms-tag.php

   Marks every editable text, link and image on the site pages with a
   data-cms key and writes admin/manifest.json (the list of fields the
   admin dashboard shows). Safe to re-run: existing keys are kept and only
   new items get new keys — run it again after adding new sections.
   ------------------------------------------------------------------------- */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/html.php';

$ROOT = realpath(__DIR__ . '/../..');
$PAGES = [
    'index'       => 'Home',
    'about'       => 'About',
    'collections' => 'Collections',
    'deals'       => 'Offers & Deals',
    'blog'        => 'Blog',
    'contact'     => 'Contact',
    'privacy-policy' => 'Privacy Policy',
    'terms'       => 'Terms & Conditions',
    'product'     => 'Product page',     // only the shared header/footer (product details come from product data)
    'blog-post'   => 'Blog article page', // only the shared header/footer (articles come from blog data)
    'checkout'    => 'Checkout',          // only the shared header/footer
    'account'     => 'My account',        // only the shared header/footer
];
$GLOBAL_ONLY = ['product', 'blog-post', 'checkout', 'account'];

const SKIP_TAGS   = ['script','style','svg','noscript','select','option','textarea','input','form','template','canvas','iframe','video','audio','head'];
const TEXT_TAGS   = ['h1','h2','h3','h4','h5','h6','p','span','a','button','li','label','strong','em','b','i','small','sup','figcaption','blockquote','div','td','th','dt','dd','time','summary'];

function slugify(string $s, int $max = 40): string {
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return substr($s, 0, $max) ?: 'item';
}
function has_letters(string $t): bool { return preg_match('/\p{L}/u', $t) === 1; }
function short(string $t, int $n = 60): string { $t = preg_replace('/\s+/', ' ', $t); return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t; }
function nice_label(string $comment): string {
    $c = trim(preg_replace('/[=\-]{3,}/', ' ', $comment));
    $c = preg_replace('/\s+/', ' ', $c);
    $c = preg_replace('/^\d+[\.\)]\s*/', '', $c);
    $c = preg_replace('/\([^)]*\)/', ' ', $c);      // drop "(…)" notes
    $c = preg_replace('/\(.*$/', '', $c);           // and an unclosed "(… "
    $c = str_replace(['"', '“', '”'], '', $c);
    $c = preg_replace('/\s*-\s*exact match.*$/i', '', $c);
    $c = preg_replace('/\bsection\b/i', '', $c);
    $c = trim(preg_replace('/\s+/', ' ', $c), " :-&");
    $c = ucwords(strtolower($c));
    return mb_substr($c, 0, 60) ?: 'Section';
}
function tag_label(string $tag, bool $isLink): string {
    $map = ['h1' => 'Main title', 'h2' => 'Heading', 'h3' => 'Sub-heading', 'h4' => 'Small heading', 'h5' => 'Small heading', 'h6' => 'Small heading',
            'p' => 'Paragraph', 'button' => 'Button text', 'li' => 'List item', 'label' => 'Form label', 'figcaption' => 'Caption', 'blockquote' => 'Quote'];
    if ($isLink) return 'Link text';
    return $map[$tag] ?? 'Text';
}

$manifest = ['generated' => date('c'), 'pages' => [], 'global' => []];
$globalSeen = [];

foreach ($PAGES as $page => $pageLabel) {
    $file = "$ROOT/$page.html";
    if (!is_file($file)) { fwrite(STDERR, "skip $page (missing)\n"); continue; }
    $html = file_get_contents($file);
    $tree = vh_parse($html);

    // find <body>
    $body = null;
    vh_walk($tree, function (array &$el) use (&$body) { if ($el['tag'] === 'body') { $body = $el; return false; } return true; });
    if (!$body) { fwrite(STDERR, "no body in $page\n"); continue; }

    // existing keys (so re-runs keep them stable)
    $existing = [];
    preg_match_all('/data-cms="([^"]+)"/', $html, $mm);
    foreach ($mm[1] as $k) $existing[$k] = true;
    $counters = [];
    foreach (array_keys($existing) as $k) {
        if (preg_match('/^(.*)\.(\d+)$/', $k, $p)) $counters[$p[1]] = max($counters[$p[1]] ?? 0, (int)$p[2]);
    }
    $nextKey = function (string $prefix) use (&$counters, &$existing) {
        do { $counters[$prefix] = ($counters[$prefix] ?? 0) + 1; $k = "$prefix." . $counters[$prefix]; } while (isset($existing[$k]));
        $existing[$k] = true;
        return $k;
    };

    // ---- split body into regions: top bar, header, content sections, footer ----
    $regions = [];
    $lastComment = '';
    $seenHeader = false;
    $sectionNo = 0;
    foreach ($body['children'] as $child) {
        if ($child['type'] === 'comment') { $lastComment = $child['text']; continue; }
        if ($child['type'] !== 'el') continue;
        $cls = $child['attrs']['class'] ?? '';
        $tag = $child['tag'];
        if (in_array($tag, ['script', 'style', 'noscript', 'aside'], true)) { $lastComment = ''; continue; }
        if (preg_match('/\bhidden\b/', $cls) && $tag === 'div') { $lastComment = ''; continue; } // modals / drawers
        if (($child['attrs']['id'] ?? '') === 'read-progress' || str_contains($cls, 'read-progress-track')) { continue; }

        if ($tag === 'header') { $regions[] = ['node' => $child, 'global' => 'header', 'label' => 'Header (all pages)']; $seenHeader = true; }
        elseif ($tag === 'footer') { $regions[] = ['node' => $child, 'global' => 'footer', 'label' => 'Footer (all pages)']; }
        elseif (!$seenHeader && $tag === 'div') { $regions[] = ['node' => $child, 'global' => 'topbar', 'label' => 'Top announcement bar (all pages)']; }
        elseif (!in_array($page, $GLOBAL_ONLY, true)) {
            // a <main> that wraps several <section>s → treat each as its own section
            $inner = [];
            if ($tag === 'main') {
                $lc = '';
                foreach ($child['children'] as $g) {
                    if ($g['type'] === 'comment') { $lc = $g['text']; continue; }
                    if ($g['type'] === 'el' && $g['tag'] === 'section') { $inner[] = [$g, $lc]; $lc = ''; }
                }
            }
            if ($inner) {
                foreach ($inner as [$g, $lc]) {
                    $sectionNo++;
                    $id = $g['attrs']['id'] ?? '';
                    $label = $lc ? nice_label($lc) : ($id ? ucwords(str_replace('-', ' ', $id)) : "Section $sectionNo");
                    $regions[] = ['node' => $g, 'global' => null, 'label' => $label, 'slug' => $id ?: 's' . $sectionNo];
                }
            } else {
                $sectionNo++;
                $id = $child['attrs']['id'] ?? '';
                $label = $lastComment ? nice_label($lastComment) : ($id ? ucwords(str_replace('-', ' ', $id)) : "Section $sectionNo");
                if ($tag === 'main' && $sectionNo === 1 && !$lastComment) $label = 'Hero';
                $regions[] = ['node' => $child, 'global' => null, 'label' => $label, 'slug' => $id ?: 's' . $sectionNo];
            }
        }
        $lastComment = '';
    }

    $edits = [];
    $pageSections = [];

    foreach ($regions as $ri => $region) {
        $isGlobal = $region['global'] !== null;
        $prefix = $isGlobal ? 'global.' . $region['global'] : $page . '.' . slugify($region['slug'], 30);
        $fields = [];
        $localDup = [];

        $makeGlobalKey = function (string $base) use ($prefix, &$localDup) {
            $k = $prefix . '.' . slugify($base, 36);
            $localDup[$k] = ($localDup[$k] ?? 0) + 1;
            return $localDup[$k] > 1 ? $k . '-' . $localDup[$k] : $k;
        };

        $visit = function (array $el, bool $inLink) use (&$visit, $html, &$edits, &$fields, $isGlobal, $nextKey, $makeGlobalKey, $prefix) {
            $tag = $el['tag'];
            $a = $el['attrs'];
            if (in_array($tag, SKIP_TAGS, true)) return;
            if (isset($a['aria-hidden']) && $a['aria-hidden'] === 'true') return;

            // images
            if ($tag === 'img') {
                $src = $a['src'] ?? '';
                if ($src === '' || str_starts_with($src, 'data:')) return;
                $key = $a['data-cms'] ?? ($isGlobal ? $makeGlobalKey('img-' . pathinfo(parse_url($src, PHP_URL_PATH) ?? '', PATHINFO_FILENAME)) : $nextKey($prefix));
                if (!isset($a['data-cms'])) $edits[] = [$el['oe'], $el['oe'], '', $el['os'], $key];
                $fields[] = ['key' => $key, 'type' => 'image', 'label' => 'Image' . (!empty($a['alt']) ? ' · ' . short($a['alt'], 40) : ''), 'default' => ['src' => $src, 'alt' => $a['alt'] ?? '']];
                return;
            }

            $isLink = $tag === 'a';
            // link target (href) as its own field
            if ($isLink && !empty($a['href']) && !preg_match('/^(#|javascript:|tel:|mailto:)/i', $a['href'])) {
                $hrefKey = $a['data-cms-href'] ?? null;
                $linkText = vh_text($html, $el['oe'], $el['cs']);
                if (!$hrefKey) {
                    $hrefKey = $isGlobal ? $makeGlobalKey('link-' . ($linkText ?: 'link')) : $nextKey($prefix);
                    $hrefKey .= '.href';
                    $edits[] = [$el['oe'], $el['oe'], '', $el['os'], $hrefKey, 'href'];
                }
                $shown = $linkText ?: (string)($a['title'] ?? $a['aria-label'] ?? '');
                $fields[] = ['key' => $hrefKey, 'type' => 'url', 'label' => 'Link address' . ($shown ? ' · ' . short($shown, 40) : ''), 'default' => $a['href']];
            }

            // does this element hold text directly?
            $textKids = []; $elKids = [];
            foreach ($el['children'] as $c) {
                if ($c['type'] === 'text' && trim(substr($html, $c['s'], $c['e'] - $c['s'])) !== '') $textKids[] = $c;
                elseif ($c['type'] === 'el') $elKids[] = $c;
            }
            $onlyBr = !array_filter($elKids, fn($k) => $k['tag'] !== 'br');

            if ($textKids && $onlyBr && in_array($tag, TEXT_TAGS, true)) {
                $text = vh_text($html, $el['oe'], $el['cs']);
                if (!has_letters($text)) return;
                if (isset($a['id']) && !isset($a['data-cms'])) return; // JS-driven text
                $key = $a['data-cms'] ?? ($isGlobal ? $makeGlobalKey($tag . '-' . $text) : $nextKey($prefix));
                if (!isset($a['data-cms'])) $edits[] = [$el['oe'], $el['oe'], '', $el['os'], $key];
                $fields[] = ['key' => $key, 'type' => 'text', 'label' => tag_label($tag, $inLink || $isLink), 'tag' => $tag, 'multiline' => str_contains($text, "\n") || mb_strlen($text) > 90, 'default' => $text];
                return;
            }

            // mixed content: wrap loose text pieces in their own <span data-cms>
            if ($textKids && !isset($a['id'])) {
                foreach ($textKids as $t) {
                    $raw = substr($html, $t['s'], $t['e'] - $t['s']);
                    $text = vh_text($html, $t['s'], $t['e']);
                    if (!has_letters($text)) continue;
                    $key = $isGlobal ? $makeGlobalKey('txt-' . $text) : $nextKey($prefix);
                    preg_match('/^(\s*)(.*?)(\s*)$/s', $raw, $ws);
                    $edits[] = [$t['s'], $t['e'], $ws[1] . '<span data-cms="' . $key . '">' . $ws[2] . '</span>' . $ws[3]];
                    $fields[] = ['key' => $key, 'type' => 'text', 'label' => tag_label($tag, $inLink || $isLink), 'tag' => 'span', 'multiline' => mb_strlen($text) > 90, 'default' => $text];
                }
            }
            foreach ($elKids as $k) $visit($k, $inLink || $isLink);
        };

        foreach ($region['node']['children'] as $c) { if ($c['type'] === 'el') $visit($c, false); }

        if (!$fields) continue;
        if ($isGlobal) {
            // global regions are defined once (from the first page that has them)
            if (!isset($globalSeen[$region['global']])) {
                $globalSeen[$region['global']] = true;
                $manifest['global'][] = ['id' => $region['global'], 'label' => $region['label'], 'fields' => $fields];
            } else {
                // merge in any field this page has that the first page didn't
                foreach ($manifest['global'] as &$g) {
                    if ($g['id'] !== $region['global']) continue;
                    $have = array_column($g['fields'], 'key');
                    foreach ($fields as $f) if (!in_array($f['key'], $have, true)) $g['fields'][] = $f;
                }
                unset($g);
            }
        } else {
            $pageSections[] = ['id' => $prefix, 'label' => $region['label'], 'fields' => $fields];
        }
    }

    // ---- write data-cms attributes into the page ----
    $splices = [];
    foreach ($edits as $ed) {
        if (count($ed) === 3) { $splices[] = $ed; continue; }              // wrapped text
        [$at, , , $os, $key] = $ed;
        $attr = ($ed[5] ?? '') === 'href' ? 'data-cms-href' : 'data-cms';
        // insert just before the closing ">" (or "/>") of the opening tag
        $open = substr($html, $os, $at - $os);
        $pos = $os + (preg_match('/\s*\/?>$/', $open, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($open) - 1);
        $splices[] = [$pos, $pos, ' ' . $attr . '="' . $key . '"'];
    }
    // merge several inserts at the same position
    $byPos = [];
    foreach ($splices as $sp) {
        if ($sp[0] === $sp[1]) { $byPos[$sp[0]] = ($byPos[$sp[0]] ?? '') . $sp[2]; }
    }
    $final = array_values(array_filter($splices, fn($sp) => $sp[0] !== $sp[1]));
    foreach ($byPos as $p => $txt) $final[] = [$p, $p, $txt];
    $newHtml = vh_splice($html, $final);
    if ($newHtml !== $html) file_put_contents($file, $newHtml);

    if (!in_array($page, $GLOBAL_ONLY, true)) {
        $manifest['pages'][] = ['id' => $page, 'label' => $pageLabel, 'file' => "$page.html", 'url' => $page === 'index' ? '/' : '/' . $page, 'sections' => $pageSections];
    }
    $count = array_sum(array_map(fn($s) => count($s['fields']), $pageSections));
    echo str_pad($page, 12) . " sections: " . count($pageSections) . "  fields: $count  (inserted " . count($final) . " tags)\n";
}
$manifest['all_files'] = array_map(fn($p) => "$p.html", array_keys($PAGES));
file_put_contents(__DIR__ . '/../manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$g = array_sum(array_map(fn($s) => count($s['fields']), $manifest['global']));
echo "global       regions: " . count($manifest['global']) . "  fields: $g\n";
echo "manifest written: admin/manifest.json\n";
