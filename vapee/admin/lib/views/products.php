<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();
$allItems = vh_products(true);
$catMap = vh_category_map();
$brandsList = vh_brands();
$catFilter = (string)($_GET['cat'] ?? '');
$brandFilter = (string)($_GET['brand'] ?? '');
$statusFilter = (string)($_GET['status'] ?? 'active'); // active | published | hidden | deleted
$stockFilter = (string)($_GET['stock'] ?? '');
$healthFilter = (string)($_GET['health'] ?? '');

$nameCounts = [];
foreach ($allItems as $r) {
    if ($r['status'] === 'deleted') continue;
    $nk = mb_strtolower(trim((string)($r['d']['name'] ?? '')));
    if ($nk !== '') $nameCounts[$nk] = ($nameCounts[$nk] ?? 0) + 1;
}
$archivedCount = count(array_filter($allItems, fn($r) => $r['status'] === 'deleted'));

$filtered = array_values(array_filter($allItems, function ($r) use ($catFilter, $brandFilter, $statusFilter, $stockFilter, $healthFilter, $nameCounts) {
    $d = $r['d'];
    if ($statusFilter === 'active' && $r['status'] === 'deleted') return false;
    if ($statusFilter === 'published' && $r['status'] !== 'published') return false;
    if ($statusFilter === 'hidden' && $r['status'] !== 'hidden') return false;
    if ($statusFilter === 'deleted' && $r['status'] !== 'deleted') return false;
    if ($catFilter !== '' && ($d['category'] ?? '') !== $catFilter) return false;
    if ($brandFilter !== '' && strcasecmp((string)($d['brand'] ?? ''), $brandFilter) !== 0) return false;
    if ($stockFilter === 'out' && ($r['stock'] === null || (int)$r['stock'] > 0)) return false;
    if ($stockFilter === 'low' && ($r['stock'] === null || (int)$r['stock'] <= 0 || (int)$r['stock'] > 5)) return false;
    if ($stockFilter === 'tracked' && $r['stock'] === null) return false;
    $isIncomplete = empty($d['image']) || empty($d['brand']) || empty($d['shortDescription']) || (int)($d['price'] ?? 0) <= 0;
    $nk = mb_strtolower(trim((string)($d['name'] ?? '')));
    $isDup = $nk !== '' && ($nameCounts[$nk] ?? 0) > 1;
    if ($healthFilter === 'incomplete' && !$isIncomplete) return false;
    if ($healthFilter === 'duplicate' && !$isDup) return false;
    return true;
}));

page_open('Products', true, 'products'); ?>
<div class="edit-head">
  <div class="chips">
    <a class="chip <?= $statusFilter === 'active' && $catFilter === '' ? 'on' : '' ?>" href="/admin/?p=products">Active <b><?= count($allItems) - $archivedCount ?></b></a>
    <?php foreach ($catMap as $k => $l): $n = count(array_filter($allItems, fn($r) => $r['status'] !== 'deleted' && ($r['d']['category'] ?? '') === $k)); if (!$n) continue; ?>
      <a class="chip <?= $catFilter === $k ? 'on' : '' ?>" href="/admin/?p=products&cat=<?= h($k) ?>"><?= h($l) ?> <b><?= $n ?></b></a>
    <?php endforeach; ?>
    <a class="chip <?= $statusFilter === 'deleted' ? 'on' : '' ?>" href="/admin/?p=products&status=deleted">Archived <b><?= $archivedCount ?></b></a>
  </div>
  <div class="edit-tools">
    <?php if (vh_can('products')): ?><a class="btn lime" href="/admin/?p=product">+ Add product</a><?php endif; ?>
  </div>
</div>

