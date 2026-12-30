<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE CMS — admin dashboard  (/admin)
   ------------------------------------------------------------------------- */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/publish.php';
header('Cache-Control: no-store');
vh_session();

$view = $_GET['p'] ?? 'home';
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = [$type, $msg]; }
function go(string $to): void { header('Location: ' . $to); exit; }

/* ---------- database must be reachable ---------- */
try { $db = vh_pdo(); }
catch (Throwable $e) {
    error_log('VAPE HOUSE CMS DB: ' . $e->getMessage());
    page_open('Setup needed', false);
    echo '<div class="auth-card"><h1>Database not connected</h1><p class="muted">Could not connect to the configured database.</p>'
       . '<p class="muted">Check <code>api/config.php</code> on the server and review the server error log for connection details.</p></div>';
    page_close(); exit;
}

/* ---------- POST actions (forms) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!vh_csrf_ok($_POST['csrf'] ?? null)) { flash('Security check failed — please try again.', 'err'); go('/admin/'); }

    if ($view === 'setup' && !vh_users_exist()) {
        $u = trim((string)($_POST['username'] ?? '')); $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,60}$/', $u)) { flash('Username: 3–60 letters, numbers, . _ - @', 'err'); go('/admin/?p=setup'); }
        if (strlen($p1) < 10) { flash('Password must be at least 10 characters.', 'err'); go('/admin/?p=setup'); }
        if ($p1 !== $p2) { flash('The two passwords don’t match.', 'err'); go('/admin/?p=setup'); }
        $db->prepare("INSERT INTO admin_users (username, password_hash, role, status, created_at) VALUES (?, ?, 'super_admin', 'active', ?)")->execute([$u, password_hash($p1, PASSWORD_DEFAULT), vh_now()]);
        session_regenerate_id(true); $_SESSION['admin_user'] = $u; $_SESSION['admin_role'] = 'super_admin'; unset($_SESSION['csrf']);
        vh_audit('admin.setup', 'admin_user', $u);
        flash('Welcome! Your admin account is ready.'); go('/admin/');
    }

    if ($view === 'login') {
        if (vh_too_many_logins()) { flash('Too many attempts. Please wait 15 minutes and try again.', 'err'); go('/admin/?p=login'); }
        $u = trim((string)($_POST['username'] ?? '')); $p = (string)($_POST['password'] ?? '');
        $st = $db->prepare('SELECT username, password_hash, role, status FROM admin_users WHERE username = ?'); $st->execute([$u]); $row = $st->fetch();
        if (!$row || !password_verify($p, $row['password_hash'])) { vh_log_failed_login(); usleep(400000); flash('Wrong username or password.', 'err'); go('/admin/?p=login'); }
        if (($row['status'] ?? 'active') !== 'active') { flash('This admin account is disabled.', 'err'); go('/admin/?p=login'); }
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE admin_users SET password_hash = ? WHERE username = ?')->execute([password_hash($p, PASSWORD_DEFAULT), $u]);
        }
        $db->prepare('UPDATE admin_users SET last_login_at = ? WHERE username = ?')->execute([vh_now(), $u]);
        session_regenerate_id(true); $_SESSION['admin_user'] = $row['username']; $_SESSION['admin_role'] = $row['role'] ?? 'super_admin'; unset($_SESSION['csrf']);
        vh_audit('admin.login', 'admin_user', $row['username']);
        go('/admin/');
    }

    if ($view === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $p['path'] ?? '/admin',
                'domain'   => $p['domain'] ?? '',
                'secure'   => (bool)($p['secure'] ?? false),
                'httponly' => true,
                'samesite' => $p['samesite'] ?? 'Strict',
            ]);
        }
        session_destroy();
        go('/admin/?p=login');
    }

    /* ---- settings ---- */
    if ($view === 'settings' && vh_user()) {
        if (!vh_can('settings')) { flash('Permission denied.', 'err'); go('/admin/'); }
        $wa = preg_replace('/\D+/', '', (string)($_POST['store_whatsapp'] ?? ''));
        if ($wa !== '' && strlen($wa) === 10) $wa = '91' . $wa;
        if ($wa !== '' && !preg_match('/^\d{11,15}$/', $wa)) { flash('WhatsApp number: use country code + number, e.g. 919876543210.', 'err'); go('/admin/?p=settings'); }
        $email = trim((string)($_POST['notify_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Order alert email isn’t valid.', 'err'); go('/admin/?p=settings'); }
        $supEmail = trim((string)($_POST['support_email'] ?? ''));
        if ($supEmail !== '' && !filter_var($supEmail, FILTER_VALIDATE_EMAIL)) { flash('Support email isn’t valid.', 'err'); go('/admin/?p=settings'); }
        $hex = static fn(string $k, string $def): string => preg_match('/^#[0-9A-Fa-f]{6}$/', trim((string)($_POST[$k] ?? ''))) ? strtoupper(trim((string)$_POST[$k])) : $def;
        $urlClean = static fn(string $k): string => mb_substr(trim((string)($_POST[$k] ?? '')), 0, 260);
        $vals = [
            'store_whatsapp' => $wa,
            'whatsapp_message' => mb_substr(trim(strip_tags((string)($_POST['whatsapp_message'] ?? ''))), 0, 200),
            'store_phone' => mb_substr(preg_replace('/[^\d+ ]/', '', (string)($_POST['store_phone'] ?? '')), 0, 20),
            'notify_email' => $email,
            'support_email' => $supEmail,
            'business_address' => mb_substr(trim(strip_tags((string)($_POST['business_address'] ?? ''))), 0, 240),
            'delivery_fee' => (string)max(0, (int)($_POST['delivery_fee'] ?? 0)),
            'free_delivery_over' => (string)max(0, (int)($_POST['free_delivery_over'] ?? 0)),
            'site_logo' => vh_img_ok($urlClean('site_logo')) ? $urlClean('site_logo') : '/assets/footer/noxi_logo.png',
            'site_favicon' => vh_img_ok($urlClean('site_favicon')) ? $urlClean('site_favicon') : '',
            'brand_ink' => $hex('brand_ink', '#0B0D12'),
            'brand_purple' => $hex('brand_purple', '#8B00FF'),
            'brand_lime' => $hex('brand_lime', '#A3FF12'),
            'social_instagram' => $urlClean('social_instagram'),
            'social_twitter' => $urlClean('social_twitter'),
            'social_youtube' => $urlClean('social_youtube'),
            'social_facebook' => $urlClean('social_facebook'),
            'announcement_enabled' => !empty($_POST['announcement_enabled']) ? '1' : '0',
            'announcement_text' => mb_substr(trim(strip_tags((string)($_POST['announcement_text'] ?? ''))), 0, 240),
            'footer_copyright' => mb_substr(trim(strip_tags((string)($_POST['footer_copyright'] ?? ''))), 0, 200),
            'footer_disclaimer' => mb_substr(trim(strip_tags((string)($_POST['footer_disclaimer'] ?? ''))), 0, 200),
            'email_order_alerts' => !empty($_POST['email_order_alerts']) ? '1' : '0',
            'email_contact_alerts' => !empty($_POST['email_contact_alerts']) ? '1' : '0',
            'commercial_enabled' => !empty($_POST['commercial_enabled']) ? '1' : '0',
            'maintenance_mode' => !empty($_POST['maintenance_mode']) ? '1' : '0',
            'maintenance_message' => mb_substr(trim(strip_tags((string)($_POST['maintenance_message'] ?? ''))), 0, 300),
        ];
        foreach ($vals as $k => $v) {
            $db->prepare('DELETE FROM settings WHERE k = ?')->execute([$k]);
            $db->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
        }
        vh_audit('settings.save', 'settings', 'site');
        try { vh_write_site_config(); flash('Settings saved — live on the website now.'); }
        catch (Throwable $e) { flash('Saved, but could not update js/site-config.js: ' . $e->getMessage(), 'err'); }
        go('/admin/?p=settings');
    }

    /* ---- coupons ---- */
    if ($view === 'coupon' && vh_user()) {
        if (!vh_can('coupons')) { flash('Permission denied.', 'err'); go('/admin/'); }
        vh_seed_store();
        $id = (int)($_POST['id'] ?? 0);
        if (($_POST['do'] ?? '') === 'delete' && $id) {
            $db->prepare('DELETE FROM coupons WHERE id = ?')->execute([$id]);
            flash('Coupon deleted.'); go('/admin/?p=coupons');
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['code'] ?? '')));
        $type = ($_POST['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $value = max(0, (int)($_POST['value'] ?? 0));
        $back = '/admin/?p=coupon' . ($id ? '&id=' . $id : '');
        if (strlen($code) < 3 || strlen($code) > 40) { flash('Code must be 3–40 letters/numbers.', 'err'); go($back); }
        if ($value <= 0 || ($type === 'percent' && $value > 100)) { flash($type === 'percent' ? 'Percent must be between 1 and 100.' : 'Amount must be more than ₹0.', 'err'); go($back); }
        $dup = $db->prepare('SELECT id FROM coupons WHERE code = ? AND id <> ?'); $dup->execute([$code, $id]);
        if ($dup->fetchColumn()) { flash("Code $code already exists.", 'err'); go($back); }
        $cust = null;
        $email = mb_strtolower(trim((string)($_POST['customer_email'] ?? '')));
        if ($email !== '') {
            $cs = $db->prepare('SELECT id FROM customers WHERE email = ?'); $cs->execute([$email]);
            $cust = $cs->fetchColumn() ?: null;
            if (!$cust) { flash("No customer account with email $email.", 'err'); go($back); }
        }
        $date = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? '')) ? $_POST[$k] : null;
        $intOrNull = fn($k) => ($_POST[$k] ?? '') === '' ? null : max(0, (int)$_POST[$k]);
        $row = [$code, mb_substr(trim(strip_tags((string)($_POST['description'] ?? ''))), 0, 200), $type, $value,
                max(0, (int)($_POST['min_order'] ?? 0)), $type === 'percent' ? $intOrNull('max_discount') : null,
                $date('starts_at'), $date('expires_at'), $intOrNull('usage_limit'), $intOrNull('per_customer_limit'),
                $cust, !empty($_POST['first_order_only']) ? 1 : 0, !empty($_POST['active']) ? 1 : 0];
        if ($id) {
            $db->prepare('UPDATE coupons SET code=?, description=?, type=?, value=?, min_order=?, max_discount=?, starts_at=?, expires_at=?, usage_limit=?, per_customer_limit=?, customer_id=?, first_order_only=?, active=? WHERE id = ?')->execute([...$row, $id]);
        } else {
            $db->prepare('INSERT INTO coupons (code, description, type, value, min_order, max_discount, starts_at, expires_at, usage_limit, per_customer_limit, customer_id, first_order_only, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($row);
            $id = (int)$db->lastInsertId();
        }
        flash("Coupon $code saved — customers can use it right away."); go('/admin/?p=coupon&id=' . $id);
    }

    /* ---- customers ---- */
    if ($view === 'customer' && vh_user()) {
        if (!vh_can('customers')) { flash('Permission denied.', 'err'); go('/admin/'); }
        $id = (int)($_POST['id'] ?? 0);
        $status = ($_POST['status'] ?? '') === 'blocked' ? 'blocked' : 'active';
        $db->prepare('UPDATE customers SET status = ? WHERE id = ?')->execute([$status, $id]);
        vh_audit('customer.status', 'customer', (string)$id, $status);
        flash($status === 'blocked' ? 'Customer blocked — they can no longer log in.' : 'Customer unblocked.');
        go('/admin/?p=customer&id=' . $id);
    }

    if ($view === 'account' && vh_user()) {
        $cur = (string)($_POST['current'] ?? ''); $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
        $st = $db->prepare('SELECT password_hash FROM admin_users WHERE username = ?'); $st->execute([vh_user()]);
        if (!password_verify($cur, (string)$st->fetchColumn())) { flash('Current password is wrong.', 'err'); go('/admin/?p=account'); }
        if (strlen($p1) < 10 || $p1 !== $p2) { flash('New password must be 10+ characters and match.', 'err'); go('/admin/?p=account'); }
        $db->prepare('UPDATE admin_users SET password_hash = ? WHERE username = ?')->execute([password_hash($p1, PASSWORD_DEFAULT), vh_user()]);
        vh_audit('admin.password', 'admin_user', vh_user());
        session_regenerate_id(true); flash('Password changed.'); go('/admin/?p=account');
    }
    go('/admin/');
}

