<?php
/* GET /api/products.php — single database source of truth for Collections, Offers & Deals, Product pages, and Search. */
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/../admin/lib/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    vh_respond(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

try {
    vh_pdo();
    vh_seed_store();
    $all = vh_catalog_products_from_db();
} catch (Throwable $e) {
    error_log('VAPE HOUSE products API: ' . $e->getMessage());
    vh_respond(503, ['ok' => false, 'error' => 'Catalog is temporarily unavailable.']);
}

$listed = array_values(array_filter($all, static fn(array $p): bool => !empty($p['listed']) && ($p['category'] ?? '') !== 'bundles'));
$bundles = array_values(array_filter($all, static fn(array $p): bool => ($p['category'] ?? '') === 'bundles'));

// Discounted products from the single DB source for Flash Deals & More Offers
$deals = array_values(array_filter($listed, static fn(array $p): bool => (int)($p['originalPrice'] ?? 0) > (int)($p['price'] ?? 0) && (int)($p['price'] ?? 0) > 0));
foreach ($deals as &$d) {
    $orig = (int)$d['originalPrice'];
    $price = (int)$d['price'];
    $pct = (int)round(100 - ($price * 100 / $orig));
    $d['discountNumber'] = $pct;
    $d['discount'] = $pct > 0 ? ($pct . '% OFF') : '';
}
unset($d);

vh_respond(200, [
    'ok'          => true,
    'categories'  => VH_CATEGORIES,
    'products'    => $listed,
    'allProducts' => $all,
    'bundles'     => $bundles,
    'deals'       => $deals,
]);
