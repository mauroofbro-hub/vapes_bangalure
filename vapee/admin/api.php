<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — admin actions (JSON). Login + CSRF token required.
   ------------------------------------------------------------------------- */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/publish.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(int $code, array $body): void { http_response_code($code); echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

vh_session();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false, 'error' => 'Method not allowed']);
if (!vh_user()) out(401, ['ok' => false, 'error' => 'Your session has ended. Please log in again.']);
if (!vh_csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null))) out(403, ['ok' => false, 'error' => 'Security check failed. Please reload the page.']);

$action = $_GET['action'] ?? '';
$user = vh_user();

try {
    $db = vh_pdo();
    $fields = vh_fields();

    switch ($action) {

    /* ---- save edited fields: {values: {key: value}} ---- */
    case 'save': {
        $in = json_decode((string)file_get_contents('php://input'), true);
        $vals = is_array($in['values'] ?? null) ? $in['values'] : [];
        $saved = 0; $errors = [];
        foreach ($vals as $key => $val) {
            if (!isset($fields[$key])) { $errors[$key] = 'Unknown field'; continue; }
            $f = $fields[$key];
            if ($f['type'] === 'image') {
                $src = is_array($val) ? trim((string)($val['src'] ?? '')) : '';
                $alt = is_array($val) ? mb_substr(trim((string)($val['alt'] ?? '')), 0, 200) : '';
                $okSrc = $src === $f['default']['src'] || str_starts_with($src, VH_UPLOAD_URL . '/') || preg_match('#^/?assets/[A-Za-z0-9_\-./]+$#', $src);
                if (!$okSrc || str_contains($src, '..')) { $errors[$key] = 'Please upload the image using the Upload button.'; continue; }
                $store = json_encode(['__img' => 1, 'src' => $src, 'alt' => $alt], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } elseif ($f['type'] === 'url') {
                $u = trim((string)$val);
                if ($u === '' || mb_strlen($u) > 500 || !preg_match('#^(/|\#|https?://|mailto:|tel:)#i', $u)) { $errors[$key] = 'Links must start with /, #, https://, mailto: or tel:'; continue; }
                $store = $u;
            } else {
                $t = str_replace(["\r\n", "\r"], "\n", trim((string)$val));
                if ($t === '') { $errors[$key] = 'Text can’t be empty (use Reset to restore the original).'; continue; }
                if (mb_strlen($t) > 5000) { $errors[$key] = 'Text is too long (max 5000 characters).'; continue; }
                $store = $t;
            }
            $exists = $db->prepare('SELECT 1 FROM cms_content WHERE content_key = ?');
            $exists->execute([$key]);
            if ($exists->fetchColumn()) {
                $db->prepare('UPDATE cms_content SET value = ?, is_reset = 0, updated_at = ?, updated_by = ? WHERE content_key = ?')->execute([$store, vh_now(), $user, $key]);
            } else {
                $db->prepare('INSERT INTO cms_content (content_key, value, is_reset, updated_at, updated_by) VALUES (?, ?, 0, ?, ?)')->execute([$key, $store, vh_now(), $user]);
            }
            $saved++;
        }
        out($errors ? 422 : 200, ['ok' => !$errors, 'saved' => $saved, 'errors' => $errors, 'pending' => vh_pending_count()]);
    }

    /* ---- reset a field back to the original website text/image ---- */
    case 'reset': {
        $in = json_decode((string)file_get_contents('php://input'), true);
        $key = (string)($in['key'] ?? '');
        if (!isset($fields[$key])) out(404, ['ok' => false, 'error' => 'Unknown field']);
        $exists = $db->prepare('SELECT 1 FROM cms_content WHERE content_key = ?');
        $exists->execute([$key]);
        if ($exists->fetchColumn()) {
            $db->prepare('UPDATE cms_content SET value = NULL, is_reset = 1, updated_at = ?, updated_by = ? WHERE content_key = ?')->execute([vh_now(), $user, $key]);
        }
        out(200, ['ok' => true, 'default' => $fields[$key]['default'], 'pending' => vh_pending_count()]);
    }

    /* ---- upload an image (multipart: file) ---- */
    case 'upload': {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) out(400, ['ok' => false, 'error' => 'Upload failed. Try a smaller image (max 5 MB).']);
        if ($f['size'] > 5 * 1024 * 1024) out(400, ['ok' => false, 'error' => 'Image is larger than 5 MB.']);
        $ext = vh_detect_image($f['tmp_name']);
        if (!$ext) out(400, ['ok' => false, 'error' => 'Please upload a JPG, PNG, WEBP, AVIF or GIF image.']);
        if (!is_dir(VH_UPLOAD_DIR) && !@mkdir(VH_UPLOAD_DIR, 0755, true)) out(500, ['ok' => false, 'error' => 'Could not create the uploads folder.']);
        $name = gmdate('Ym') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], VH_UPLOAD_DIR . '/' . $name)) out(500, ['ok' => false, 'error' => 'Could not save the image.']);
        out(200, ['ok' => true, 'url' => VH_UPLOAD_URL . '/' . $name]);
    }

    /* ---- publish all saved changes to the live site ---- */
    case 'publish': {
        $report = vh_publish($user);
        $changed = array_values(array_filter($report, fn($r) => $r['changed']));
        out(200, ['ok' => true, 'changed' => array_column($changed, 'file'), 'pending' => vh_pending_count()]);
    }

    /* ---- undo the last publish (restores page files from backup) ---- */
    case 'restore': {
        $b = vh_restore_last_backup();
        out($b ? 200 : 404, ['ok' => (bool)$b, 'restored' => $b, 'error' => $b ? null : 'There is no backup to restore.']);
    }

    /* ---- inbox: mark message read/replied ---- */
    case 'message-status': {
        $in = json_decode((string)file_get_contents('php://input'), true);
        $status = in_array($in['status'] ?? '', ['new', 'read', 'replied'], true) ? $in['status'] : 'read';
        $db->prepare('UPDATE contact_messages SET status = ? WHERE id = ?')->execute([$status, (int)($in['id'] ?? 0)]);
        out(200, ['ok' => true]);
    }

    /* ---- products ---- */
    case 'product-save': {
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        [$p, $errors] = vh_clean_product((array)($in['product'] ?? []));
        $meta = (array)($in['meta'] ?? []);
        $status = ($meta['status'] ?? 'published') === 'hidden' ? 'hidden' : 'published';
        $listed = !empty($meta['listed']) ? 1 : 0;
        $stock = ($meta['trackStock'] ?? false) ? max(0, (int)($meta['stock'] ?? 0)) : null;
        $sort = (int)($meta['sort'] ?? 0);
        $orig = (string)($in['originalId'] ?? '');
        if ($errors) out(422, ['ok' => false, 'errors' => $errors]);

        $exists = $db->prepare("SELECT status FROM products WHERE id = ?");
        $exists->execute([$p['id']]);
        $taken = $exists->fetchColumn();
        if ($p['id'] !== $orig && $taken !== false && $taken !== 'deleted') out(422, ['ok' => false, 'errors' => ['slug' => 'Another product already uses this web address.']]);
        if ($p['id'] !== $orig && $taken === 'deleted') $db->prepare('DELETE FROM products WHERE id = ?')->execute([$p['id']]);

        if ($orig === '') {
            if (!$sort) $sort = (int)$db->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM products')->fetchColumn();
            $db->prepare('INSERT INTO products (id, sort_order, status, listed, stock, data, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$p['id'], $sort, $status, $listed, $stock, vh_json($p), vh_now()]);
        } else {
            $db->prepare('UPDATE products SET id = ?, sort_order = ?, status = ?, listed = ?, stock = ?, data = ?, updated_at = ? WHERE id = ?')
               ->execute([$p['id'], $sort, $status, $listed, $stock, vh_json($p), vh_now(), $orig]);
        }
        out(200, ['ok' => true, 'id' => $p['id'], 'discount' => $p['discount'], 'pending' => vh_pending_count()]);
    }

    case 'product-delete': {
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $db->prepare("UPDATE products SET status = 'deleted', updated_at = ? WHERE id = ?")->execute([vh_now(), (string)($in['id'] ?? '')]);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    case 'product-duplicate': {
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $src = vh_product((string)($in['id'] ?? ''));
        if (!$src) out(404, ['ok' => false, 'error' => 'Product not found']);
        $d = $src['d'];
        $n = 2; do { $newId = $src['id'] . '-copy' . ($n > 2 ? '-' . $n : ''); $n++; $c = $db->prepare('SELECT 1 FROM products WHERE id = ?'); $c->execute([$newId]); } while ($c->fetchColumn());
        $d['id'] = $d['slug'] = $newId; $d['name'] .= ' (copy)';
        $db->prepare("INSERT INTO products (id, sort_order, status, listed, stock, data, updated_at) VALUES (?, ?, 'hidden', ?, ?, ?, ?)")
           ->execute([$newId, (int)$src['sort_order'] + 1, (int)$src['listed'], $src['stock'], vh_json($d), vh_now()]);
        out(200, ['ok' => true, 'id' => $newId, 'pending' => vh_pending_count()]);
    }

    /* ---- blog articles ---- */
    case 'post-save': {
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        [$a, $errors] = vh_clean_post((array)($in['post'] ?? []));
        $meta = (array)($in['meta'] ?? []);
        $status = ($meta['status'] ?? 'published') === 'hidden' ? 'hidden' : 'published';
        $sort = (int)($meta['sort'] ?? 0);
        $orig = (string)($in['originalId'] ?? '');
        if ($errors) out(422, ['ok' => false, 'errors' => $errors]);
        $exists = $db->prepare('SELECT status FROM blog_posts WHERE slug = ?');
        $exists->execute([$a['slug']]);
        $taken = $exists->fetchColumn();
        if ($a['slug'] !== $orig && $taken !== false && $taken !== 'deleted') out(422, ['ok' => false, 'errors' => ['slug' => 'Another article already uses this web address.']]);
        if ($a['slug'] !== $orig && $taken === 'deleted') $db->prepare('DELETE FROM blog_posts WHERE slug = ?')->execute([$a['slug']]);
        if ($orig === '') {
            if (!$sort) $sort = (int)$db->query('SELECT COALESCE(MIN(sort_order), 10) - 10 FROM blog_posts')->fetchColumn(); // newest first
            $db->prepare('INSERT INTO blog_posts (slug, sort_order, status, data, updated_at) VALUES (?, ?, ?, ?, ?)')->execute([$a['slug'], $sort, $status, vh_json($a), vh_now()]);
        } else {
            $db->prepare('UPDATE blog_posts SET slug = ?, sort_order = ?, status = ?, data = ?, updated_at = ? WHERE slug = ?')->execute([$a['slug'], $sort, $status, vh_json($a), vh_now(), $orig]);
        }
        out(200, ['ok' => true, 'id' => $a['slug'], 'pending' => vh_pending_count()]);
    }

    case 'post-delete': {
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $db->prepare("UPDATE blog_posts SET status = 'deleted', updated_at = ? WHERE slug = ?")->execute([vh_now(), (string)($in['id'] ?? '')]);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    /* ---- orders ---- */
    case 'order-update': {
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        if (isset($in['status'])) {
            if (!isset(VH_ORDER_STATUSES[$in['status']])) out(422, ['ok' => false, 'error' => 'Unknown status']);
            $old = $db->prepare('SELECT status FROM orders WHERE id = ?'); $old->execute([$id]); $prev = $old->fetchColumn();
            $db->prepare('UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$in['status'], $id]);
            // cancelling gives tracked stock back; un-cancelling takes it again
            if ($prev !== false && ($prev === 'cancelled') !== ($in['status'] === 'cancelled')) {
                $sign = $in['status'] === 'cancelled' ? 1 : -1;
                $items = $db->prepare('SELECT product_id, qty FROM order_items WHERE order_id = ?'); $items->execute([$id]);
                foreach ($items->fetchAll() as $it) {
                    $max = vh_is_sqlite() ? 'MAX' : 'GREATEST';
                    $db->prepare("UPDATE products SET stock = $max(0, stock + ?) WHERE id = ? AND stock IS NOT NULL")
                       ->execute([$sign * (int)$it['qty'], $it['product_id']]);
                }
                vh_write_products_file();
            }
        }
        if (array_key_exists('note', $in)) {
            $db->prepare('UPDATE orders SET admin_note = ? WHERE id = ?')->execute([mb_substr(trim((string)$in['note']), 0, 2000), $id]);
        }
        out(200, ['ok' => true]);
    }

    default:
        out(404, ['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $e) {
    error_log('VAPE HOUSE CMS: ' . $e->getMessage());
    out(500, ['ok' => false, 'error' => 'Something went wrong: ' . $e->getMessage()]);
}
