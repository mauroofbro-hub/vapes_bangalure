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
function require_cap(string $cap): void {
    if (!vh_can($cap)) out(403, ['ok' => false, 'error' => 'Your role (' . (VH_ADMIN_ROLES[vh_user_role()] ?? vh_user_role()) . ') does not have permission for this action.']);
}

try {
    $db = vh_pdo();
    $fields = vh_fields();

    switch ($action) {

    /* ---- save edited fields: {values: {key: value}} ---- */
    case 'save': {
        require_cap('pages');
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
                if ($key === 'global.topbar.email' && !filter_var($t, FILTER_VALIDATE_EMAIL)) {
                    $errors[$key] = 'Please enter a valid email address.';
                    continue;
                }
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
        if (isset($vals['global.topbar.email']) && !isset($errors['global.topbar.email'])) {
            try { vh_write_site_config(); } catch (Throwable $e) {}
        }
        out($errors ? 422 : 200, ['ok' => !$errors, 'saved' => $saved, 'errors' => $errors, 'pending' => vh_pending_count()]);
    }

    /* ---- reset a field back to the original website text/image ---- */
    case 'reset': {
        require_cap('pages');
        $in = json_decode((string)file_get_contents('php://input'), true);
        $key = (string)($in['key'] ?? '');
        if (!isset($fields[$key])) out(404, ['ok' => false, 'error' => 'Unknown field']);
        $exists = $db->prepare('SELECT 1 FROM cms_content WHERE content_key = ?');
        $exists->execute([$key]);
        if ($exists->fetchColumn()) {
            $db->prepare('UPDATE cms_content SET value = NULL, is_reset = 1, updated_at = ?, updated_by = ? WHERE content_key = ?')->execute([vh_now(), $user, $key]);
        }
        if ($key === 'global.topbar.email') {
            try { vh_write_site_config(); } catch (Throwable $e) {}
        }
        out(200, ['ok' => true, 'default' => $fields[$key]['default'], 'pending' => vh_pending_count()]);
    }

    /* ---- upload an image (multipart: file) ---- */
    case 'upload': {
        require_cap('media');
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) out(400, ['ok' => false, 'error' => 'Upload failed. Try a smaller image (max 5 MB).']);
        if ($f['size'] > 5 * 1024 * 1024) out(400, ['ok' => false, 'error' => 'Image is larger than 5 MB.']);
        $ext = vh_detect_image($f['tmp_name']);
        if (!$ext) out(400, ['ok' => false, 'error' => 'Please upload a JPG, PNG, WEBP, AVIF or GIF image.']);
        if (!is_dir(VH_UPLOAD_DIR) && !@mkdir(VH_UPLOAD_DIR, 0755, true)) out(500, ['ok' => false, 'error' => 'Could not create the uploads folder.']);
        $name = gmdate('Ym') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = VH_UPLOAD_DIR . '/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest)) out(500, ['ok' => false, 'error' => 'Could not save the image.']);
        $url = VH_UPLOAD_URL . '/' . $name;
        $info = @getimagesize($dest);
        $alt = mb_substr(trim(strip_tags((string)($_POST['alt'] ?? pathinfo($f['name'] ?? $name, PATHINFO_FILENAME)))), 0, 200);
        try {
            $db->prepare('INSERT INTO media_items (path, filename, folder, mime, size_bytes, width, height, alt_text, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$url, $name, 'uploads', $info['mime'] ?? ('image/' . $ext), (int)filesize($dest), (int)($info[0] ?? 0), (int)($info[1] ?? 0), $alt, vh_now()]);
        } catch (Throwable $e) {}
        vh_audit('media.upload', 'media', $url, $name);
        out(200, ['ok' => true, 'url' => $url, 'alt' => $alt]);
    }

    /* ---- publish all saved changes to the live site ---- */
    case 'publish': {
        require_cap('publish');
        $report = vh_publish($user);
        $changed = array_values(array_filter($report, fn($r) => $r['changed']));
        vh_audit('site.publish', 'site', 'all', 'Changed: ' . implode(', ', array_column($changed, 'file')));
        out(200, ['ok' => true, 'changed' => array_column($changed, 'file'), 'pending' => vh_pending_count()]);
    }

    /* ---- undo the last publish (restores page files from backup) ---- */
    case 'restore': {
        require_cap('publish');
        $b = vh_restore_last_backup();
        if ($b) vh_audit('site.restore', 'backup', $b);
        out($b ? 200 : 404, ['ok' => (bool)$b, 'restored' => $b, 'error' => $b ? null : 'There is no backup to restore.']);
    }

    /* ---- inbox: mark message read/replied ---- */
    case 'message-status': {
        require_cap('messages');
        $in = json_decode((string)file_get_contents('php://input'), true);
        $status = in_array($in['status'] ?? '', ['new', 'read', 'replied'], true) ? $in['status'] : 'read';
        $db->prepare('UPDATE contact_messages SET status = ? WHERE id = ?')->execute([$status, (int)($in['id'] ?? 0)]);
        out(200, ['ok' => true]);
    }

    /* ---- products ---- */
    case 'product-save': {
        require_cap('products');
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
        require_cap('products');
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $pid = (string)($in['id'] ?? '');
        $db->prepare("UPDATE products SET status = 'deleted', updated_at = ? WHERE id = ?")->execute([vh_now(), $pid]);
        vh_audit('product.archive', 'product', $pid);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    case 'product-duplicate': {
        require_cap('products');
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
        require_cap('posts');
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
        require_cap('posts');
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $slug = (string)($in['id'] ?? '');
        $db->prepare("UPDATE blog_posts SET status = 'deleted', updated_at = ? WHERE slug = ?")->execute([vh_now(), $slug]);
        vh_audit('post.delete', 'post', $slug);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    /* ---- orders ---- */
    case 'order-update': {
        require_cap('orders');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        if (isset($in['status'])) {
            if (!isset(VH_ORDER_STATUSES[$in['status']])) out(422, ['ok' => false, 'error' => 'Unknown status']);
            $old = $db->prepare('SELECT status, order_no, customer_id FROM orders WHERE id = ?');
            $old->execute([$id]);
            $prevRow = $old->fetch();
            $prev = $prevRow ? $prevRow['status'] : false;
            $db->prepare('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?')->execute([$in['status'], vh_now(), $id]);
            // notify customer of status transition when linked to an account
            if ($prevRow && $prev !== $in['status'] && !empty($prevRow['customer_id'])) {
                $lbl = VH_ORDER_STATUSES[$in['status']] ?? $in['status'];
                $msgMap = [
                    'new'              => 'Your order has been queued for confirmation.',
                    'confirmed'        => 'Your order was confirmed by store admin and is being prepared.',
                    'out_for_delivery' => 'Your order is out for simulated delivery dispatch.',
                    'delivered'        => 'Your order has been marked as delivered.',
                    'cancelled'        => 'Your order was cancelled.',
                ];
                $db->prepare('INSERT INTO customer_notifications (customer_id, type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, ?)')
                   ->execute([(int)$prevRow['customer_id'], 'order', "Order #{$prevRow['order_no']} — $lbl", $msgMap[$in['status']] ?? "Status updated to $lbl.", vh_now()]);
            }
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
            $db->prepare('UPDATE orders SET admin_note = ?, updated_at = ? WHERE id = ?')->execute([mb_substr(trim((string)$in['note']), 0, 2000), vh_now(), $id]);
        }
        vh_audit('order.update', 'order', (string)$id, isset($in['status']) ? 'status=' . $in['status'] : 'note');
        out(200, ['ok' => true]);
    }

    /* ---- product archive, restore, permanent delete, bulk ---- */
    case 'product-restore': {
        require_cap('products');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $pid = (string)($in['id'] ?? '');
        $db->prepare("UPDATE products SET status = 'hidden', updated_at = ? WHERE id = ? AND status = 'deleted'")->execute([vh_now(), $pid]);
        vh_audit('product.restore', 'product', $pid);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    case 'product-purge': {
        require_cap('delete_permanent');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $pid = (string)($in['id'] ?? '');
        $db->prepare("DELETE FROM products WHERE id = ? AND status = 'deleted'")->execute([$pid]);
        vh_audit('product.purge', 'product', $pid);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    case 'product-bulk': {
        require_cap('products');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $ids = array_values(array_filter(array_map('strval', (array)($in['ids'] ?? []))));
        $op = (string)($in['op'] ?? '');
        if (!$ids || !$op) out(422, ['ok' => false, 'error' => 'Select products and an action.']);
        $now = vh_now();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        if ($op === 'publish') {
            $db->prepare("UPDATE products SET status = 'published', updated_at = ? WHERE id IN ($ph)")->execute([$now, ...$ids]);
        } elseif ($op === 'hide') {
            $db->prepare("UPDATE products SET status = 'hidden', updated_at = ? WHERE id IN ($ph)")->execute([$now, ...$ids]);
        } elseif ($op === 'archive') {
            $db->prepare("UPDATE products SET status = 'deleted', updated_at = ? WHERE id IN ($ph)")->execute([$now, ...$ids]);
        } elseif ($op === 'restore') {
            $db->prepare("UPDATE products SET status = 'hidden', updated_at = ? WHERE id IN ($ph) AND status = 'deleted'")->execute([$now, ...$ids]);
        } elseif ($op === 'list' || $op === 'unlist') {
            $listed = $op === 'list' ? 1 : 0;
            $db->prepare("UPDATE products SET listed = ?, updated_at = ? WHERE id IN ($ph)")->execute([$listed, $now, ...$ids]);
        } elseif ($op === 'category') {
            $cat = (string)($in['category'] ?? '');
            $cats = vh_category_map();
            if (!isset($cats[$cat])) out(422, ['ok' => false, 'error' => 'Invalid category.']);
            $stSel = $db->prepare("SELECT id, data FROM products WHERE id IN ($ph)");
            $stSel->execute($ids);
            $stUp = $db->prepare('UPDATE products SET data = ?, updated_at = ? WHERE id = ?');
            foreach ($stSel->fetchAll() as $row) {
                $d = json_decode((string)$row['data'], true) ?: [];
                $d['category'] = $cat;
                $d['categoryLabel'] = $cats[$cat];
                $stUp->execute([vh_json($d), $now, $row['id']]);
            }
        } else {
            out(422, ['ok' => false, 'error' => 'Unknown bulk operation.']);
        }
        vh_audit('product.bulk', 'product', implode(',', array_slice($ids, 0, 5)), "$op (" . count($ids) . ' items)');
        out(200, ['ok' => true, 'count' => count($ids), 'pending' => vh_pending_count()]);
    }

    /* ---- categories ---- */
    case 'category-save': {
        require_cap('categories');
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $orig = (string)($in['originalSlug'] ?? '');
        $name = vh_txt($in['name'] ?? '', 100);
        $slug = vh_slugify((string)($in['slug'] ?? '') ?: $name);
        if ($name === '' || $slug === '') out(422, ['ok' => false, 'error' => 'Category name and slug are required.']);
        $desc = vh_txt($in['description'] ?? '', 400);
        $img = trim((string)($in['image'] ?? ''));
        if (!vh_img_ok($img)) out(422, ['ok' => false, 'error' => 'Invalid image URL.']);
        $sort = (int)($in['sort_order'] ?? 0);
        $active = !empty($in['active']) ? 1 : 0;
        $chk = $db->prepare('SELECT slug FROM categories WHERE slug = ? OR LOWER(name) = LOWER(?)');
        $chk->execute([$slug, $name]);
        foreach ($chk->fetchAll() as $ex) {
            if ($ex['slug'] !== $orig) out(422, ['ok' => false, 'error' => 'A category with this name or slug already exists.']);
        }
        $now = vh_now();
        if ($orig === '') {
            $db->prepare('INSERT INTO categories (slug, name, description, image, sort_order, active, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$slug, $name, $desc, $img, $sort, $active, $now]);
        } else {
            $db->prepare('UPDATE categories SET slug = ?, name = ?, description = ?, image = ?, sort_order = ?, active = ?, updated_at = ? WHERE slug = ?')
               ->execute([$slug, $name, $desc, $img, $sort, $active, $now, $orig]);
            // Sync category / categoryLabel in existing products cleanly
            foreach ($db->query("SELECT id, data FROM products WHERE status <> 'deleted'")->fetchAll() as $pr) {
                $d = json_decode((string)$pr['data'], true) ?: [];
                if (($d['category'] ?? '') === $orig) {
                    $d['category'] = $slug;
                    $d['categoryLabel'] = $name;
                    $db->prepare('UPDATE products SET data = ?, updated_at = ? WHERE id = ?')->execute([vh_json($d), $now, $pr['id']]);
                }
            }
        }
        vh_audit('category.save', 'category', $slug, $name);
        out(200, ['ok' => true, 'slug' => $slug, 'pending' => vh_pending_count()]);
    }

    case 'category-delete': {
        require_cap('categories');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $slug = (string)($in['slug'] ?? '');
        $used = 0;
        foreach ($db->query("SELECT data FROM products WHERE status <> 'deleted'")->fetchAll() as $pr) {
            $d = json_decode((string)$pr['data'], true) ?: [];
            if (($d['category'] ?? '') === $slug) $used++;
        }
        if ($used > 0) out(409, ['ok' => false, 'error' => "Cannot delete: $used product(s) still use this category. Reassign them first."]);
        $db->prepare('DELETE FROM categories WHERE slug = ?')->execute([$slug]);
        vh_audit('category.delete', 'category', $slug);
        out(200, ['ok' => true]);
    }

    /* ---- brands ---- */
    case 'brand-save': {
        require_cap('brands');
        vh_seed_store();
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $orig = (string)($in['originalSlug'] ?? '');
        $name = vh_txt($in['name'] ?? '', 100);
        $slug = vh_slugify((string)($in['slug'] ?? '') ?: $name);
        if ($name === '' || $slug === '') out(422, ['ok' => false, 'error' => 'Brand name and slug are required.']);
        $desc = vh_txt($in['description'] ?? '', 400);
        $img = trim((string)($in['image'] ?? ''));
        if (!vh_img_ok($img)) out(422, ['ok' => false, 'error' => 'Invalid image URL.']);
        $sort = (int)($in['sort_order'] ?? 0);
        $active = !empty($in['active']) ? 1 : 0;
        $chk = $db->prepare('SELECT slug FROM brands WHERE slug = ? OR LOWER(name) = LOWER(?)');
        $chk->execute([$slug, $name]);
        foreach ($chk->fetchAll() as $ex) {
            if ($ex['slug'] !== $orig) out(422, ['ok' => false, 'error' => 'A brand with this name or slug already exists.']);
        }
        $now = vh_now();
        if ($orig === '') {
            $db->prepare('INSERT INTO brands (slug, name, description, image, sort_order, active, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$slug, $name, $desc, $img, $sort, $active, $now]);
        } else {
            $oldNameStmt = $db->prepare('SELECT name FROM brands WHERE slug = ?'); $oldNameStmt->execute([$orig]);
            $oldName = (string)$oldNameStmt->fetchColumn();
            $db->prepare('UPDATE brands SET slug = ?, name = ?, description = ?, image = ?, sort_order = ?, active = ?, updated_at = ? WHERE slug = ?')
               ->execute([$slug, $name, $desc, $img, $sort, $active, $now, $orig]);
            if ($oldName !== '' && $oldName !== $name) {
                foreach ($db->query("SELECT id, data FROM products WHERE status <> 'deleted'")->fetchAll() as $pr) {
                    $d = json_decode((string)$pr['data'], true) ?: [];
                    if (strcasecmp((string)($d['brand'] ?? ''), $oldName) === 0) {
                        $d['brand'] = $name;
                        $db->prepare('UPDATE products SET data = ?, updated_at = ? WHERE id = ?')->execute([vh_json($d), $now, $pr['id']]);
                    }
                }
            }
        }
        vh_audit('brand.save', 'brand', $slug, $name);
        out(200, ['ok' => true, 'slug' => $slug, 'pending' => vh_pending_count()]);
    }

    case 'brand-delete': {
        require_cap('brands');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $slug = (string)($in['slug'] ?? '');
        $bStmt = $db->prepare('SELECT name FROM brands WHERE slug = ?'); $bStmt->execute([$slug]);
        $bName = (string)$bStmt->fetchColumn();
        $used = 0;
        if ($bName !== '') {
            foreach ($db->query("SELECT data FROM products WHERE status <> 'deleted'")->fetchAll() as $pr) {
                $d = json_decode((string)$pr['data'], true) ?: [];
                if (strcasecmp((string)($d['brand'] ?? ''), $bName) === 0) $used++;
            }
        }
        if ($used > 0) out(409, ['ok' => false, 'error' => "Cannot delete: $used product(s) still belong to $bName."]);
        $db->prepare('DELETE FROM brands WHERE slug = ?')->execute([$slug]);
        vh_audit('brand.delete', 'brand', $slug);
        out(200, ['ok' => true]);
    }

    /* ---- FAQs ---- */
    case 'faq-save': {
        require_cap('faqs');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        $q = vh_txt($in['question'] ?? '', 300);
        $a = vh_txt($in['answer'] ?? '', 2000);
        $cat = vh_txt($in['category'] ?? 'General', 60) ?: 'General';
        $sort = (int)($in['sort_order'] ?? 0);
        $active = !empty($in['active']) ? 1 : 0;
        if ($q === '' || $a === '') out(422, ['ok' => false, 'error' => 'Question and answer are required.']);
        if ($id) {
            $db->prepare('UPDATE faqs SET question = ?, answer = ?, category = ?, sort_order = ?, active = ?, updated_at = ? WHERE id = ?')
               ->execute([$q, $a, $cat, $sort, $active, vh_now(), $id]);
        } else {
            $db->prepare('INSERT INTO faqs (question, answer, category, sort_order, active, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$q, $a, $cat, $sort, $active, vh_now()]);
            $id = (int)$db->lastInsertId();
        }
        vh_audit('faq.save', 'faq', (string)$id, $q);
        out(200, ['ok' => true, 'id' => $id]);
    }

    case 'faq-delete': {
        require_cap('faqs');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        $db->prepare('DELETE FROM faqs WHERE id = ?')->execute([$id]);
        vh_audit('faq.delete', 'faq', (string)$id);
        out(200, ['ok' => true]);
    }

    /* ---- media library ---- */
    case 'media-list': {
        require_cap('media');
        $items = vh_media_sync();
        $usages = vh_media_usages();
        foreach ($items as &$it) {
            $it['usedBy'] = $usages[$it['path']] ?? [];
        }
        out(200, ['ok' => true, 'items' => $items]);
    }

    case 'media-alt': {
        require_cap('media');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $path = trim((string)($in['path'] ?? ''));
        $alt = vh_txt($in['alt_text'] ?? '', 240);
        $db->prepare('UPDATE media_items SET alt_text = ?, updated_at = ? WHERE path = ?')->execute([$alt, vh_now(), $path]);
        vh_audit('media.alt', 'media', $path);
        out(200, ['ok' => true]);
    }

    case 'media-delete': {
        require_cap('media');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $path = trim((string)($in['path'] ?? ''));
        if (!str_starts_with($path, VH_UPLOAD_URL . '/') || str_contains($path, '..')) {
            out(403, ['ok' => false, 'error' => 'Only uploaded CMS files can be deleted; core theme assets are protected.']);
        }
        $usages = vh_media_usages();
        if (!empty($usages[$path])) {
            out(409, ['ok' => false, 'error' => 'Cannot delete: in use by ' . implode(', ', array_slice($usages[$path], 0, 3)) . '.']);
        }
        $disk = VH_SITE_ROOT . $path;
        if (is_file($disk)) @unlink($disk);
        $db->prepare('DELETE FROM media_items WHERE path = ?')->execute([$path]);
        vh_audit('media.delete', 'media', $path);
        out(200, ['ok' => true]);
    }

    /* ---- SEO ---- */
    case 'seo-save': {
        require_cap('seo');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $pid = vh_slugify((string)($in['page_id'] ?? ''));
        if ($pid === '') out(422, ['ok' => false, 'error' => 'Invalid page ID.']);
        $title = vh_txt($in['meta_title'] ?? '', 180);
        $desc = vh_txt($in['meta_description'] ?? '', 320);
        $canon = mb_substr(trim((string)($in['canonical_url'] ?? '')), 0, 300);
        $ogTitle = vh_txt($in['og_title'] ?? '', 180);
        $ogDesc = vh_txt($in['og_description'] ?? '', 320);
        $ogImg = trim((string)($in['og_image'] ?? ''));
        if (!vh_img_ok($ogImg)) out(422, ['ok' => false, 'error' => 'Invalid OG image path.']);
        $robots = in_array($in['robots'] ?? '', ['index, follow', 'noindex, follow', 'noindex, nofollow'], true) ? $in['robots'] : 'index, follow';
        $db->prepare('DELETE FROM seo_meta WHERE page_id = ?')->execute([$pid]);
        $db->prepare('INSERT INTO seo_meta (page_id, meta_title, meta_description, canonical_url, og_title, og_description, og_image, robots, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$pid, $title, $desc, $canon, $ogTitle, $ogDesc, $ogImg, $robots, vh_now()]);
        vh_audit('seo.save', 'seo', $pid);
        out(200, ['ok' => true, 'pending' => vh_pending_count()]);
    }

    case 'seo-generate-robots': {
        require_cap('seo');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $txt = vh_generate_robots_txt((string)($in['content'] ?? ''));
        vh_audit('seo.robots', 'file', 'robots.txt');
        out(200, ['ok' => true, 'content' => $txt]);
    }

    case 'seo-generate-sitemap': {
        require_cap('seo');
        $res = vh_generate_sitemap_xml();
        vh_audit('seo.sitemap', 'file', 'sitemap.xml', $res['count'] . ' URLs');
        out(200, ['ok' => true] + $res);
    }

    case 'seo-scan-links': {
        require_cap('seo');
        out(200, ['ok' => true, 'broken' => vh_scan_broken_links()]);
    }

    /* ---- Offers & Deals CMS ---- */
    case 'deals-cms-save': {
        require_cap('deals_cms');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $clean = [
            'heroBadge' => vh_txt($in['heroBadge'] ?? 'OFFERS & DEALS', 40),
            'heroTitle' => vh_txt($in['heroTitle'] ?? '', 140),
            'heroSubtitle' => vh_txt($in['heroSubtitle'] ?? '', 260),
            'heroImage' => vh_img_ok((string)($in['heroImage'] ?? '')) ? (string)$in['heroImage'] : '/assets/deals/hero_deals_banner.png',
            'showBenefits' => !empty($in['showBenefits']),
            'showFlashDeals' => !empty($in['showFlashDeals']),
            'showBundles' => !empty($in['showBundles']),
            'showMoreOffers' => !empty($in['showMoreOffers']),
            'showNewsletter' => !empty($in['showNewsletter']),
            'showCountdown' => !empty($in['showCountdown']),
            'countdownHours' => max(1, min(72, (int)($in['countdownHours'] ?? 6))),
            'complianceNoticeEnabled' => !empty($in['complianceNoticeEnabled']),
            'complianceNoticeText' => vh_txt($in['complianceNoticeText'] ?? '', 300),
            'maxDiscountCap' => max(5, min(90, (int)($in['maxDiscountCap'] ?? 60))),
            'columnsDesktop' => in_array((int)($in['columnsDesktop'] ?? 4), [3, 4], true) ? (int)$in['columnsDesktop'] : 4,
        ];
        $db->prepare("DELETE FROM settings WHERE k = 'deals_cms_json'")->execute();
        $db->prepare("INSERT INTO settings (k, v) VALUES ('deals_cms_json', ?)")->execute([vh_json($clean)]);
        vh_write_site_config();
        vh_audit('deals_cms.save', 'page', 'deals');
        out(200, ['ok' => true, 'data' => $clean]);
    }

    /* ---- Page section visibility / layout ---- */
    case 'page-sections-save': {
        require_cap('pages');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $pageId = vh_slugify((string)($in['page_id'] ?? ''));
        $sections = (array)($in['sections'] ?? []);
        if ($pageId === '') out(422, ['ok' => false, 'error' => 'Invalid page ID.']);
        $now = vh_now();
        foreach ($sections as $secKey => $cfg) {
            $k = mb_substr(preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)$secKey), 0, 80);
            if ($k === '') continue;
            $vis = !empty($cfg['visible']) ? 1 : 0;
            $ord = (int)($cfg['sort_order'] ?? 0);
            $db->prepare('DELETE FROM page_sections WHERE page_id = ? AND section_key = ?')->execute([$pageId, $k]);
            $db->prepare('INSERT INTO page_sections (page_id, section_key, visible, sort_order, layout_json, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$pageId, $k, $vis, $ord, vh_json((array)($cfg['layout'] ?? [])), $now]);
        }
        vh_audit('page.sections', 'page', $pageId);
        out(200, ['ok' => true]);
    }

    /* ---- Admin Users & RBAC (Super Admin only) ---- */
    case 'user-save': {
        require_cap('users');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        $uname = trim((string)($in['username'] ?? ''));
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $role = isset(VH_ADMIN_ROLES[$in['role'] ?? '']) ? $in['role'] : 'editor';
        $status = ($in['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active';
        $pw = (string)($in['password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,60}$/', $uname)) out(422, ['ok' => false, 'error' => 'Username must be 3–60 characters (letters, numbers, . _ - @).']);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) out(422, ['ok' => false, 'error' => 'Invalid email address.']);
        if ($id === 0 && strlen($pw) < 10) out(422, ['ok' => false, 'error' => 'Password must be at least 10 characters.']);
        if ($pw !== '' && strlen($pw) < 10) out(422, ['ok' => false, 'error' => 'Password must be at least 10 characters.']);

        $dup = $db->prepare('SELECT id FROM admin_users WHERE username = ? AND id <> ?'); $dup->execute([$uname, $id]);
        if ($dup->fetchColumn()) out(422, ['ok' => false, 'error' => 'Username already exists.']);

        if ($id) {
            if ($uname === $user && ($status !== 'active' || $role !== 'super_admin')) {
                out(422, ['ok' => false, 'error' => 'You cannot disable or demote your own Super Admin account.']);
            }
            $db->prepare('UPDATE admin_users SET username = ?, email = ?, role = ?, status = ? WHERE id = ?')->execute([$uname, $email ?: null, $role, $status, $id]);
            if ($pw !== '') {
                $db->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            }
        } else {
            $db->prepare('INSERT INTO admin_users (username, email, role, status, password_hash, created_at) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$uname, $email ?: null, $role, $status, password_hash($pw, PASSWORD_DEFAULT), vh_now()]);
            $id = (int)$db->lastInsertId();
        }
        vh_audit('admin_user.save', 'admin_user', (string)$id, "$uname ($role/$status)");
        out(200, ['ok' => true, 'id' => $id]);
    }

    case 'user-delete': {
        require_cap('users');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0);
        $st = $db->prepare('SELECT username FROM admin_users WHERE id = ?'); $st->execute([$id]);
        $target = (string)$st->fetchColumn();
        if ($target === '' || $target === $user) out(422, ['ok' => false, 'error' => 'Cannot delete your own active account.']);
        $db->prepare('DELETE FROM admin_users WHERE id = ?')->execute([$id]);
        vh_audit('admin_user.delete', 'admin_user', (string)$id, $target);
        out(200, ['ok' => true]);
    }

    /* ---- Database Backup & Recovery (Super Admin only) ---- */
    case 'db-backup': {
        require_cap('backup');
        $res = vh_create_db_backup();
        vh_audit('db.backup', 'database', $res['file'], $res['size'] . ' bytes');
        out(200, ['ok' => true] + $res);
    }

    case 'db-restore': {
        require_cap('backup');
        $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $restored = vh_restore_db_backup((string)($in['file'] ?? ''));
        vh_audit('db.restore', 'database', $restored);
        out(200, ['ok' => true, 'restored' => $restored]);
    }

    default:
        out(404, ['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $e) {
    error_log('VAPE HOUSE CMS: ' . $e->getMessage());
    out(500, ['ok' => false, 'error' => 'Something went wrong. Please check the server error log.']);
}