/* ---------- routing ---------- */
if (!vh_users_exist()) { if ($view !== 'setup') go('/admin/?p=setup'); }
elseif (!vh_user()) { if ($view !== 'login') go('/admin/?p=login'); }
elseif (in_array($view, ['setup', 'login'], true)) go('/admin/');

/* CSV export (GET) */
if ($view === 'export' && vh_user()) {
    if (!vh_can('subscribers')) { flash('Permission denied.', 'err'); go('/admin/'); }
    vh_audit('subscribers.export', 'subscribers', 'csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['email', 'source', 'subscribed', 'created_at']);
    foreach ($db->query('SELECT email, source, subscribed, created_at FROM newsletter_subscribers ORDER BY created_at DESC') as $r) {
        // guard against spreadsheet formula injection
        $r = array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v, $r);
        fputcsv($o, $r);
    }
    exit;
}

/* =====================================================================
   LAYOUT
   ===================================================================== */
function vh_icon(string $name): string {
    $icons = [
        'dash'     => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'orders'   => '<path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/>',
        'box'      => '<path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'layers'   => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'award'    => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/>',
        'tag'      => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'file'     => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'zap'      => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'image'    => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        'edit'     => '<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'help'     => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'globe'    => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/>',
        'users'    => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>',
        'mail'     => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'star'     => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/>',
        'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'lock'     => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($icons[$name] ?? $icons['file']) . '</svg>';
}

function page_open(string $title, bool $withNav = true, string $active = ''): void {
    $csrf = vh_csrf();
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf" content="<?= h($csrf) ?>">
  <title><?= h($title) ?> · Vape House Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body class="<?= $withNav ? 'has-nav' : 'is-auth' ?>">
<?php if ($withNav):
    $m = vh_manifest();
    $pending = vh_pending_count();
    $newMsgs = 0; try { $newMsgs = (int)vh_pdo()->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'")->fetchColumn(); } catch (Throwable $e) {}
    $newOrders = 0; try { $newOrders = (int)vh_pdo()->query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn(); } catch (Throwable $e) {}
    $chev = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>';
?>
  <aside class="side">
    <a href="/admin/" class="brand"><span>VAPE</span><b>HOUSE</b><em>Admin</em></a>
    <nav>
      <div class="nav-group" data-group="overview">
        <button type="button" class="nav-group-btn">Overview <?= $chev ?></button>
        <div class="nav-group-items">
          <a href="/admin/" class="<?= $active === 'home' ? 'on' : '' ?>"><?= vh_icon('dash') ?>Dashboard</a>
        </div>
      </div>

      <div class="nav-group" data-group="commerce">
        <button type="button" class="nav-group-btn">Commerce <?= $chev ?></button>
        <div class="nav-group-items">
          <a href="/admin/?p=orders" class="<?= str_starts_with($active, 'orders') ? 'on' : '' ?>"><?= vh_icon('orders') ?>Orders<?php if ($newOrders): ?><span class="pill"><?= $newOrders ?></span><?php endif; ?></a>
          <a href="/admin/?p=products" class="<?= str_starts_with($active, 'products') ? 'on' : '' ?>"><?= vh_icon('box') ?>Products</a>
          <a href="/admin/?p=categories" class="<?= $active === 'categories' ? 'on' : '' ?>"><?= vh_icon('layers') ?>Categories</a>
          <a href="/admin/?p=brands" class="<?= $active === 'brands' ? 'on' : '' ?>"><?= vh_icon('award') ?>Brands</a>
          <?php if (vh_can('coupons')): ?><a href="/admin/?p=coupons" class="<?= str_starts_with($active, 'coupons') ? 'on' : '' ?>"><?= vh_icon('tag') ?>Coupons</a><?php endif; ?>
        </div>
      </div>

      <div class="nav-group" data-group="cms">
        <button type="button" class="nav-group-btn">Content &amp; CMS <?= $chev ?></button>
        <div class="nav-group-items">
          <a href="/admin/?p=pages" class="<?= $active === 'pages' ? 'on' : '' ?>"><?= vh_icon('file') ?>Website Pages</a>
          <a href="/admin/?p=deals-cms" class="<?= $active === 'deals-cms' ? 'on' : '' ?>"><?= vh_icon('zap') ?>Offers &amp; Deals CMS</a>
          <a href="/admin/?p=media" class="<?= $active === 'media' ? 'on' : '' ?>"><?= vh_icon('image') ?>Media Library</a>
          <a href="/admin/?p=posts" class="<?= str_starts_with($active, 'posts') ? 'on' : '' ?>"><?= vh_icon('edit') ?>Blog Articles</a>
          <a href="/admin/?p=faqs" class="<?= $active === 'faqs' ? 'on' : '' ?>"><?= vh_icon('help') ?>FAQs</a>
          <a href="/admin/?p=seo" class="<?= $active === 'seo' ? 'on' : '' ?>"><?= vh_icon('globe') ?>SEO &amp; Sitemap</a>
          <?php foreach ($m['pages'] as $p): ?>
            <a href="/admin/?p=edit&page=<?= h($p['id']) ?>" class="<?= $active === 'edit:' . $p['id'] ? 'on' : '' ?>"><?= vh_icon('file') ?><?= h($p['label']) ?></a>
          <?php endforeach; ?>
          <a href="/admin/?p=edit&page=global" class="<?= $active === 'edit:global' ? 'on' : '' ?>"><?= vh_icon('layers') ?>Header &amp; Footer</a>
        </div>
      </div>

      <div class="nav-group" data-group="audience">
        <button type="button" class="nav-group-btn">Audience <?= $chev ?></button>
        <div class="nav-group-items">
          <a href="/admin/?p=customers" class="<?= str_starts_with($active, 'customers') ? 'on' : '' ?>"><?= vh_icon('users') ?>Customers</a>
          <a href="/admin/?p=messages" class="<?= $active === 'messages' ? 'on' : '' ?>"><?= vh_icon('mail') ?>Messages<?php if ($newMsgs): ?><span class="pill"><?= $newMsgs ?></span><?php endif; ?></a>
          <a href="/admin/?p=subscribers" class="<?= $active === 'subscribers' ? 'on' : '' ?>"><?= vh_icon('star') ?>Subscribers</a>
        </div>
      </div>

      <div class="nav-group" data-group="system">
        <button type="button" class="nav-group-btn">System &amp; Security <?= $chev ?></button>
        <div class="nav-group-items">
          <?php if (vh_can('settings')): ?><a href="/admin/?p=settings" class="<?= $active === 'settings' ? 'on' : '' ?>"><?= vh_icon('settings') ?>Website Settings</a><?php endif; ?>
          <?php if (vh_can('users')): ?><a href="/admin/?p=users" class="<?= $active === 'users' ? 'on' : '' ?>"><?= vh_icon('users') ?>Users &amp; Roles</a><?php endif; ?>
          <?php if (vh_can('security')): ?><a href="/admin/?p=security" class="<?= $active === 'security' ? 'on' : '' ?>"><?= vh_icon('shield') ?>Security &amp; Backups</a><?php endif; ?>
          <a href="/admin/?p=account" class="<?= $active === 'account' ? 'on' : '' ?>"><?= vh_icon('lock') ?>My Account</a>
        </div>
      </div>
    </nav>
    <form method="post" action="/admin/?p=logout" class="logout">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="logout-user">
        <span><?= h(vh_user()) ?></span>
        <em class="role-chip"><?= h(VH_ADMIN_ROLES[vh_user_role()] ?? vh_user_role()) ?></em>
      </div>
      <button type="submit">Log out</button>
    </form>
  </aside>
  <div class="main">
    <header class="top">
      <button class="menu-btn" type="button" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')">☰</button>
      <h1><?= h($title) ?></h1>
      <div class="top-actions">
        <a class="btn ghost" href="/" target="_blank" rel="noopener">View website ↗</a>
        <?php if (vh_can('publish')): ?>
        <button class="btn publish" id="btn-publish" type="button" data-pending="<?= $pending ?>">
          Publish<?php if ($pending): ?> <span class="count"><?= $pending ?></span><?php endif; ?>
        </button>
        <?php endif; ?>
      </div>
    </header>
    <div class="content">
<?php else: ?>
  <div class="auth-wrap">
    <div class="auth-brand"><span>VAPE</span><b>HOUSE</b><em>Admin</em></div>
<?php endif;
    global $flash;
    if ($flash): ?><div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div><?php endif;
}

function page_close(bool $withNav = true): void {
    if ($withNav) {
        echo '</div></div>';
        echo '<div id="vh-media-modal" class="vh-modal-backdrop" hidden><div class="vh-modal"><div class="vh-modal-head"><h3>Choose Image from Media Library</h3><button type="button" class="btn ghost sm" id="vh-media-close">Close</button></div><div class="vh-modal-body"><input type="search" id="vh-media-filter" placeholder="Filter images…"><div id="vh-media-picker-grid" class="picker-grid"></div></div></div></div>';
        echo '<div id="vh-confirm-modal" class="vh-modal-backdrop" hidden><div class="vh-modal sm"><div class="vh-modal-head"><h3 id="vh-confirm-title">Confirm Action</h3></div><div class="vh-modal-body"><p id="vh-confirm-msg" class="muted"></p></div><div class="vh-modal-foot"><button type="button" class="btn ghost" id="vh-confirm-no">Cancel</button><button type="button" class="btn lime" id="vh-confirm-yes">Confirm</button></div></div></div>';
    } else {
        echo '</div>';
    }
    echo '<div id="toast" class="toast" role="status" aria-live="polite"></div>';
    echo '<script src="/admin/assets/admin.js"></script>';
    if (!empty($GLOBALS['vh_editor'])) echo '<script src="/admin/assets/editor.js"></script>';
    echo '</body></html>';
}

function money(int $n): string { return '₹' . number_format($n); }
function img_url(string $src): string { return $src === '' ? '' : (preg_match('#^(https?:)?/#', $src) ? $src : '/' . $src); }
/** Embed editor data for admin/assets/editor.js */
function editor_payload(array $payload): void {
    $GLOBALS['vh_editor'] = true;
    echo '<script type="application/json" id="editor-data">'
        . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
        . '</script><div id="editor"></div>';
}

function preview_src(string $src): string { return preg_match('#^(https?:)?/#', $src) ? $src : '/' . $src; }

/* =====================================================================
   VIEWS
   ===================================================================== */
switch ($view) {

case 'setup':
    page_open('Create your admin account', false); ?>
    <form method="post" action="/admin/?p=setup" class="auth-card">
      <h1>Create your admin account</h1>
      <p class="muted">This is the first visit to the admin. Choose the username and password you’ll use to log in. Only you will know the password.</p>
      <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>">
      <label>Username<input name="username" autocomplete="username" required minlength="3" maxlength="60"></label>
      <label>Password <small>(at least 10 characters)</small><input type="password" name="password" autocomplete="new-password" required minlength="10"></label>
      <label>Repeat password<input type="password" name="password2" autocomplete="new-password" required minlength="10"></label>
      <button class="btn lime wide" type="submit">Create account</button>
    </form>
    <?php page_close(false); break;

case 'login':
    page_open('Log in', false); ?>
    <form method="post" action="/admin/?p=login" class="auth-card">
      <h1>Welcome back</h1>
      <p class="muted">Log in to edit your website.</p>
      <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>">
      <label>Username<input name="username" autocomplete="username" required autofocus></label>
      <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn lime wide" type="submit">Log in</button>
    </form>
    <?php page_close(false); break;

case 'edit':
    $pageId = (string)($_GET['page'] ?? '');
    $m = vh_manifest();
    if ($pageId === 'global') { $pg = ['id' => 'global', 'label' => 'Header & footer', 'url' => '/', 'sections' => $m['global']]; }
    else { $pg = null; foreach ($m['pages'] as $p) if ($p['id'] === $pageId) $pg = $p; }
    if (!$pg) { go('/admin/'); }
    $saved = vh_saved();
    $secCfg = vh_page_sections($pg['id']);
    page_open('Edit · ' . $pg['label'], true, 'edit:' . $pg['id']); ?>
    <div class="edit-head">
      <p class="muted">
        <?= $pg['id'] === 'global' ? 'These appear on every page of the website.' : 'Change any text, link or image below.' ?>
        Click <b>Save changes</b>, then <b>Publish</b> to make them live.
      </p>
      <div class="edit-tools">
        <input type="search" id="field-search" placeholder="Search text on this page…">
        <?php if ($pg['id'] === 'deals'): ?><a class="btn ghost" href="/admin/?p=deals-cms">Deals CMS</a><?php endif; ?>
        <a class="btn ghost" href="<?= h($pg['url']) ?>" target="_blank" rel="noopener">Preview page ↗</a>
      </div>
    </div>
    <?php if ($pg['id'] !== 'global'): ?>
    <div class="card" id="page-sections-card" data-page="<?= h($pg['id']) ?>" style="padding:14px 18px">
      <div class="edit-head" style="margin:0 0 10px"><b style="font-size:13.5px">Section Visibility</b><button type="button" class="btn ghost sm" id="btn-save-sections">Save Visibility</button></div>
      <div style="display:flex;flex-wrap:wrap;gap:12px">
        <?php foreach ($pg['sections'] as $si => $sec):
          $sKey = 'sec_' . $si;
          $vis = !isset($secCfg[$sKey]) || !empty($secCfg[$sKey]['visible']); ?>
          <label class="inline-check" style="font-size:12.5px"><input type="checkbox" class="js-sec-vis" data-key="<?= h($sKey) ?>" data-order="<?= $si * 10 ?>" <?= $vis ? 'checked' : '' ?>> <?= h($sec['label']) ?></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php foreach ($pg['sections'] as $si => $sec): ?>
      <section class="sec<?= $si === 0 ? ' open' : '' ?>">
        <button type="button" class="sec-head" aria-expanded="<?= $si === 0 ? 'true' : 'false' ?>">
          <span class="sec-num"><?= str_pad((string)($si + 1), 2, '0', STR_PAD_LEFT) ?></span>
          <span class="sec-title"><?= h($sec['label']) ?></span>
          <span class="sec-count"><?= count($sec['fields']) ?> items</span>
          <span class="sec-arrow">⌄</span>
        </button>
        <div class="sec-body">
        <?php foreach ($sec['fields'] as $f):
            $s = $saved[$f['key']] ?? null;
            $isEdited = $s && !$s['is_reset'];
            $val = $isEdited ? $s['value'] : $f['default'];
            $state = $s ? ($s['pending'] ? 'pending' : 'live') : 'original';
            $stateText = ['pending' => 'Not published', 'live' => 'Edited · live', 'original' => 'Original'][$state];
            $search = mb_strtolower(is_array($f['default']) ? ($f['default']['alt'] ?? '') : (string)$f['default']);
        ?>
          <div class="field type-<?= h($f['type']) ?>" data-key="<?= h($f['key']) ?>" data-type="<?= h($f['type']) ?>" data-search="<?= h($search . ' ' . mb_strtolower($f['label'])) ?>">
            <div class="field-top">
              <label for="f-<?= h($f['key']) ?>"><?= h($f['label']) ?></label>
              <span class="state <?= $state ?>"><?= $stateText ?></span>
              <button type="button" class="reset" title="Restore the original" <?= $s && !$s['is_reset'] ? '' : 'hidden' ?>>Reset</button>
            </div>
            <?php if ($f['type'] === 'image'): ?>
              <div class="img-row">
                <div class="img-prev"><img src="<?= h(preview_src($val['src'])) ?>" alt="" loading="lazy"></div>
                <div class="img-ctrl">
                  <input type="hidden" class="img-src" value="<?= h($val['src']) ?>" data-default="<?= h($f['default']['src']) ?>">
                  <div class="row-btns">
                    <label class="btn ghost upload">Upload new image<input type="file" accept="image/jpeg,image/png,image/webp,image/avif,image/gif,.avif" hidden></label>
                    <button type="button" class="btn ghost sm js-field-media">Media Library</button>
                  </div>
                  <label class="small">Description (alt text)<input class="img-alt" id="f-<?= h($f['key']) ?>" value="<?= h($val['alt']) ?>" data-default="<?= h($f['default']['alt']) ?>"></label>
                  <span class="hint">JPG, PNG, WEBP, AVIF or GIF · max 5 MB · keep a similar shape to the original</span>
                </div>
              </div>
            <?php elseif ($f['type'] === 'url'): ?>
              <input class="val" id="f-<?= h($f['key']) ?>" value="<?= h($val) ?>" data-default="<?= h($f['default']) ?>" placeholder="/collections or https://…">
            <?php elseif (!empty($f['multiline'])): ?>
              <textarea class="val" id="f-<?= h($f['key']) ?>" rows="3" data-default="<?= h($f['default']) ?>"><?= h($val) ?></textarea>
            <?php else: ?>
              <input class="val" id="f-<?= h($f['key']) ?>" value="<?= h($val) ?>" data-default="<?= h($f['default']) ?>">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
    <div class="savebar" id="savebar" hidden>
      <span id="savebar-text">You have unsaved changes</span>
      <button class="btn ghost" type="button" id="btn-discard">Discard</button>
      <button class="btn lime" type="button" id="btn-save">Save changes</button>
    </div>
    <?php page_close(); break;

/* -------------------- PRODUCTS -------------------- */
case 'products':
    require __DIR__ . '/lib/views/products.php';
    break;

case 'product':
    vh_seed_store();
    $id = (string)($_GET['id'] ?? '');
    $r = $id !== '' ? vh_product($id) : null;
    if ($id !== '' && !$r) go('/admin/?p=products');
    $d = $r ? $r['d'] : ['category' => 'disposable', 'badgeType' => 'none', 'glowColor' => 'green', 'rating' => 4.8, 'features' => [['icon' => 'battery', 'label' => 'Long Battery Life'], ['icon' => 'flavour', 'label' => 'Premium Flavour'], ['icon' => 'shield', 'label' => '100% Authentic']]];
    page_open($r ? 'Edit product' : 'New product', true, 'products'); ?>
    <p class="muted back"><a href="/admin/?p=products">← All products</a><?php if ($r): ?> · <a href="/products/<?= h($r['id']) ?>" target="_blank" rel="noopener">View on website ↗</a><?php endif; ?></p>
    <?php editor_payload([
        'kind' => 'product',
        'originalId' => $r['id'] ?? '',
        'data' => $d,
        'meta' => ['status' => $r['status'] ?? 'published', 'listed' => $r ? (bool)$r['listed'] : true, 'trackStock' => $r && $r['stock'] !== null, 'stock' => $r['stock'] ?? 10, 'sort' => (int)($r['sort_order'] ?? 0)],
        'options' => ['categories' => vh_category_map(), 'brands' => array_column(vh_brands(), 'name')],
    ]);
    page_close(); break;

case 'categories':
case 'brands':
case 'deals-cms':
case 'faqs':
case 'pages':
    require __DIR__ . '/lib/views/taxonomy.php';
    break;

case 'media':
    require __DIR__ . '/lib/views/media.php';
    break;

case 'seo':
    require __DIR__ . '/lib/views/seo.php';
    break;

case 'users':
case 'security':
    require __DIR__ . '/lib/views/settings_security.php';
    break;

/* -------------------- BLOG ARTICLES -------------------- */
case 'posts':
    vh_seed_store();
    $posts = vh_posts();
    page_open('Blog articles', true, 'posts'); ?>
    <div class="edit-head">
      <p class="muted">Articles shown on the Blog page, in this order. Each has its own page at /blog/&lt;address&gt;.</p>
      <a class="btn lime" href="/admin/?p=post">+ New article</a>
    </div>
    <div class="plist">
      <?php foreach ($posts as $r): $d = $r['d']; $pending = $r['published_at'] === null || $r['updated_at'] > $r['published_at']; ?>
        <a class="prow" href="/admin/?p=post&id=<?= h($r['slug']) ?>">
          <span class="prow-img wide"><?php if (!empty($d['image'])): ?><img src="<?= h(img_url($d['image'])) ?>" alt="" loading="lazy"><?php endif; ?></span>
          <span class="prow-main"><b><?= h($d['title'] ?? '') ?></b><small><?= h($d['tag'] ?? '') ?> · <?= h($d['date'] ?? '') ?> · /blog/<?= h($r['slug']) ?></small></span>
          <span class="state <?= $r['status'] === 'hidden' ? 'original' : 'live' ?>"><?= $r['status'] === 'hidden' ? 'Hidden' : 'Visible' ?></span>
          <?php if ($pending): ?><span class="state pending">Not published</span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
    <p class="muted note">Note: the six article cards and the featured article on the Blog page itself are edited under <a href="/admin/?p=edit&page=blog">Edit pages → Blog</a>. Articles added here appear at their own address and in “More from the blog”.</p>
    <?php page_close(); break;

case 'post':
    vh_seed_store();
    $id = (string)($_GET['id'] ?? '');
    $r = $id !== '' ? vh_post($id) : null;
    if ($id !== '' && !$r) go('/admin/?p=posts');
    $d = $r ? $r['d'] : ['category' => 'guides', 'date' => date('M d, Y'), 'read' => '4 min read', 'sections' => [['title' => '', 'body' => '']], 'takeaways' => [], 'shop' => ['label' => 'Shop now', 'href' => '/collections']];
    page_open($r ? 'Edit article' : 'New article', true, 'posts'); ?>
    <p class="muted back"><a href="/admin/?p=posts">← All articles</a><?php if ($r): ?> · <a href="/blog/<?= h($r['slug']) ?>" target="_blank" rel="noopener">View on website ↗</a><?php endif; ?></p>
    <?php editor_payload([
        'kind' => 'post',
        'originalId' => $r['slug'] ?? '',
        'data' => $d,
        'meta' => ['status' => $r['status'] ?? 'published', 'sort' => (int)($r['sort_order'] ?? 0)],
        'options' => ['categories' => VH_BLOG_CATEGORIES],
    ]);
    page_close(); break;

/* -------------------- ORDERS -------------------- */
case 'orders':
    vh_seed_store();
    $f = (string)($_GET['status'] ?? '');
    $counts = []; foreach ($db->query('SELECT status, COUNT(*) n FROM orders GROUP BY status') as $c) $counts[$c['status']] = (int)$c['n'];
    $sql = 'SELECT o.*, (SELECT COUNT(*) FROM order_items i WHERE i.order_id = o.id) AS items FROM orders o';
    if (isset(VH_ORDER_STATUSES[$f])) { $st = $db->prepare("$sql WHERE o.status = ? ORDER BY o.id DESC LIMIT 300"); $st->execute([$f]); $rows = $st->fetchAll(); }
    else { $rows = $db->query("$sql ORDER BY o.id DESC LIMIT 300")->fetchAll(); }
    page_open('Orders', true, 'orders'); ?>
    <div class="chips">
      <a class="chip <?= $f === '' ? 'on' : '' ?>" href="/admin/?p=orders">All <b><?= array_sum($counts) ?></b></a>
      <?php foreach (VH_ORDER_STATUSES as $k => $l): ?>
        <a class="chip st-<?= h($k) ?> <?= $f === $k ? 'on' : '' ?>" href="/admin/?p=orders&status=<?= h($k) ?>"><?= h($l) ?> <b><?= $counts[$k] ?? 0 ?></b></a>
      <?php endforeach; ?>
    </div>
    <?php if (!$rows): ?><div class="empty">No orders yet. Orders placed on the website’s Checkout page appear here.</div><?php endif; ?>
    <div class="plist">
      <?php foreach ($rows as $o): ?>
        <a class="prow order" href="/admin/?p=order&id=<?= (int)$o['id'] ?>">
          <span class="prow-main"><b>#<?= h($o['order_no']) ?> · <?= h($o['customer_name']) ?></b><small><?= h($o['phone']) ?> · <?= h($o['area'] ?: '') ?> · <?= (int)$o['items'] ?> item<?= $o['items'] == 1 ? '' : 's' ?> · <?= h($o['created_at']) ?></small></span>
          <span class="prow-price"><?= money((int)$o['total']) ?></span>
          <span class="ostatus st-<?= h($o['status']) ?>"><?= h(VH_ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php page_close(); break;

case 'order':
    vh_seed_store();
    $st = $db->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([(int)($_GET['id'] ?? 0)]); $o = $st->fetch();
    if (!$o) go('/admin/?p=orders');
    $it = $db->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id'); $it->execute([$o['id']]); $items = $it->fetchAll();
    $digits = preg_replace('/\D+/', '', $o['phone']); if (strlen($digits) === 10) $digits = '91' . $digits;
    $waText = rawurlencode("Hi {$o['customer_name']}, this is Vape House about your order #{$o['order_no']} (" . money((int)$o['total']) . ').');
    page_open('Order #' . $o['order_no'], true, 'orders'); ?>
    <p class="muted back"><a href="/admin/?p=orders">← All orders</a></p>
    <div class="order-grid" data-order="<?= (int)$o['id'] ?>">
      <div class="card">
        <h2>Items</h2>
        <div class="oitems">
          <?php foreach ($items as $i): ?>
            <div class="oitem">
              <span class="prow-img"><?php if ($i['image']): ?><img src="<?= h(img_url($i['image'])) ?>" alt=""><?php endif; ?></span>
              <span class="prow-main"><b><?= h($i['name']) ?></b><small><?= $i['color'] ? h($i['color']) . ' · ' : '' ?><?= money((int)$i['unit_price']) ?> × <?= (int)$i['qty'] ?></small></span>
              <b><?= money((int)$i['line_total']) ?></b>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="ototal"><span>Subtotal</span><span><?= money((int)$o['subtotal']) ?></span></div>
        <?php if ((int)($o['discount'] ?? 0) > 0): ?><div class="ototal disc"><span>Coupon <b><?= h($o['coupon_code']) ?></b></span><span>−<?= money((int)$o['discount']) ?></span></div><?php endif; ?>
        <div class="ototal"><span>Delivery</span><span><?= (int)$o['delivery_fee'] ? money((int)$o['delivery_fee']) : 'Free' ?></span></div>
        <div class="ototal big"><span>Total</span><span><?= money((int)$o['total']) ?></span></div>
        <p class="muted">Payment: <b><?= h($o['payment_method']) ?></b> · Placed <?= h($o['created_at']) ?></p>
      </div>
      <div>
        <div class="card">
          <h2>Status</h2>
          <select id="order-status">
            <?php foreach (VH_ORDER_STATUSES as $k => $l): ?><option value="<?= h($k) ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
          </select>
          <p class="hint">Cancelling an order puts tracked stock back.</p>
        </div>
        <div class="card">
          <h2>Customer</h2>
          <p><b><?= h($o['customer_name']) ?></b> <?= !empty($o['customer_id']) ? '<a class="tagl" href="/admin/?p=customer&id=' . (int)$o['customer_id'] . '">Account →</a>' : '<span class="tagl guest">Guest</span>' ?><?= !empty($o['is_simulated']) ? ' <span class="tagl">Simulated</span>' : '' ?></p>
          <p><a href="tel:<?= h($o['phone']) ?>"><?= h($o['phone']) ?></a><?= $o['email'] ? '<br><a href="mailto:' . h($o['email']) . '">' . h($o['email']) . '</a>' : '' ?></p>
          <p class="addr"><?= nl2br(h($o['address'])) ?><?= $o['area'] ? '<br>' . h($o['area']) : '' ?></p>
          <?php if ($o['notes']): ?><p class="muted">Note from customer: <?= nl2br(h($o['notes'])) ?></p><?php endif; ?>
          <div class="row-btns">
            <a class="btn lime" href="https://wa.me/<?= h($digits) ?>?text=<?= $waText ?>" target="_blank" rel="noopener">WhatsApp customer</a>
            <a class="btn ghost" href="tel:<?= h($o['phone']) ?>">Call</a>
          </div>
        </div>
        <div class="card">
          <h2>Private note</h2>
          <textarea id="order-note" rows="3" placeholder="Only visible to you (e.g. rider name, delivery time)"><?= h($o['admin_note'] ?? '') ?></textarea>
          <button class="btn ghost" type="button" id="order-note-save">Save note</button>
        </div>
      </div>
    </div>
    <?php page_close(); break;

/* -------------------- SETTINGS -------------------- */
case 'settings':
    require __DIR__ . '/lib/views/settings_security.php';
    break;

/* -------------------- COUPONS -------------------- */
case 'coupons':
    vh_seed_store();
    $rows = $db->query("SELECT c.*, cu.email AS customer_email, cu.name AS customer_name,
        (SELECT COUNT(*) FROM coupon_redemptions r JOIN orders o ON o.id = r.order_id WHERE r.coupon_id = c.id AND o.status <> 'cancelled') AS used,
        (SELECT COALESCE(SUM(r.discount),0) FROM coupon_redemptions r JOIN orders o ON o.id = r.order_id WHERE r.coupon_id = c.id AND o.status <> 'cancelled') AS saved
        FROM coupons c LEFT JOIN customers cu ON cu.id = c.customer_id ORDER BY c.id DESC")->fetchAll();
    $today = date('Y-m-d');
    page_open('Coupons', true, 'coupons'); ?>
    <div class="edit-head">
      <p class="muted">Discount codes customers enter at checkout. A coupon can be for everyone or just one customer.</p>
      <a class="btn lime" href="/admin/?p=coupon">+ New coupon</a>
    </div>
    <?php if (!$rows): ?><div class="empty">No coupons yet. Create one — e.g. <b>WELCOME10</b> for 10% off first orders.</div><?php endif; ?>
    <div class="plist">
      <?php foreach ($rows as $c):
        $expired = $c['expires_at'] && substr((string)$c['expires_at'], 0, 10) < $today;
        $state = !$c['active'] ? ['Off', 'original'] : ($expired ? ['Expired', 'original'] : ['Active', 'live']); ?>
        <a class="prow" href="/admin/?p=coupon&id=<?= (int)$c['id'] ?>">
          <span class="cp-code"><?= h($c['code']) ?></span>
          <span class="prow-main"><b><?= h(vh_coupon_label($c)) ?></b>
            <small><?= $c['customer_id'] ? 'Only for ' . h($c['customer_name'] . ' · ' . $c['customer_email']) : 'Everyone' ?><?= $c['first_order_only'] ? ' · first order only' : '' ?><?= $c['expires_at'] ? ' · until ' . h(substr((string)$c['expires_at'], 0, 10)) : '' ?></small></span>
          <span class="prow-stock">Used <?= (int)$c['used'] ?><?= $c['usage_limit'] !== null ? ' / ' . (int)$c['usage_limit'] : '' ?> · saved <?= money((int)$c['saved']) ?></span>
          <span class="state <?= $state[1] ?>"><?= $state[0] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php page_close(); break;

case 'coupon':
    vh_seed_store();
    $id = (int)($_GET['id'] ?? 0);
    $c = null;
    if ($id) { $st = $db->prepare('SELECT c.*, cu.email AS customer_email FROM coupons c LEFT JOIN customers cu ON cu.id = c.customer_id WHERE c.id = ?'); $st->execute([$id]); $c = $st->fetch(); if (!$c) go('/admin/?p=coupons'); }
    $preCustomer = '';
    if (!$c && !empty($_GET['customer'])) { $st = $db->prepare('SELECT email FROM customers WHERE id = ?'); $st->execute([(int)$_GET['customer']]); $preCustomer = (string)$st->fetchColumn(); }
    $v = fn($k, $d = '') => $c[$k] ?? $d;
    $suggest = 'VH' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    page_open($c ? 'Edit coupon' : 'New coupon', true, 'coupons'); ?>
    <p class="muted back"><a href="/admin/?p=coupons">← All coupons</a></p>
    <form method="post" action="/admin/?p=coupon" class="card narrow wide-form" id="coupon-form">
      <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>">
      <input type="hidden" name="id" value="<?= (int)$v('id', 0) ?>">
      <div class="two">
        <label>Coupon code <small>what customers type</small>
          <span class="code-row"><input name="code" value="<?= h($v('code', $preCustomer ? $suggest : '')) ?>" required maxlength="40" class="code-input" placeholder="WELCOME10"><button type="button" class="btn ghost" id="gen-code">Generate</button></span></label>
        <label>Status<select name="active"><option value="1" <?= $v('active', 1) ? 'selected' : '' ?>>Active</option><option value="" <?= $c && !$c['active'] ? 'selected' : '' ?>>Off</option></select></label>
      </div>
      <label>Description <small>shown to customers in “My coupons” (public coupons only show if this is filled)</small><input name="description" value="<?= h($v('description')) ?>" maxlength="200" placeholder="e.g. 10% off your first order"></label>
      <div class="two">
        <label>Discount type<select name="type" id="cp-type"><option value="percent" <?= $v('type', 'percent') === 'percent' ? 'selected' : '' ?>>Percentage (%)</option><option value="fixed" <?= $v('type') === 'fixed' ? 'selected' : '' ?>>Fixed amount (₹)</option></select></label>
        <label><span id="cp-value-label">Discount</span><input type="number" name="value" min="1" value="<?= h($v('value', 10)) ?>" required></label>
        <label>Minimum order (₹) <small>0 = none</small><input type="number" name="min_order" min="0" value="<?= h($v('min_order', 0)) ?>"></label>
        <label id="cp-max">Maximum discount (₹) <small>for % coupons, blank = no cap</small><input type="number" name="max_discount" min="0" value="<?= h($v('max_discount')) ?>"></label>
        <label>Starts <small>optional</small><input type="date" name="starts_at" value="<?= h(substr((string)$v('starts_at'), 0, 10)) ?>"></label>
        <label>Expires <small>optional (last valid day)</small><input type="date" name="expires_at" value="<?= h(substr((string)$v('expires_at'), 0, 10)) ?>"></label>
        <label>Total uses allowed <small>blank = unlimited</small><input type="number" name="usage_limit" min="1" value="<?= h($v('usage_limit')) ?>"></label>
        <label>Uses per customer <small>blank = unlimited</small><input type="number" name="per_customer_limit" min="1" value="<?= h($c ? $v('per_customer_limit') : 1) ?>"></label>
      </div>
      <label>Only for this customer <small>their account email — leave blank for everyone</small><input type="email" name="customer_email" value="<?= h($v('customer_email', $preCustomer)) ?>" list="cust-emails" placeholder="customer@example.com"></label>
      <datalist id="cust-emails"><?php foreach ($db->query('SELECT email FROM customers ORDER BY id DESC LIMIT 300') as $r): ?><option value="<?= h($r['email']) ?>"><?php endforeach; ?></datalist>
      <label class="inline-check"><input type="checkbox" name="first_order_only" value="1" <?= $v('first_order_only') ? 'checked' : '' ?>> First order only <small>(checked by account and mobile number)</small></label>
      <div class="row-btns">
        <button class="btn lime" type="submit">Save coupon</button>
        <?php if ($c): ?><button class="btn ghost danger" type="submit" name="do" value="delete" formnovalidate onclick="return confirm('Delete this coupon? Past orders keep their discount.')">Delete</button><?php endif; ?>
      </div>
    </form>
    <script>
      (function () {
        const t = document.getElementById('cp-type'), max = document.getElementById('cp-max'), lab = document.getElementById('cp-value-label');
        const sync = () => { max.style.display = t.value === 'percent' ? '' : 'none'; lab.textContent = t.value === 'percent' ? 'Discount (%)' : 'Discount (₹)'; };
        t.addEventListener('change', sync); sync();
        document.getElementById('gen-code').addEventListener('click', () => {
          const a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; let s = 'VH'; const r = new Uint32Array(6); crypto.getRandomValues(r); r.forEach((n) => s += a[n % a.length]);
          document.querySelector('.code-input').value = s;
        });
      })();
    </script>
    <?php page_close(); break;

/* -------------------- CUSTOMERS -------------------- */
case 'customers':
    vh_seed_store();
    $canPii = vh_can('customers_pii');
    $rows = $db->query("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS orders,
        (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.customer_id = c.id AND o.status = 'delivered') AS spent
        FROM customers c ORDER BY c.id DESC LIMIT 1000")->fetchAll();
    page_open('Customers', true, 'customers'); ?>
    <div class="edit-head">
      <p class="muted"><?= count($rows) ?> registered customers. Guests who order without an account appear only in Orders.</p>
      <input type="search" id="list-search" placeholder="Search name, email or phone…">
    </div>
    <?php if (!$rows): ?><div class="empty">No customer accounts yet. Customers sign up on the website’s <b>/account</b> page.</div><?php endif; ?>
    <div class="plist">
      <?php foreach ($rows as $c):
        $dispEmail = $canPii ? $c['email'] : preg_replace('/(^.).*(@.*$)/', '$1***$2', (string)$c['email']);
        $dispPhone = $canPii ? ($c['phone'] ?: '') : ($c['phone'] ? '••••••' . substr((string)$c['phone'], -4) : '');
      ?>
        <a class="prow" href="/admin/?p=customer&id=<?= (int)$c['id'] ?>" data-search="<?= h(mb_strtolower($c['name'] . ' ' . ($canPii ? $c['email'] . ' ' . $c['phone'] : ''))) ?>">
          <span class="cu-avatar"><?= h(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?></span>
          <span class="prow-main"><b><?= h($c['name']) ?></b><small><?= h($dispEmail) ?> · <?= h($dispPhone) ?> · joined <?= h(substr((string)$c['created_at'], 0, 10)) ?></small></span>
          <span class="prow-stock"><?= (int)$c['orders'] ?> order<?= $c['orders'] == 1 ? '' : 's' ?> · <?= money((int)$c['spent']) ?></span>
          <span class="state <?= $c['status'] === 'active' ? 'live' : 'original' ?>"><?= $c['status'] === 'active' ? 'Active' : 'Blocked' ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php page_close(); break;

case 'customer':
    vh_seed_store();
    $canPii = vh_can('customers_pii');
    $st = $db->prepare('SELECT * FROM customers WHERE id = ?'); $st->execute([(int)($_GET['id'] ?? 0)]); $c = $st->fetch();
    if (!$c) go('/admin/?p=customers');
    $os = $db->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC'); $os->execute([$c['id']]); $orders = $os->fetchAll();
    $cs = $db->prepare('SELECT * FROM coupons WHERE customer_id = ? ORDER BY id DESC'); $cs->execute([$c['id']]); $coupons = $cs->fetchAll();
    $sup = [];
    try {
        $ms = $db->prepare('SELECT * FROM contact_messages WHERE LOWER(email) = LOWER(?) ORDER BY id DESC LIMIT 20');
        $ms->execute([$c['email']]);
        $sup = $ms->fetchAll();
    } catch (Throwable $e) {}
    $spent = array_sum(array_map(fn($o) => $o['status'] === 'delivered' ? (int)$o['total'] : 0, $orders));
    $digits = preg_replace('/\D+/', '', (string)$c['phone']); if (strlen($digits) === 10) $digits = '91' . $digits;
    page_open($c['name'], true, 'customers'); ?>
    <p class="muted back"><a href="/admin/?p=customers">← All customers</a></p>
    <div class="order-grid">
      <div>
        <div class="card">
          <h2>Orders (<?= count($orders) ?>)</h2>
          <?php if (!$orders): ?><p class="muted">No orders yet.</p><?php endif; ?>
          <div class="plist">
            <?php foreach ($orders as $o): ?>
              <a class="prow order" href="/admin/?p=order&id=<?= (int)$o['id'] ?>">
                <span class="prow-main"><b>#<?= h($o['order_no']) ?></b><small><?= h($o['created_at']) ?><?= $o['coupon_code'] ? ' · coupon ' . h($o['coupon_code']) : '' ?></small></span>
                <span class="prow-price"><?= money((int)$o['total']) ?></span>
                <span class="ostatus st-<?= h($o['status']) ?>"><?= h(VH_ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="card">
          <h2>Support Requests (<?= count($sup) ?>)</h2>
          <?php if (!$sup): ?><p class="muted">No support inquiries from this email.</p><?php endif; ?>
          <div class="dash-list">
            <?php foreach ($sup as $sm): ?>
              <div class="dash-row">
                <div><b><?= h($sm['subject']) ?></b><small><?= h(mb_substr($sm['message'], 0, 120)) ?> · <?= h($sm['created_at']) ?></small></div>
                <span class="state <?= $sm['status'] === 'replied' ? 'live' : ($sm['status'] === 'new' ? 'pending' : 'original') ?>"><?= h(ucfirst($sm['status'])) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="card">
          <div class="edit-head" style="margin:0"><h2 style="margin:0">Personal coupons</h2><?php if (vh_can('coupons')): ?><a class="btn lime" href="/admin/?p=coupon&customer=<?= (int)$c['id'] ?>">+ Create coupon for <?= h(explode(' ', $c['name'])[0]) ?></a><?php endif; ?></div>
          <?php if (!$coupons): ?><p class="muted">None yet — coupons you create for this customer show in their “My coupons”.</p><?php endif; ?>
          <?php foreach ($coupons as $cp): ?>
            <a class="prow" href="/admin/?p=coupon&id=<?= (int)$cp['id'] ?>"><span class="cp-code"><?= h($cp['code']) ?></span><span class="prow-main"><b><?= h(vh_coupon_label($cp)) ?></b><small><?= $cp['active'] ? 'Active' : 'Off' ?><?= $cp['expires_at'] ? ' · until ' . h(substr((string)$cp['expires_at'], 0, 10)) : '' ?></small></span></a>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <div class="card">
          <h2>Customer</h2>
          <p><b><?= h($c['name']) ?></b><br>
            <?= $canPii ? '<a href="mailto:' . h($c['email']) . '">' . h($c['email']) . '</a><br>' . h($c['phone']) : '<em>Email &amp; phone masked for Viewer role</em>' ?>
          </p>
          <?php if ($canPii && $c['address']): ?><p class="addr"><?= nl2br(h($c['address'])) ?><?= $c['area'] ? '<br>' . h($c['area']) : '' ?></p><?php endif; ?>
          <p class="muted">Joined <?= h(substr((string)$c['created_at'], 0, 10)) ?><?= $c['last_login_at'] ? ' · last login ' . h(substr((string)$c['last_login_at'], 0, 16)) : '' ?></p>
          <p class="muted">Delivered orders: <b><?= money($spent) ?></b></p>
          <?php if ($canPii && $digits): ?>
          <div class="row-btns">
            <a class="btn lime" href="https://wa.me/<?= h($digits) ?>" target="_blank" rel="noopener">WhatsApp</a><a class="btn ghost" href="tel:<?= h($c['phone']) ?>">Call</a>
          </div>
          <?php endif; ?>
        </div>
        <?php if (vh_can('customers')): ?>
        <form method="post" action="/admin/?p=customer" class="card">
          <h2>Account</h2>
          <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <?php if ($c['status'] === 'active'): ?>
            <p class="muted">Blocking stops this customer from logging in. Their past orders stay.</p>
            <button class="btn ghost danger" name="status" value="blocked" onclick="return confirm('Block this customer?')">Block customer</button>
          <?php else: ?>
            <p class="muted">This customer is blocked and can’t log in.</p>
            <button class="btn lime" name="status" value="active">Unblock</button>
          <?php endif; ?>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <?php page_close(); break;

case 'messages':
    $rows = []; try { $rows = $db->query('SELECT id, name, email, phone, subject, message, status, created_at FROM contact_messages ORDER BY created_at DESC LIMIT 300')->fetchAll(); } catch (Throwable $e) {}
    page_open('Messages', true, 'messages'); ?>
    <p class="muted">Messages sent from the Contact page (newest first).</p>
    <?php if (!$rows): ?><div class="empty">No messages yet.</div><?php endif; ?>
    <div class="msgs">
    <?php foreach ($rows as $r): ?>
      <article class="msg <?= h($r['status']) ?>" data-id="<?= (int)$r['id'] ?>">
        <div class="msg-top">
          <b><?= h($r['name']) ?></b>
          <a href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a>
          <?php if ($r['phone']): ?><span><?= h($r['phone']) ?></span><?php endif; ?>
          <span class="tag"><?= h($r['subject']) ?></span>
          <time><?= h($r['created_at']) ?></time>
          <select class="msg-status" aria-label="Status">
            <?php foreach (['new' => 'New', 'read' => 'Read', 'replied' => 'Replied'] as $k => $l): ?>
              <option value="<?= $k ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <p><?= nl2br(h($r['message'])) ?></p>
      </article>
    <?php endforeach; ?>
    </div>
    <?php page_close(); break;

case 'subscribers':
    $rows = []; try { $rows = $db->query('SELECT email, source, subscribed, created_at FROM newsletter_subscribers ORDER BY created_at DESC LIMIT 1000')->fetchAll(); } catch (Throwable $e) {}
    page_open('Subscribers', true, 'subscribers'); ?>
    <div class="edit-head">
      <p class="muted"><?= count($rows) ?> newsletter sign-ups.</p>
      <a class="btn ghost" href="/admin/?p=export">Download CSV</a>
    </div>
    <?php if (!$rows): ?><div class="empty">No subscribers yet.</div><?php else: ?>
    <table class="tbl"><thead><tr><th>Email</th><th>Signed up on</th><th>Date</th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?><tr><td><?= h($r['email']) ?></td><td><?= h($r['source'] ?: '—') ?></td><td><?= h($r['created_at']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; page_close(); break;

case 'account':
    page_open('My account', true, 'account'); ?>
    <form method="post" action="/admin/?p=account" class="card narrow">
      <h2>Change password</h2>
      <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>">
      <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
      <label>New password <small>(at least 10 characters)</small><input type="password" name="password" autocomplete="new-password" required minlength="10"></label>
      <label>Repeat new password<input type="password" name="password2" autocomplete="new-password" required minlength="10"></label>
      <button class="btn lime" type="submit">Change password</button>
    </form>
    <div class="card narrow">
      <h2>Undo last publish</h2>
      <p class="muted">If a published change broke something, restore the website pages to how they were before the last Publish. Your saved edits stay in the editor.</p>
      <button class="btn ghost" type="button" id="btn-restore">Restore previous version</button>
    </div>
    <?php page_close(); break;

default:
    require __DIR__ . '/lib/views/dashboard.php';
    break;
}
