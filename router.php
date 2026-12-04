<?php

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

if ($path !== '/api' && strpos($path, '/api/') !== 0) {
    if ($path === '/') {
        return false;
    }

    $publicRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'public');
    $relativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rawurldecode($path));
    $requested = $publicRoot === false
        ? false
        : realpath($publicRoot . DIRECTORY_SEPARATOR . ltrim($relativePath, DIRECTORY_SEPARATOR));

    if ($requested !== false
        && strpos($requested, $publicRoot . DIRECTORY_SEPARATOR) === 0
        && is_file($requested)) {
        return false;
    }

    http_response_code(404);
    echo 'Not found';
    return true;
}

require __DIR__ . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'api.php';
