<?php
/**
 * Local development router mimicking vapee/.htaccess rewrite rules
 * for PHP's built-in web server.
 */

$docRoot = __DIR__ . DIRECTORY_SEPARATOR . 'vapee';

// Load local development environment variables (.env.local) without overriding explicit env vars
if (PHP_SAPI === 'cli-server') {
    $envFile = __DIR__ . DIRECTORY_SEPARATOR . '.env.local';
    if (is_file($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            if ($k === '') continue;
            if (preg_match('/^(["\'])(.*)\1$/', $v, $m)) $v = $m[2];
            if (getenv($k) === false || getenv($k) === '') {
                putenv("$k=$v");
                $_SERVER[$k] = $v;
                $_ENV[$k] = $v;
            }
        }
    }
    if (getenv('VH_CONFIG') === false || getenv('VH_CONFIG') === '') {
        $localCfg = $docRoot . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'config.local.php';
        if (is_file($localCfg)) {
            putenv('VH_CONFIG=' . $localCfg);
            $_SERVER['VH_CONFIG'] = $localCfg;
        }
    } elseif (!preg_match('#^(?:[A-Za-z]:[\\\\/]|/)#', (string)getenv('VH_CONFIG'))) {
        $resolvedCfg = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)getenv('VH_CONFIG'));
        putenv('VH_CONFIG=' . $resolvedCfg);
        $_SERVER['VH_CONFIG'] = $resolvedCfg;
    }
    // Mark local built-in dev server environment (never set in production Apache/FPM).
    putenv('VH_LOCAL_DEV=1');
    $_SERVER['VH_LOCAL_DEV'] = '1';
}
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$decodedPath = rawurldecode($uriPath);

// Mirror .htaccess restrictions for sensitive/internal files in dev server.
if (
    preg_match('#\.(sql|md|log|bak|ini|sh|htaccess|sqlite|sqlite-wal|sqlite-shm)$#i', $decodedPath)
    || preg_match('#^/(api/(config(\.example|\.local)?|db|migrate)\.php|admin/(lib|tools|backups)/|admin/manifest\.json)#i', $decodedPath)
) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

$targetFile = $docRoot . str_replace('/', DIRECTORY_SEPARATOR, $decodedPath);

// Redirect directory requests without trailing slash so relative asset URLs resolve.
if ($decodedPath !== '/' && substr($decodedPath, -1) !== '/' && is_dir($targetFile)) {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $location = $uriPath . '/' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $location, true, 301);
    return true;
}

// Serve existing files and directory indexes directly via PHP's built-in server.
if (is_file($targetFile) || is_dir($targetFile)) {
    return false;
}

$trimmed = trim($decodedPath, '/');

$serveHtml = static function (string $relativeFile, int $status = 200) use ($docRoot): bool {
    $fullPath = $docRoot . DIRECTORY_SEPARATOR . $relativeFile;
    if (!is_file($fullPath)) {
        http_response_code(404);
        echo '404 Not Found';
        return true;
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    readfile($fullPath);
    return true;
};

// Mirror rewrite rules from vapee/.htaccess.
if (preg_match('#^blogs?/[^/.]+$#', $trimmed)) {
    return $serveHtml('blog-post.html');
}
if (preg_match('#^products?(/.*)?$#', $trimmed)) {
    return $serveHtml('product.html');
}

$aliases = [
    'offers'     => 'deals.html',
    'about-us'   => 'about.html',
    'contact-us' => 'contact.html',
    'blogs'      => 'blog.html',
];
if (isset($aliases[$trimmed])) {
    return $serveHtml($aliases[$trimmed]);
}

if (preg_match('#^[A-Za-z0-9_-]+$#', $trimmed) && is_file($docRoot . DIRECTORY_SEPARATOR . $trimmed . '.html')) {
    return $serveHtml($trimmed . '.html');
}

return $serveHtml('404.html', 404);
