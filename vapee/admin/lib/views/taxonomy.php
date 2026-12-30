<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
vh_seed_store();

if ($view === 'categories') {
    $cats = vh_categories();
    $counts = [];
    foreach (vh_products() as $pr) { $c = $pr['d']['category'] ?? ''; if ($c !== '') $counts[$c] = ($counts[$c] ?? 0) + 1; }
    page_open('Categories', true, 'categories'); ?>
    <div class="dash-grid">
      <div class="card">
        <h2>All Categories (<?= count($cats) ?>)</h2>
        <div class="plist" id="cat-list">
          <?php foreach ($cats as $c): ?>
            <div class="prow" style="cursor:pointer" onclick='window.VHAdminTaxonomy && window.VHAdminTaxonomy.editCat(<?= json_encode($c, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
              <span class="prow-img"><?php if (!empty($c['image'])): ?><img src="<?= h(img_url($c['image'])) ?>" alt=""><?php endif; ?></span>
              <span class="prow-main"><b><?= h($c['name']) ?></b><small>/collections?category=<?= h($c['slug']) ?> · <?= (int)($counts[$c['slug']] ?? 0) ?> products · order <?= (int)$c['sort_order'] ?></small></span>
              <span class="state <?= $c['active'] ? 'live' : 'original' ?>"><?= $c['active'] ? 'Active' : 'Hidden' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <form class="card wide-form" id="cat-form">
        <h2 id="cat-form-title">Add / Edit Category</h2>
        <input type="hidden" name="originalSlug" id="cat-orig">
        <label>Name<input name="name" id="cat-name" required maxlength="100" placeholder="e.g. Disposable Vapes"></label>
        <label>Slug<input name="slug" id="cat-slug" maxlength="60" placeholder="auto-from-name"></label>
        <label>Description<textarea name="description" id="cat-desc" rows="2" maxlength="400"></textarea></label>
        <label>Category Image URL
          <div class="code-row"><input name="image" id="cat-img" placeholder="/assets/..."><button type="button" class="btn ghost sm js-pick-media" data-target="#cat-img">Browse Media</button></div>
        </label>
        <div class="two">
          <label>Display Order<input type="number" name="sort_order" id="cat-sort" value="10"></label>
          <label class="inline-check" style="align-self:end"><input type="checkbox" name="active" id="cat-active" value="1" checked> Active on store</label>
        </div>
        <div class="row-btns">
          <button type="submit" class="btn lime">Save Category</button>
          <button type="button" class="btn ghost" id="cat-reset">New</button>
          <button type="button" class="btn ghost danger" id="cat-del" hidden>Delete</button>
        </div>
      </form>
    </div>
    <?php page_close(); return;
}

if ($view === 'brands') {
    $brands = vh_brands();
    $counts = [];
    foreach (vh_products() as $pr) { $b = mb_strtolower(trim((string)($pr['d']['brand'] ?? ''))); if ($b !== '') $counts[$b] = ($counts[$b] ?? 0) + 1; }
    page_open('Brands', true, 'brands'); ?>
    <div class="dash-grid">
      <div class="card">
        <h2>All Brands (<?= count($brands) ?>)</h2>
        <div class="plist" id="brand-list">
          <?php foreach ($brands as $b): $cnt = $counts[mb_strtolower($b['name'])] ?? 0; ?>
            <div class="prow" style="cursor:pointer" onclick='window.VHAdminTaxonomy && window.VHAdminTaxonomy.editBrand(<?= json_encode($b, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
              <span class="prow-img"><?php if (!empty($b['image'])): ?><img src="<?= h(img_url($b['image'])) ?>" alt=""><?php endif; ?></span>
              <span class="prow-main"><b><?= h($b['name']) ?></b><small>/collections?brand=<?= h(urlencode($b['name'])) ?> · <?= $cnt ?> products · order <?= (int)$b['sort_order'] ?></small></span>
              <span class="state <?= $b['active'] ? 'live' : 'original' ?>"><?= $b['active'] ? 'Active' : 'Hidden' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <form class="card wide-form" id="brand-form">
        <h2 id="brand-form-title">Add / Edit Brand</h2>
        <input type="hidden" name="originalSlug" id="brand-orig">
        <label>Brand Name<input name="name" id="brand-name" required maxlength="100" placeholder="e.g. Elf Bar"></label>
        <label>Slug<input name="slug" id="brand-slug" maxlength="60" placeholder="auto-from-name"></label>
        <label>Description<textarea name="description" id="brand-desc" rows="2" maxlength="400"></textarea></label>
        <label>Brand Logo / Image
          <div class="code-row"><input name="image" id="brand-img" placeholder="/assets/..."><button type="button" class="btn ghost sm js-pick-media" data-target="#brand-img">Browse Media</button></div>
        </label>
        <div class="two">
          <label>Display Order<input type="number" name="sort_order" id="brand-sort" value="10"></label>
          <label class="inline-check" style="align-self:end"><input type="checkbox" name="active" id="brand-active" value="1" checked> Active on store</label>
        </div>
        <div class="row-btns">
          <button type="submit" class="btn lime">Save Brand</button>
          <button type="button" class="btn ghost" id="brand-reset">New</button>
          <button type="button" class="btn ghost danger" id="brand-del" hidden>Delete</button>
        </div>
      </form>
    </div>
    <?php page_close(); return;
}

