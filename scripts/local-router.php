<?php

$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$apiDir = dirname(__DIR__) . '/backend/api';
if (!is_string($route) || !preg_match('~^/backend/api/([a-z_-]+\.php)$~D', $route, $matches)
    || !is_file($apiDir . '/' . $matches[1])) {
    http_response_code(404);
    exit;
}

if ($matches[1] === 'image.php'
    && !preg_match('~^backend/uploads/local-demo/[a-z0-9-]+\.png$~D', (string) ($_GET['path'] ?? ''))) {
    http_response_code(404);
    exit;
}

require $apiDir . '/' . $matches[1];
