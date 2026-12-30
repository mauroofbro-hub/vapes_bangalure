<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();
$seoRows = vh_seo_all();
$selPage = (string)($_GET['page'] ?? array_key_first($seoRows) ?? 'index');
$cur = $seoRows[$selPage] ?? ['page_id' => $selPage, 'meta_title' => '', 'meta_description' => '', 'canonical_url' => '', 'og_title' => '', 'og_description' => '', 'og_image' => '/assets/hero-showcase.png', 'robots' => 'index, follow'];
$robotsContent = is_file(VH_SITE_ROOT . '/robots.txt')
    ? (string)file_get_contents(VH_SITE_ROOT . '/robots.txt')
    : "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\nDisallow: /checkout\nDisallow: /account\n\nSitemap: /sitemap.xml\n";
$sitemapExists = is_file(VH_SITE_ROOT . '/sitemap.xml');

page_open('SEO & Metadata', true, 'seo'); ?>
<div class="edit-head">
  <div class="chips">
    <?php foreach ($seoRows as $pid => $r): ?>
      <a class="chip <?= $pid === $selPage ? 'on' : '' ?>" href="/admin/?p=seo&page=<?= h($pid) ?>"><?= h(ucwords(str_replace('-', ' ', $pid))) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="edit-tools">
    <button type="button" class="btn ghost" id="btn-gen-sitemap">Generate sitemap.xml</button>
    <button type="button" class="btn ghost" id="btn-scan-links">Scan Broken Links</button>
  </div>
</div>

<div class="dash-grid">
  <form class="card wide-form" id="seo-form">
    <h2>Meta &amp; Open Graph · <?= h(ucwords(str_replace('-', ' ', $selPage))) ?></h2>
    <input type="hidden" name="page_id" value="<?= h($selPage) ?>">
    <label>Meta Title <small>(recommended 50–60 chars)</small><input name="meta_title" value="<?= h($cur['meta_title']) ?>" maxlength="180" required></label>
    <label>Meta Description <small>(recommended 120–160 chars)</small><textarea name="meta_description" rows="3" maxlength="320"><?= h($cur['meta_description']) ?></textarea></label>
    <div class="two">
      <label>Canonical URL<input name="canonical_url" value="<?= h($cur['canonical_url']) ?>" placeholder="/collections or https://..."></label>
      <label>Robots Directive<select name="robots">
        <option value="index, follow" <?= $cur['robots'] === 'index, follow' ? 'selected' : '' ?>>index, follow</option>
        <option value="noindex, follow" <?= $cur['robots'] === 'noindex, follow' ? 'selected' : '' ?>>noindex, follow</option>
        <option value="noindex, nofollow" <?= $cur['robots'] === 'noindex, nofollow' ? 'selected' : '' ?>>noindex, nofollow</option>
      </select></label>
    </div>
    <label>Open Graph Title<input name="og_title" value="<?= h($cur['og_title']) ?>" maxlength="180"></label>
    <label>Open Graph Description<textarea name="og_description" rows="2" maxlength="320"><?= h($cur['og_description']) ?></textarea></label>
    <label>Open Graph Image
      <div class="code-row"><input name="og_image" id="seo-og-img" value="<?= h($cur['og_image']) ?>"><button type="button" class="btn ghost sm js-pick-media" data-target="#seo-og-img">Browse Media</button></div>
    </label>
    <div class="row-btns">
      <button type="submit" class="btn lime">Save SEO Settings</button>
      <span class="hint" style="align-self:center">Click Publish (top right) to write meta tags into live HTML files.</span>
    </div>
  </form>

  <div>
    <div class="card">
      <h2>robots.txt Configuration</h2>
      <textarea id="robots-txt" rows="7" style="font-family:ui-monospace,Consolas,monospace;font-size:12.5px"><?= h($robotsContent) ?></textarea>
      <div class="row-btns" style="margin-top:10px">
        <button type="button" class="btn lime sm" id="btn-save-robots">Save robots.txt</button>
        <?php if (is_file(VH_SITE_ROOT . '/robots.txt')): ?><a class="btn ghost sm" href="/robots.txt" target="_blank">View /robots.txt ↗</a><?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>Sitemap &amp; Link Diagnostics</h2>
      <p class="muted" id="sitemap-status"><?= $sitemapExists ? 'sitemap.xml is present on disk.' : 'sitemap.xml has not been generated yet.' ?></p>
      <div id="broken-links-box" style="margin-top:10px"></div>
    </div>
  </div>
</div>
<?php page_close();
