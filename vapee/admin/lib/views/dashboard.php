<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();
$m = vh_manifest();
$saved = vh_saved();
$byPage = [];
foreach (vh_fields() as $k => $f) { if (isset($saved[$k]) && !$saved[$k]['is_reset']) $byPage[$f['page']] = ($byPage[$f['page']] ?? 0) + 1; }

$msgs = 0; $subs = 0; $newOrders = 0; $openOrders = 0; $sales30 = 0; $custCount = 0; $prodActive = 0; $prodOut = 0; $postCount = 0;
try {
    $msgs = (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'")->fetchColumn();
    $subs = (int)$db->query('SELECT COUNT(*) FROM newsletter_subscribers')->fetchColumn();
    $custCount = (int)$db->query("SELECT COUNT(*) FROM customers WHERE status = 'active'")->fetchColumn();
    $prodActive = (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'published'")->fetchColumn();
    $prodOut = (int)$db->query("SELECT COUNT(*) FROM products WHERE status <> 'deleted' AND stock IS NOT NULL AND stock <= 0")->fetchColumn();
    $postCount = (int)$db->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'")->fetchColumn();
    $newOrders = (int)$db->query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn();
    $openOrders = (int)$db->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','confirmed','out_for_delivery')")->fetchColumn();
    $since = vh_is_sqlite() ? "datetime('now','-30 days')" : '(NOW() - INTERVAL 30 DAY)';
    $sales30 = (int)$db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status = 'delivered' AND created_at > $since")->fetchColumn();
} catch (Throwable $e) {}

$health = vh_site_health();
$recentOrders = [];
$recentCustomers = [];
$recentLogs = [];
try {
    $recentOrders = $db->query('SELECT id, order_no, customer_name, total, status, created_at FROM orders ORDER BY id DESC LIMIT 5')->fetchAll();
    $recentCustomers = $db->query('SELECT id, name, email, status, created_at FROM customers ORDER BY id DESC LIMIT 5')->fetchAll();
    $recentLogs = $db->query('SELECT admin_user, role, action, target_type, target_id, created_at FROM admin_audit_logs ORDER BY id DESC LIMIT 6')->fetchAll();
} catch (Throwable $e) {}

$healthIssues = count($health['broken_images']) + count($health['incomplete_products']) + count($health['duplicate_products']) + count($health['config_warnings']);
page_open('Dashboard', true, 'home'); ?>

<div class="stats-4">
  <a class="stat dark" href="/admin/?p=orders&status=new"><span>New orders</span><b><?= $newOrders ?></b></a>
  <a class="stat" href="/admin/?p=orders"><span>Open orders</span><b><?= $openOrders ?></b></a>
  <div class="stat"><span>Delivered sales · 30d</span><b><?= money($sales30) ?></b></div>
  <div class="stat lime"><span>Pending publish</span><b><?= (int)$health['pending_publish'] ?></b></div>
</div>

<div class="stats-4">
  <a class="stat" href="/admin/?p=products"><span>Published products</span><b><?= $prodActive ?></b></a>
  <a class="stat" href="/admin/?p=customers"><span>Active customers</span><b><?= $custCount ?></b></a>
  <a class="stat" href="/admin/?p=messages"><span>Unread messages</span><b><?= $msgs ?></b></a>
  <a class="stat" href="/admin/?p=posts"><span>Published articles</span><b><?= $postCount ?></b></a>
</div>

<div class="dash-grid">
  <div class="card">
    <div class="edit-head" style="margin-bottom:10px">
      <h2 style="margin:0">Website Health &amp; Integrity</h2>
      <span class="health-badge <?= $healthIssues === 0 ? 'ok' : 'warn' ?>"><?= $healthIssues === 0 ? 'All Checks Clear' : $healthIssues . ' Item(s) Need Attention' ?></span>
    </div>
    <div class="dash-list">
      <div class="dash-row">
        <div><b>Broken Image URLs</b><small>Products &amp; blog cover files missing on disk</small></div>
        <span class="health-badge <?= $health['broken_images'] ? 'err' : 'ok' ?>"><?= count($health['broken_images']) ?></span>
      </div>
      <div class="dash-row">
        <div><b>Incomplete Product Records</b><small>Missing image, brand, description, or price</small></div>
        <a href="/admin/?p=products&health=incomplete" class="health-badge <?= $health['incomplete_products'] ? 'warn' : 'ok' ?>"><?= count($health['incomplete_products']) ?></a>
      </div>
      <div class="dash-row">
        <div><b>Duplicate Product Titles</b><small>Catalog items sharing identical names</small></div>
        <a href="/admin/?p=products&health=duplicate" class="health-badge <?= $health['duplicate_products'] ? 'warn' : 'ok' ?>"><?= count($health['duplicate_products']) ?></a>
      </div>
      <div class="dash-row">
        <div><b>Out-of-Stock Tracked Products</b><small>Items with stock tracking enabled at 0 units</small></div>
        <a href="/admin/?p=products&stock=out" class="health-badge <?= $prodOut ? 'warn' : 'ok' ?>"><?= $prodOut ?></a>
      </div>
      <?php foreach ($health['config_warnings'] as $w): ?>
        <div class="dash-row">
          <div><b>Configuration Notice</b><small><?= h($w) ?></small></div>
          <span class="health-badge warn">Check</span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <h2>Pending Admin Tasks</h2>
    <div class="dash-list">
      <a class="dash-row" href="/admin/?p=orders&status=new">
        <div><b>Confirm New Orders</b><small>Orders waiting for store confirmation</small></div>
        <span class="health-badge <?= $newOrders ? 'warn' : 'ok' ?>"><?= $newOrders ?></span>
      </a>
      <a class="dash-row" href="/admin/?p=messages">
        <div><b>Reply to Customer Messages</b><small>Contact form inquiries marked as New</small></div>
        <span class="health-badge <?= $msgs ? 'warn' : 'ok' ?>"><?= $msgs ?></span>
      </a>
      <a class="dash-row" href="/admin/?p=seo">
        <div><b>SEO &amp; Sitemap Status</b><small><?= is_file(VH_SITE_ROOT . '/sitemap.xml') ? 'sitemap.xml ready' : 'Generate sitemap.xml &amp; robots.txt' ?></small></div>
        <span class="health-badge <?= is_file(VH_SITE_ROOT . '/sitemap.xml') ? 'ok' : 'warn' ?>"><?= is_file(VH_SITE_ROOT . '/sitemap.xml') ? 'Ready' : 'Action' ?></span>
      </a>
      <a class="dash-row" href="/admin/?p=media">
        <div><b>Media Library &amp; Subscribers</b><small><?= $subs ?> newsletter sign-ups synced</small></div>
        <span class="health-badge ok">Manage →</span>
      </a>
    </div>
  </div>
</div>

<div class="dash-grid">
  <div class="card">
    <div class="edit-head" style="margin-bottom:10px">
      <h2 style="margin:0">Recent Orders</h2>
      <a class="tagl" href="/admin/?p=orders">View all →</a>
    </div>
    <?php if (!$recentOrders): ?><p class="muted">No orders placed yet.</p><?php else: ?>
    <div class="dash-list">
      <?php foreach ($recentOrders as $o): ?>
        <a class="dash-row" href="/admin/?p=order&id=<?= (int)$o['id'] ?>">
          <div><b>#<?= h($o['order_no']) ?> · <?= h($o['customer_name']) ?></b><small><?= h($o['created_at']) ?></small></div>
          <span class="ostatus st-<?= h($o['status']) ?>"><?= money((int)$o['total']) ?> · <?= h(VH_ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="edit-head" style="margin-bottom:10px">
      <h2 style="margin:0">Recent Account &amp; Admin Activity</h2>
      <?php if (vh_can('security')): ?><a class="tagl" href="/admin/?p=security">Audit log →</a><?php endif; ?>
    </div>
    <div class="dash-list">
      <?php foreach ($recentCustomers as $cu): ?>
        <a class="dash-row" href="/admin/?p=customer&id=<?= (int)$cu['id'] ?>">
          <div><b>Customer: <?= h($cu['name']) ?></b><small><?= vh_can('customers_pii') ? h($cu['email']) : '***' ?> · <?= h(substr((string)$cu['created_at'], 0, 10)) ?></small></div>
          <span class="state <?= $cu['status'] === 'active' ? 'live' : 'original' ?>"><?= h(ucfirst($cu['status'])) ?></span>
        </a>
      <?php endforeach; ?>
      <?php foreach (array_slice($recentLogs, 0, 3) as $lg): ?>
        <div class="dash-row">
          <div><b><?= h($lg['admin_user']) ?> · <?= h($lg['action']) ?></b><small><?= h(($lg['target_type'] ?: '') . ' ' . ($lg['target_id'] ?: '')) ?> · <?= h($lg['created_at']) ?></small></div>
          <span class="state original"><?= h($lg['role']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="edit-head" style="margin-bottom:10px">
  <h2 class="h2" style="margin:0">Quick Page Editing</h2>
  <a class="tagl" href="/admin/?p=pages">All Pages &amp; Visibility →</a>
</div>
<div class="pages">
  <?php foreach ($m['pages'] as $p):
    $n = array_sum(array_map(fn($s) => count($s['fields']), $p['sections'])); ?>
    <a class="page-card" href="/admin/?p=edit&page=<?= h($p['id']) ?>">
      <span class="pc-title"><?= h($p['label']) ?></span>
      <span class="pc-meta"><?= count($p['sections']) ?> sections · <?= $n ?> items</span>
      <?php if (!empty($byPage[$p['id']])): ?><span class="pc-edited"><?= $byPage[$p['id']] ?> edited</span><?php endif; ?>
      <span class="pc-go">Edit →</span>
    </a>
  <?php endforeach; ?>
  <a class="page-card global" href="/admin/?p=deals-cms">
    <span class="pc-title">Offers &amp; Deals CMS</span>
    <span class="pc-meta">Banners, visibility, compliance &amp; layout</span>
    <span class="pc-go">Configure →</span>
  </a>
  <a class="page-card global" href="/admin/?p=edit&page=global">
    <span class="pc-title">Header &amp; footer</span>
    <span class="pc-meta">Shown on every page</span>
    <?php if (!empty($byPage['global'])): ?><span class="pc-edited"><?= $byPage['global'] ?> edited</span><?php endif; ?>
    <span class="pc-go">Edit →</span>
  </a>
</div>
<?php page_close();