if ($view === 'deals-cms') {
    $dc = vh_deals_cms();
    page_open('Offers & Deals CMS', true, 'deals-cms'); ?>
    <div class="edit-head">
      <p class="muted">Manage headings, hero banner, section visibility, compliance controls, countdown, and layout for <b>/deals</b>.</p>
      <div class="edit-tools">
        <a class="btn ghost" href="/admin/?p=edit&page=deals">Edit Text Tags</a>
        <a class="btn ghost" href="/deals?preview=1" target="_blank" rel="noopener">Preview /deals ↗</a>
      </div>
    </div>
    <form class="card wide-form" id="deals-cms-form">
      <h2>Hero Banner &amp; Headings</h2>
      <div class="two">
        <label>Hero Eyebrow Badge<input name="heroBadge" value="<?= h($dc['heroBadge']) ?>" maxlength="40"></label>
        <label>Desktop Grid Columns<select name="columnsDesktop"><option value="4" <?= (int)$dc['columnsDesktop'] === 4 ? 'selected' : '' ?>>4 Columns</option><option value="3" <?= (int)$dc['columnsDesktop'] === 3 ? 'selected' : '' ?>>3 Columns</option></select></label>
      </div>
      <label>Main Page Heading<input name="heroTitle" value="<?= h($dc['heroTitle']) ?>" maxlength="140" required></label>
      <label>Hero Description<textarea name="heroSubtitle" rows="2" maxlength="260"><?= h($dc['heroSubtitle']) ?></textarea></label>
      <label>Hero Banner Image
        <div class="code-row"><input name="heroImage" id="deals-hero-img" value="<?= h($dc['heroImage']) ?>"><button type="button" class="btn ghost sm js-pick-media" data-target="#deals-hero-img">Browse Media</button></div>
      </label>

      <h2 class="mt">Section Visibility &amp; Timer</h2>
      <div class="two">
        <label class="inline-check"><input type="checkbox" name="showBenefits" value="1" <?= !empty($dc['showBenefits']) ? 'checked' : '' ?>> Show Service Benefits Strip</label>
        <label class="inline-check"><input type="checkbox" name="showFlashDeals" value="1" <?= !empty($dc['showFlashDeals']) ? 'checked' : '' ?>> Show Flash Deals</label>
        <label class="inline-check"><input type="checkbox" name="showBundles" value="1" <?= !empty($dc['showBundles']) ? 'checked' : '' ?>> Show Bundle Deals</label>
        <label class="inline-check"><input type="checkbox" name="showMoreOffers" value="1" <?= !empty($dc['showMoreOffers']) ? 'checked' : '' ?>> Show More Offers Grid</label>
        <label class="inline-check"><input type="checkbox" name="showNewsletter" value="1" <?= !empty($dc['showNewsletter']) ? 'checked' : '' ?>> Show Newsletter Banner</label>
        <label class="inline-check"><input type="checkbox" name="showCountdown" value="1" <?= !empty($dc['showCountdown']) ? 'checked' : '' ?>> Show Live Countdown Timer</label>
      </div>
      <div class="two">
        <label>Countdown Window (Hours)<input type="number" name="countdownHours" min="1" max="72" value="<?= (int)$dc['countdownHours'] ?>"></label>
        <label>Max Discount Cap (%) <small>Safeguard limit</small><input type="number" name="maxDiscountCap" min="5" max="90" value="<?= (int)$dc['maxDiscountCap'] ?>"></label>
      </div>

      <h2 class="mt">Compliance Controls</h2>
      <label class="inline-check"><input type="checkbox" name="complianceNoticeEnabled" value="1" <?= !empty($dc['complianceNoticeEnabled']) ? 'checked' : '' ?>> Display age/compliance notice banner in Flash Deals</label>
      <label>Compliance Notice Text<textarea name="complianceNoticeText" rows="2" maxlength="300"><?= h($dc['complianceNoticeText']) ?></textarea></label>

      <div class="row-btns">
        <button type="submit" class="btn lime">Save Offers &amp; Deals CMS</button>
        <a class="btn ghost" href="/deals" target="_blank" rel="noopener">Open Live Page ↗</a>
      </div>
    </form>
    <?php page_close(); return;
}

