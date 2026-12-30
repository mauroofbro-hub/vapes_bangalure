<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();

if ($view === 'settings') {
    if (!vh_can('settings')) { page_open('Access Denied', true, 'settings'); echo '<div class="card"><p>Only Super Admins can modify global website settings.</p></div>'; page_close(); return; }
    $s = vh_settings(true);
    page_open('Website Settings', true, 'settings'); ?>
    <form method="post" action="/admin/?p=settings" class="card wide-form">
      <input type="hidden" name="csrf" value="<?= h(vh_csrf()) ?>">

      <h2>Brand Identity &amp; Appearance</h2>
      <div class="two">
        <label>Site Logo URL
          <div class="code-row"><input name="site_logo" id="set-logo" value="<?= h($s['site_logo']) ?>"><button type="button" class="btn ghost sm js-pick-media" data-target="#set-logo">Browse</button></div>
        </label>
        <label>Favicon URL
          <div class="code-row"><input name="site_favicon" id="set-fav" value="<?= h($s['site_favicon']) ?>"><button type="button" class="btn ghost sm js-pick-media" data-target="#set-fav">Browse</button></div>
        </label>
      </div>
      <div class="two">
        <label>Primary Dark Ink<input type="text" name="brand_ink" value="<?= h($s['brand_ink']) ?>" maxlength="12"></label>
        <label>Brand Purple<input type="text" name="brand_purple" value="<?= h($s['brand_purple']) ?>" maxlength="12"></label>
      </div>
      <label style="max-width:260px">Brand Lime Accent<input type="text" name="brand_lime" value="<?= h($s['brand_lime']) ?>" maxlength="12"></label>

      <h2 class="mt">WhatsApp, Contact &amp; Delivery</h2>
      <div class="two">
        <label>WhatsApp number <small>e.g. 919876543210</small><input name="store_whatsapp" value="<?= h($s['store_whatsapp']) ?>" inputmode="numeric"></label>
        <label>Shop phone<input name="store_phone" value="<?= h($s['store_phone']) ?>"></label>
      </div>
      <label>WhatsApp greeting<input name="whatsapp_message" value="<?= h($s['whatsapp_message']) ?>" maxlength="200"></label>
      <div class="two">
        <label>Support email<input type="email" name="support_email" value="<?= h($s['support_email']) ?>"></label>
        <label>Business address<input name="business_address" value="<?= h($s['business_address']) ?>" maxlength="240"></label>
      </div>
      <div class="two">
        <label>Delivery charge (₹)<input type="number" min="0" name="delivery_fee" value="<?= (int)$s['delivery_fee'] ?>"></label>
        <label>Free delivery over (₹)<input type="number" min="0" name="free_delivery_over" value="<?= (int)$s['free_delivery_over'] ?>"></label>
      </div>

      <h2 class="mt">Social Media Links</h2>
      <div class="two">
        <label>Instagram URL<input name="social_instagram" value="<?= h($s['social_instagram']) ?>" placeholder="https://instagram.com/..."></label>
        <label>Twitter / X URL<input name="social_twitter" value="<?= h($s['social_twitter']) ?>" placeholder="https://x.com/..."></label>
        <label>YouTube URL<input name="social_youtube" value="<?= h($s['social_youtube']) ?>" placeholder="https://youtube.com/..."></label>
        <label>Facebook URL<input name="social_facebook" value="<?= h($s['social_facebook']) ?>" placeholder="https://facebook.com/..."></label>
      </div>

      <h2 class="mt">Header, Footer &amp; Notifications</h2>
      <label class="inline-check"><input type="checkbox" name="announcement_enabled" value="1" <?= $s['announcement_enabled'] === '1' ? 'checked' : '' ?>> Show top announcement bar</label>
      <label>Announcement text<input name="announcement_text" value="<?= h($s['announcement_text']) ?>" maxlength="240"></label>
      <div class="two">
        <label>Footer copyright<input name="footer_copyright" value="<?= h($s['footer_copyright']) ?>" maxlength="200"></label>
        <label>Footer age/legal disclaimer<input name="footer_disclaimer" value="<?= h($s['footer_disclaimer']) ?>" maxlength="200"></label>
      </div>
      <label>Order alert email<input type="email" name="notify_email" value="<?= h($s['notify_email']) ?>"></label>
      <div class="two">
        <label class="inline-check"><input type="checkbox" name="email_order_alerts" value="1" <?= $s['email_order_alerts'] === '1' ? 'checked' : '' ?>> Enable new-order email alerts</label>
        <label class="inline-check"><input type="checkbox" name="email_contact_alerts" value="1" <?= $s['email_contact_alerts'] === '1' ? 'checked' : '' ?>> Enable contact-form email alerts</label>
      </div>

      <h2 class="mt">Maintenance Mode &amp; Environment / Compliance</h2>
      <label class="inline-check"><input type="checkbox" name="commercial_enabled" value="1" <?= $s['commercial_enabled'] === '1' ? 'checked' : '' ?>> Enable Commercial Ordering &amp; WhatsApp Checkout</label>
      <label class="inline-check"><input type="checkbox" name="maintenance_mode" value="1" <?= $s['maintenance_mode'] === '1' ? 'checked' : '' ?>> Enable Maintenance Mode <small>(/admin remains accessible)</small></label>
      <label>Maintenance message<textarea name="maintenance_message" rows="2" maxlength="300"><?= h($s['maintenance_message']) ?></textarea></label>

      <button class="btn lime" type="submit">Save Website Settings</button>
    </form>
    <?php page_close(); return;
}

