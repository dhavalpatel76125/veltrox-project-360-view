<?php

// Shows the client links on this PC. On the VPS, Nginx does this (deploy/nginx.conf).
clearstatcache(true); // PHP remembers where a link pointed, also after a project is disabled.
$root = dirname(__DIR__).'/storage/sites/live';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = $root.$path;

if ($path === '/' || str_contains($path, '..')) {
    $file = null;
} elseif (is_dir($file)) {
    if (! str_ends_with($path, '/')) {
        header('Location: '.$_SERVER['REQUEST_URI'].'/', true, 301);
        exit;
    }
    $file .= 'index.html';
}

if ($file && is_file($file)) {
    return false;
}

http_response_code(404);
readfile(dirname(__DIR__).'/deploy/pages/not-found.html');