if ($view === 'faqs') {
    $faqs = vh_faqs();
    page_open('FAQs Manager', true, 'faqs'); ?>
    <div class="dash-grid">
      <div class="card">
        <h2>All FAQs (<?= count($faqs) ?>)</h2>
        <div class="plist" id="faq-list">
          <?php foreach ($faqs as $f): ?>
            <div class="prow" style="cursor:pointer" onclick='window.VHAdminTaxonomy && window.VHAdminTaxonomy.editFaq(<?= json_encode($f, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
              <span class="prow-main"><b><?= h($f['question']) ?></b><small><?= h($f['category']) ?> · order <?= (int)$f['sort_order'] ?></small></span>
              <span class="state <?= $f['active'] ? 'live' : 'original' ?>"><?= $f['active'] ? 'Active' : 'Hidden' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <form class="card wide-form" id="faq-form">
        <h2 id="faq-form-title">Add / Edit FAQ</h2>
        <input type="hidden" name="id" id="faq-id" value="0">
        <label>Question<input name="question" id="faq-q" required maxlength="300"></label>
        <label>Answer<textarea name="answer" id="faq-a" rows="4" required maxlength="2000"></textarea></label>
        <div class="two">
          <label>Category<input name="category" id="faq-cat" value="General" maxlength="60"></label>
          <label>Sort Order<input type="number" name="sort_order" id="faq-sort" value="10"></label>
        </div>
        <label class="inline-check"><input type="checkbox" name="active" id="faq-active" value="1" checked> Active</label>
        <div class="row-btns">
          <button type="submit" class="btn lime">Save FAQ</button>
          <button type="button" class="btn ghost" id="faq-reset">New</button>
          <button type="button" class="btn ghost danger" id="faq-del" hidden>Delete</button>
        </div>
      </form>
    </div>
    <?php page_close(); return;
}

if ($view === 'pages') {
    $m = vh_manifest();
    $saved = vh_saved();
    $byPage = [];
    foreach (vh_fields() as $k => $f) { if (isset($saved[$k]) && !$saved[$k]['is_reset']) $byPage[$f['page']] = ($byPage[$f['page']] ?? 0) + 1; }
    page_open('Website Pages', true, 'pages'); ?>
    <div class="edit-head">
      <p class="muted">Complete section-level editing, image replacement, visibility controls, draft saving and previews across all website pages.</p>
      <div class="edit-tools">
        <a class="btn ghost" href="/admin/?p=deals-cms">Offers &amp; Deals CMS</a>
        <a class="btn ghost" href="/admin/?p=faqs">FAQs Manager</a>
      </div>
    </div>
    <div class="pages">
      <?php foreach ($m['pages'] as $p):
        $n = array_sum(array_map(fn($s) => count($s['fields']), $p['sections'])); ?>
        <div class="page-card">
          <span class="pc-title"><?= h($p['label']) ?></span>
          <span class="pc-meta"><?= count($p['sections']) ?> sections · <?= $n ?> editable items</span>
          <?php if (!empty($byPage[$p['id']])): ?><span class="pc-edited"><?= $byPage[$p['id']] ?> edited</span><?php endif; ?>
          <div class="row-btns" style="margin-top:auto;padding-top:8px">
            <a class="btn lime sm" href="/admin/?p=edit&page=<?= h($p['id']) ?>">Edit Sections</a>
            <a class="btn ghost sm" href="<?= h($p['url']) ?>" target="_blank" rel="noopener">Preview ↗</a>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="page-card global">
        <span class="pc-title">Header &amp; Footer</span>
        <span class="pc-meta">Announcement bar, navigation &amp; footer links</span>
        <div class="row-btns" style="margin-top:auto;padding-top:8px">
          <a class="btn lime sm" href="/admin/?p=edit&page=global">Edit Global</a>
          <a class="btn ghost sm" href="/admin/?p=posts">Blog Articles</a>
        </div>
      </div>
    </div>
    <?php page_close(); return;
}
