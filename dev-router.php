<?php
/**
 * Local development router mimicking vapee/.htaccess rewrite rules
 * for PHP's built-in web server.
 */

$docRoot = __DIR__ . DIRECTORY_SEPARATOR . 'vapee';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$decodedPath = rawurldecode($uriPath);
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
