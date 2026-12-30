<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — Publish: write saved changes into the live page files
   ------------------------------------------------------------------------- */
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
require_once __DIR__ . '/html.php';

function vh_publish(string $user): array {
    $db = vh_pdo();
    $fields = vh_fields();
    $values = [];
    $resetKeys = [];
    foreach (vh_saved() as $key => $s) {
        if (!isset($fields[$key])) continue;
        if ($s['is_reset']) { $values[$key] = $fields[$key]['default']; $resetKeys[] = $key; }
        else { $values[$key] = $s['value']; }
    }
    if (!empty($values['global.topbar.email']) && is_string($values['global.topbar.email'])) {
        $values['global.topbar.email.href'] = 'mailto:' . $values['global.topbar.email'];
    }

    $stamp = gmdate('Ymd-His');
    $backupDir = VH_ADMIN_DIR . '/backups/' . $stamp;
    $seoAll = vh_seo_all();
    $report = [];
    foreach (vh_manifest()['all_files'] as $file) {
        $path = VH_SITE_ROOT . '/' . basename($file);
        if (!is_file($path)) continue;
        $html = (string)file_get_contents($path);
        [$new, $applied] = vh_apply_values($html, $values);
        $pageId = pathinfo(basename($file), PATHINFO_FILENAME);
        if (isset($seoAll[$pageId])) {
            $new = vh_apply_seo($new, $seoAll[$pageId]);
        }
        if ($new === $html) { $report[] = ['file' => $file, 'changed' => false, 'fields' => $applied]; continue; }
        if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
        @copy($path, $backupDir . '/' . basename($file));
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $new, LOCK_EX) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Could not write ' . basename($file) . ' — check that PHP can write to the website folder.');
        }
        $report[] = ['file' => $file, 'changed' => true, 'fields' => $applied];
    }

    // bookkeeping: resets are done, everything else is now live
    if ($resetKeys) {
        $in = implode(',', array_fill(0, count($resetKeys), '?'));
        $db->prepare("DELETE FROM cms_content WHERE content_key IN ($in)")->execute($resetKeys);
    }
    $db->prepare('UPDATE cms_content SET published_at = ?')->execute([vh_now()]);

    // products + blog articles → js/products-data.js and js/blog-data.js
    if (is_dir($backupDir) || vh_store_pending()) {
        foreach (['products-data.js', 'blog-data.js'] as $jsf) {
            if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
            @copy(VH_SITE_ROOT . '/js/' . $jsf, $backupDir . '/' . $jsf);
        }
    }
    foreach (vh_publish_store() as $f) $report[] = ['file' => $f, 'changed' => true, 'fields' => 0];

    // keep only the 5 most recent backups
    $dirs = glob(VH_ADMIN_DIR . '/backups/*', GLOB_ONLYDIR) ?: [];
    rsort($dirs);
    foreach (array_slice($dirs, 5) as $old) { array_map('unlink', glob($old . '/*') ?: []); @rmdir($old); }

    return $report;
}

/** Restore the pages from the most recent backup (undo the last publish). */
function vh_restore_last_backup(): ?string {
    $dirs = glob(VH_ADMIN_DIR . '/backups/*', GLOB_ONLYDIR) ?: [];
    if (!$dirs) return null;
    rsort($dirs);
    $dir = $dirs[0];
    foreach (glob($dir . '/*.html') ?: [] as $f) {
        copy($f, VH_SITE_ROOT . '/' . basename($f));
    }
    foreach (glob($dir . '/*.js') ?: [] as $f) {
        copy($f, VH_SITE_ROOT . '/js/' . basename($f));
    }
    array_map('unlink', glob($dir . '/*') ?: []);
    @rmdir($dir);
    return basename($dir);
}

function vh_generate_robots_txt(string $custom = ''): string {
    $txt = trim($custom);
    if ($txt === '') {
        $txt = "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\nDisallow: /checkout\nDisallow: /account\n\nSitemap: /sitemap.xml\n";
    }
    vh_atomic_write(VH_SITE_ROOT . '/robots.txt', $txt . "\n");
    return $txt;
}

