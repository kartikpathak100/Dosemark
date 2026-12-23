<?php
declare(strict_types=1);

// Front router for PHP's built-in server: sets proper MIME/cache/security headers for PWA
// files and prevents unknown URLs from creating throwaway guest workspaces.
$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($rawPath) && $rawPath !== '' ? $rawPath : '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function staticGuard(string $method): void
{
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD');
        http_response_code(405);
        exit;
    }
}

if ($path === '/manifest.webmanifest') {
    staticGuard($method);
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    if ($method === 'GET') {
        readfile(__DIR__.'/manifest.webmanifest');
    }
    return true;
}

if ($path === '/sw.js') {
    staticGuard($method);
    header('Content-Type: application/javascript; charset=utf-8');
    header('Cache-Control: no-cache');
    header('Service-Worker-Allowed: /');
    header('X-Content-Type-Options: nosniff');
    if ($method === 'GET') {
        readfile(__DIR__.'/sw.js');
    }
    return true;
}

if ($path === '/offline.html') {
    staticGuard($method);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; font-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    if ($method === 'GET') {
        readfile(__DIR__.'/offline.html');
    }
    return true;
}

if (str_starts_with($path, '/assets/')) {
    $assetsRoot = realpath(__DIR__.'/assets');
    $target = realpath(__DIR__.$path);
    if ($assetsRoot !== false && $target !== false && str_starts_with($target, $assetsRoot.DIRECTORY_SEPARATOR) && is_file($target)) {
        return false;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Not found';
    return true;
}

if ($path === '/health.php' || $path === '/updates.php') {
    return false;
}

if ($path === '/' || $path === '/index.php') {
    require __DIR__.'/index.php';
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo 'Page not found';
return true;
