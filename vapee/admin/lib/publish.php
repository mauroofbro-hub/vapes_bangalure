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

    $stamp = gmdate('Ymd-His');
    $backupDir = VH_ADMIN_DIR . '/backups/' . $stamp;
    $report = [];
    foreach (vh_manifest()['all_files'] as $file) {
        $path = VH_SITE_ROOT . '/' . basename($file);
        if (!is_file($path)) continue;
        $html = (string)file_get_contents($path);
        [$new, $applied] = vh_apply_values($html, $values);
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