function vh_generate_sitemap_xml(string $baseUrl = ''): array {
    $base = rtrim($baseUrl, '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host;
    }
    $urls = [
        ['loc' => $base . '/', 'prio' => '1.0'],
        ['loc' => $base . '/collections', 'prio' => '0.9'],
        ['loc' => $base . '/deals', 'prio' => '0.9'],
        ['loc' => $base . '/blog', 'prio' => '0.8'],
        ['loc' => $base . '/about', 'prio' => '0.6'],
        ['loc' => $base . '/contact', 'prio' => '0.6'],
        ['loc' => $base . '/privacy-policy', 'prio' => '0.3'],
        ['loc' => $base . '/terms', 'prio' => '0.3'],
    ];
    foreach (vh_catalog_products_from_db() as $p) {
        $urls[] = ['loc' => $base . '/products/' . rawurlencode((string)$p['id']), 'prio' => '0.8'];
    }
    foreach (vh_posts() as $bp) {
        if (($bp['status'] ?? '') === 'published') {
            $urls[] = ['loc' => $base . '/blog/' . rawurlencode((string)$bp['slug']), 'prio' => '0.7'];
        }
    }
    $today = gmdate('Y-m-d');
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($urls as $u) {
        $xml .= "  <url><loc>" . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . "</loc><lastmod>$today</lastmod><priority>{$u['prio']}</priority></url>\n";
    }
    $xml .= "</urlset>\n";
    vh_atomic_write(VH_SITE_ROOT . '/sitemap.xml', $xml);
    return ['count' => count($urls), 'file' => 'sitemap.xml'];
}

function vh_scan_broken_links(): array {
    $broken = [];
    $pages = ['index.html', 'collections.html', 'deals.html', 'about.html', 'contact.html', 'blog.html', 'privacy-policy.html', 'terms.html'];
    $validRoutes = ['/', '/collections', '/deals', '/offers', '/blog', '/blogs', '/about', '/about-us', '/contact', '/contact-us', '/privacy-policy', '/terms', '/checkout', '/account'];
    foreach ($pages as $file) {
        $path = VH_SITE_ROOT . '/' . $file;
        if (!is_file($path)) continue;
        $html = (string)file_get_contents($path);
        if (preg_match_all('/(?<![-\w])(?:href|src)\s*=\s*"([^"]+)"/i', $html, $ms)) {
            foreach (array_unique($ms[1]) as $url) {
                if ($url === '' || $url[0] === '#' || preg_match('#^(https?://|mailto:|tel:|data:|javascript:)#i', $url)) continue;
                $clean = strtok($url, '?#');
                if ($clean === '' || str_starts_with($clean, '/products/') || str_starts_with($clean, '/blog/')) continue;
                if (in_array($clean, $validRoutes, true)) continue;
                $rel = ltrim($clean, '/');
                if (!is_file(VH_SITE_ROOT . '/' . $rel) && !is_file(VH_SITE_ROOT . '/' . $rel . '.html')) {
                    $broken[] = ['page' => $file, 'url' => $url];
                }
            }
        }
    }
    return $broken;
}

function vh_create_db_backup(): array {
    $dir = VH_ADMIN_DIR . '/backups/db';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException('Cannot create DB backup directory.');
    }
    $stamp = gmdate('Ymd-His');
    if (vh_is_sqlite()) {
        $src = (string)(vh_cfg()['db_path'] ?? '');
        if (!$src || !is_file($src)) throw new RuntimeException('SQLite database file not found.');
        $destName = "vapehouse-$stamp.sqlite";
        $dest = $dir . '/' . $destName;
        vh_pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE);');
        if (!copy($src, $dest)) throw new RuntimeException('Failed to copy SQLite backup.');
        return ['file' => $destName, 'size' => filesize($dest)];
    }
    // MySQL logical JSON snapshot
    $tables = ['products', 'blog_posts', 'categories', 'brands', 'faqs', 'seo_meta', 'settings', 'coupons', 'customers', 'orders', 'order_items', 'cms_content'];
    $dump = ['created_at' => vh_now(), 'driver' => 'mysql', 'tables' => []];
    $db = vh_pdo();
    foreach ($tables as $t) {
        try { $dump['tables'][$t] = $db->query("SELECT * FROM `$t`")->fetchAll(); } catch (Throwable $e) {}
    }
    $destName = "vapehouse-$stamp.json";
    vh_atomic_write($dir . '/' . $destName, json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return ['file' => $destName, 'size' => filesize($dir . '/' . $destName)];
}

function vh_list_db_backups(): array {
    $dir = VH_ADMIN_DIR . '/backups/db';
    if (!is_dir($dir)) return [];
    $files = glob($dir . '/*.{sqlite,json}', GLOB_BRACE) ?: [];
    rsort($files);
    return array_map(fn($f) => ['name' => basename($f), 'size' => filesize($f), 'mtime' => gmdate('Y-m-d H:i', filemtime($f))], $files);
}

function vh_restore_db_backup(string $filename): string {
    $safe = basename($filename);
    $src = VH_ADMIN_DIR . '/backups/db/' . $safe;
    if (!is_file($src)) throw new RuntimeException('Backup file not found.');
    if (vh_is_sqlite() && str_ends_with($safe, '.sqlite')) {
        $dest = (string)(vh_cfg()['db_path'] ?? '');
        if (!$dest) throw new RuntimeException('SQLite path not configured.');
        if (!copy($src, $dest)) throw new RuntimeException('Could not restore SQLite file.');
        return $safe;
    }
    throw new RuntimeException('Automatic restore is supported for SQLite snapshots; import JSON/SQL manually for MySQL.');
}
