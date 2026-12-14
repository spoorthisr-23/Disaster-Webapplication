<?php
/**
 * Master Edge & Local Web Server Router
 * Serves compiled React static assets and delegates all API, OpenAPI docs,
 * and backend routes directly to the Laravel application kernel.
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$publicDir = __DIR__ . '/public';

// 1. Static file handling: serve from public/ safely whether started with `-t public` or without
$realPublic = realpath($publicDir);
$filePath = $publicDir . $uri;
$realFile = ($uri !== '/' && file_exists($filePath) && !is_dir($filePath)) ? realpath($filePath) : false;
if ($realFile && $realPublic && str_starts_with($realFile, $realPublic)) {
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    if ($docRoot === $realPublic) {
        return false; // Built-in server with `-t public` serves this static file natively
    }

    $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
    $mimeTypes = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'mjs' => 'application/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'json' => 'application/json; charset=UTF-8',
        'html' => 'text/html; charset=UTF-8',
    ];
    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($realFile));
    readfile($realFile);
    exit(0);
}

// 2. Delegate all API, OpenAPI documentation, Sanctum, health, and Blade routes to Laravel
if (preg_match('#^/(api|docs|sanctum|up|security-demo|migrate-setup|volunteer/reset-password)(/|$)#', $uri)) {
    require $publicDir . '/index.php';
    exit(0);
}

// 3. Default SPA fallback to public/index.html (React Application)
$indexPath = $publicDir . '/index.html';
if (file_exists($indexPath)) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    readfile($indexPath);
    exit(0);
}

require $publicDir . '/index.php';
exit(0);