<form class="filter-bar" method="get" action="/admin/">
  <input type="hidden" name="p" value="products">
  <input type="search" id="list-search" placeholder="Search name, brand, slug…">
  <select name="brand" onchange="this.form.submit()">
    <option value="">All Brands</option>
    <?php foreach ($brandsList as $b): ?>
      <option value="<?= h($b['name']) ?>" <?= strcasecmp($brandFilter, $b['name']) === 0 ? 'selected' : '' ?>><?= h($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" onchange="this.form.submit()">
    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active (Visible + Hidden)</option>
    <option value="published" <?= $statusFilter === 'published' ? 'selected' : '' ?>>Visible only</option>
    <option value="hidden" <?= $statusFilter === 'hidden' ? 'selected' : '' ?>>Hidden (Drafts)</option>
    <option value="deleted" <?= $statusFilter === 'deleted' ? 'selected' : '' ?>>Archived (<?= $archivedCount ?>)</option>
  </select>
  <select name="stock" onchange="this.form.submit()">
    <option value="">All Stock</option>
    <option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
    <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Low Stock (1–5)</option>
    <option value="tracked" <?= $stockFilter === 'tracked' ? 'selected' : '' ?>>Tracked Only</option>
  </select>
  <select name="health" onchange="this.form.submit()">
    <option value="">All Health</option>
    <option value="incomplete" <?= $healthFilter === 'incomplete' ? 'selected' : '' ?>>Incomplete Info</option>
    <option value="duplicate" <?= $healthFilter === 'duplicate' ? 'selected' : '' ?>>Duplicate Titles</option>
  </select>
  <?php if ($catFilter || $brandFilter || $statusFilter !== 'active' || $stockFilter || $healthFilter): ?>
    <a class="btn ghost sm" href="/admin/?p=products">Clear filters</a>
  <?php endif; ?>
</form>

<?php if (vh_can('products')): ?>
<div class="bulk-bar" id="bulk-bar" hidden>
  <label style="display:flex;align-items:center;gap:6px;color:#fff;font-size:12.5px"><input type="checkbox" id="bulk-all" class="prow-chk"> <span id="bulk-count">0 selected</span></label>
  <select id="bulk-op">
    <option value="">Bulk action…</option>
    <?php if ($statusFilter !== 'deleted'): ?>
      <option value="publish">Set Visible (Published)</option>
      <option value="hide">Set Hidden (Draft)</option>
      <option value="list">Show in Collections</option>
      <option value="unlist">Unlist from Collections</option>
      <option value="archive">Archive Selected</option>
    <?php else: ?>
      <option value="restore">Restore from Archive</option>
    <?php endif; ?>
  </select>
  <button type="button" class="btn lime sm" id="bulk-apply">Apply</button>
</div>
<?php endif; ?>

<?php if (!$filtered): ?><div class="empty">No products match the selected filters.</div><?php endif; ?>
<div class="plist" id="products-list">
  <?php foreach ($filtered as $r):
    $d = $r['d'];
    $pending = $r['published_at'] === null || $r['updated_at'] > $r['published_at'];
    $stockTxt = $r['stock'] === null ? 'Not tracked' : ((int)$r['stock'] > 0 ? (int)$r['stock'] . ' in stock' : 'Out of stock');
    $isIncomplete = empty($d['image']) || empty($d['brand']) || empty($d['shortDescription']) || (int)($d['price'] ?? 0) <= 0;
    $nk = mb_strtolower(trim((string)($d['name'] ?? '')));
    $isDup = $r['status'] !== 'deleted' && $nk !== '' && ($nameCounts[$nk] ?? 0) > 1;
  ?>
    <div class="prow-wrap" data-search="<?= h(mb_strtolower(($d['name'] ?? '') . ' ' . ($d['brand'] ?? '') . ' ' . ($d['categoryLabel'] ?? '') . ' ' . $r['id'])) ?>">
      <?php if (vh_can('products')): ?><input type="checkbox" class="prow-chk bulk-item" value="<?= h($r['id']) ?>" aria-label="Select <?= h($d['name'] ?? $r['id']) ?>"><?php endif; ?>
      <a class="prow" href="/admin/?p=product&id=<?= h($r['id']) ?>">
        <span class="prow-img"><?php if (!empty($d['image'])): ?><img src="<?= h(img_url($d['image'])) ?>" alt="" loading="lazy"><?php endif; ?></span>
        <span class="prow-main">
          <b><?= h($d['name'] ?? $r['id']) ?></b>
          <small><?= h($d['brand'] ?? 'No brand') ?> · <?= h($d['categoryLabel'] ?? $d['category'] ?? '') ?><?= !$r['listed'] ? ' · unlisted' : '' ?></small>
        </span>
        <?php if ($isDup): ?><span class="health-badge err">Duplicate</span><?php endif; ?>
        <?php if ($isIncomplete): ?><span class="health-badge warn">Incomplete</span><?php endif; ?>
        <span class="prow-price"><?= money((int)($d['price'] ?? 0)) ?><?php if (($d['originalPrice'] ?? 0) > ($d['price'] ?? 0)): ?> <s><?= money((int)$d['originalPrice']) ?></s><?php endif; ?></span>
        <span class="prow-stock <?= $r['stock'] !== null && (int)$r['stock'] <= 0 ? 'out' : '' ?>"><?= h($stockTxt) ?></span>
        <span class="state <?= $r['status'] === 'published' ? 'live' : 'original' ?>"><?= $r['status'] === 'deleted' ? 'Archived' : ($r['status'] === 'hidden' ? 'Hidden' : 'Visible') ?></span>
        <?php if ($pending && $r['status'] !== 'deleted'): ?><span class="state pending">Pending</span><?php endif; ?>
      </a>
      <?php if ($r['status'] === 'deleted' && vh_can('products')): ?>
        <div class="row-actions">
          <button type="button" class="btn ghost sm js-prod-restore" data-id="<?= h($r['id']) ?>">Restore</button>
          <?php if (vh_can('delete_permanent')): ?>
            <button type="button" class="btn ghost danger sm js-prod-purge" data-id="<?= h($r['id']) ?>" data-name="<?= h($d['name'] ?? $r['id']) ?>">Delete Forever</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php page_close();
