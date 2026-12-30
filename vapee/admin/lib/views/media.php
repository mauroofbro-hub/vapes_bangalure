<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();
$items = vh_media_sync();
$usages = vh_media_usages();
$folderFilter = (string)($_GET['folder'] ?? '');
$unusedCount = 0; $brokenUrls = [];
foreach ($usages as $uPath => $refs) {
    if (!is_file(VH_SITE_ROOT . $uPath)) $brokenUrls[] = ['url' => $uPath, 'refs' => $refs];
}
foreach ($items as $it) { if (empty($usages[$it['path']])) $unusedCount++; }
$filtered = array_values(array_filter($items, function ($it) use ($folderFilter, $usages) {
    if ($folderFilter === 'uploads') return $it['folder'] === 'uploads';
    if ($folderFilter === 'assets') return $it['folder'] === 'assets';
    if ($folderFilter === 'unused') return empty($usages[$it['path']]);
    return true;
}));

page_open('Media Library', true, 'media'); ?>
<div class="edit-head">
  <div class="chips">
    <a class="chip <?= $folderFilter === '' ? 'on' : '' ?>" href="/admin/?p=media">All <b><?= count($items) ?></b></a>
    <a class="chip <?= $folderFilter === 'uploads' ? 'on' : '' ?>" href="/admin/?p=media&folder=uploads">CMS Uploads</a>
    <a class="chip <?= $folderFilter === 'assets' ? 'on' : '' ?>" href="/admin/?p=media&folder=assets">Theme Assets</a>
    <a class="chip <?= $folderFilter === 'unused' ? 'on' : '' ?>" href="/admin/?p=media&folder=unused">Unused <b><?= $unusedCount ?></b></a>
  </div>
  <div class="edit-tools">
    <input type="search" id="media-search" placeholder="Search filename or alt…">
    <label class="btn lime" style="cursor:pointer">+ Upload Image<input type="file" id="media-upload-input" accept="image/jpeg,image/png,image/webp,image/avif,image/gif,.avif" hidden></label>
  </div>
</div>

<?php if ($brokenUrls): ?>
<div class="card" style="border-color:#FDA4AF;background:#FFF1F2">
  <h2 style="color:#BE123C">Broken Image URLs Detected (<?= count($brokenUrls) ?>)</h2>
  <div class="dash-list">
    <?php foreach ($brokenUrls as $bu): ?>
      <div class="dash-row">
        <div><b><?= h($bu['url']) ?></b><small>Referenced by: <?= h(implode(', ', array_slice($bu['refs'], 0, 3))) ?></small></div>
        <span class="health-badge err">Missing file</span>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="media-grid" id="media-grid">
  <?php foreach ($filtered as $it):
    $used = $usages[$it['path']] ?? [];
    $kb = $it['size_bytes'] > 0 ? round($it['size_bytes'] / 1024, 1) . ' KB' : '—';
    $dims = ($it['width'] > 0 && $it['height'] > 0) ? $it['width'] . '×' . $it['height'] : 'Vector/Auto';
  ?>
    <div class="media-card" data-search="<?= h(mb_strtolower($it['filename'] . ' ' . $it['alt_text'] . ' ' . $it['path'])) ?>">
      <div class="media-thumb"><img src="<?= h($it['path']) ?>" alt="<?= h($it['alt_text']) ?>" loading="lazy"></div>
      <div class="media-body">
        <div class="media-name" title="<?= h($it['path']) ?>"><?= h($it['filename']) ?></div>
        <div class="media-meta"><?= h($dims) ?> · <?= h($kb) ?> · <?= h($it['folder']) ?></div>
        <?php if ($used): ?>
          <span class="media-used" title="<?= h(implode(', ', $used)) ?>">In use (<?= count($used) ?>)</span>
        <?php else: ?>
          <span class="media-unused">Unused</span>
        <?php endif; ?>
        <input type="text" class="js-media-alt" data-path="<?= h($it['path']) ?>" value="<?= h($it['alt_text']) ?>" placeholder="Alt text…" style="padding:7px 9px;font-size:12px">
        <div class="row-btns">
          <button type="button" class="btn ghost sm js-copy-url" data-url="<?= h($it['path']) ?>">Copy URL</button>
          <?php if ($it['folder'] === 'uploads' && !$used): ?>
            <button type="button" class="btn ghost danger sm js-media-del" data-path="<?= h($it['path']) ?>">Delete</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php page_close();