if ($view === 'users') {
    if (!vh_can('users')) { page_open('Access Denied', true, 'users'); echo '<div class="card"><p>Only Super Admins can manage admin accounts and roles.</p></div>'; page_close(); return; }
    $admins = $db->query('SELECT id, username, email, role, status, created_at, last_login_at FROM admin_users ORDER BY id')->fetchAll();
    page_open('Admin Users & Roles', true, 'users'); ?>
    <div class="dash-grid">
      <div class="card">
        <h2>Admin Accounts (<?= count($admins) ?>)</h2>
        <div class="plist">
          <?php foreach ($admins as $au): ?>
            <div class="prow" style="cursor:pointer" onclick='window.VHAdminSecurity && window.VHAdminSecurity.editUser(<?= json_encode($au, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
              <span class="cu-avatar"><?= h(mb_strtoupper(mb_substr($au['username'], 0, 1))) ?></span>
              <span class="prow-main"><b><?= h($au['username']) ?></b><small><?= h(VH_ADMIN_ROLES[$au['role']] ?? $au['role']) ?> · <?= h($au['email'] ?: 'no email') ?> · last login <?= h($au['last_login_at'] ?: 'never') ?></small></span>
              <span class="state <?= $au['status'] === 'active' ? 'live' : 'original' ?>"><?= h(ucfirst($au['status'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <form class="card wide-form" id="admin-user-form">
        <h2 id="user-form-title">Add / Edit Admin User</h2>
        <input type="hidden" name="id" id="au-id" value="0">
        <label>Username<input name="username" id="au-name" required minlength="3" maxlength="60"></label>
        <label>Email<input type="email" name="email" id="au-email" placeholder="admin@vapehouse.in"></label>
        <div class="two">
          <label>Role<select name="role" id="au-role">
            <?php foreach (VH_ADMIN_ROLES as $rk => $rl): ?><option value="<?= h($rk) ?>"><?= h($rl) ?></option><?php endforeach; ?>
          </select></label>
          <label>Status<select name="status" id="au-status"><option value="active">Active</option><option value="disabled">Disabled</option></select></label>
        </div>
        <label>Password <small>(10+ chars; leave blank when editing to keep current)</small><input type="password" name="password" id="au-pw" minlength="10"></label>
        <div class="row-btns">
          <button type="submit" class="btn lime">Save Admin User</button>
          <button type="button" class="btn ghost" id="au-reset">New</button>
          <button type="button" class="btn ghost danger" id="au-del" hidden>Delete</button>
        </div>
      </form>
    </div>
    <?php page_close(); return;
}

if ($view === 'security') {
    if (!vh_can('security')) { page_open('Access Denied', true, 'security'); echo '<div class="card"><p>Only Super Admins can view security audit logs and database backups.</p></div>'; page_close(); return; }
    $logs = $db->query('SELECT * FROM admin_audit_logs ORDER BY id DESC LIMIT 100')->fetchAll();
    $backups = vh_list_db_backups();
    page_open('Security & Backups', true, 'security'); ?>
    <div class="dash-grid">
      <div class="card">
        <div class="edit-head" style="margin-bottom:12px">
          <h2 style="margin:0">Database Backup &amp; Recovery</h2>
          <button type="button" class="btn lime sm" id="btn-db-backup">+ Create DB Backup</button>
        </div>
        <p class="muted" style="margin-bottom:12px">Driver: <b><?= h(vh_is_sqlite() ? 'SQLite WAL' : 'MySQL') ?></b> · Snapshots stored safely in <code>admin/backups/db/</code>.</p>
        <?php if (!$backups): ?><p class="muted">No database snapshots created yet.</p><?php else: ?>
        <div class="dash-list" id="db-backups-list">
          <?php foreach ($backups as $bk): ?>
            <div class="dash-row">
              <div><b><?= h($bk['name']) ?></b><small><?= round($bk['size'] / 1024, 1) ?> KB · <?= h($bk['mtime']) ?> UTC</small></div>
              <div class="row-btns">
                <?php if (vh_is_sqlite() && str_ends_with($bk['name'], '.sqlite')): ?>
                  <button type="button" class="btn ghost sm js-db-restore" data-file="<?= h($bk['name']) ?>">Restore</button>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Environment &amp; Protection Summary</h2>
        <div class="dash-list">
          <div class="dash-row"><div><b>CSRF &amp; Session Security</b><small>Strict SameSite cookies, HttpOnly, 2h idle timeout</small></div><span class="health-badge ok">Active</span></div>
          <div class="dash-row"><div><b>Upload Validation</b><small>Magic-byte + finfo MIME + getimagesize + 5 MB cap</small></div><span class="health-badge ok">Active</span></div>
          <div class="dash-row"><div><b>Brute-Force Lockout</b><small>8 failed admin attempts / 15 minutes rate limit</small></div><span class="health-badge ok">Active</span></div>
          <div class="dash-row"><div><b>Role Enforcement (RBAC)</b><small>Current role: <?= h(VH_ADMIN_ROLES[vh_user_role()] ?? vh_user_role()) ?></small></div><span class="health-badge ok">Enforced</span></div>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Admin Activity Audit Log (Latest 100)</h2>
      <div class="table-scroll">
        <table class="tbl">
          <thead><tr><th>Time (UTC)</th><th>Admin</th><th>Role</th><th>Action</th><th>Target</th><th>Details</th></tr></thead>
          <tbody>
            <?php if (!$logs): ?><tr><td colspan="6" class="muted">No audit events recorded yet.</td></tr><?php endif; ?>
            <?php foreach ($logs as $lg): ?>
              <tr>
                <td><?= h($lg['created_at']) ?></td>
                <td><b><?= h($lg['admin_user']) ?></b></td>
                <td><?= h($lg['role']) ?></td>
                <td><code><?= h($lg['action']) ?></code></td>
                <td><?= h(trim(($lg['target_type'] ?? '') . ' ' . ($lg['target_id'] ?? ''))) ?></td>
                <td><?= h($lg['details'] ?? '') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php page_close(); return;
}
