<?php
declare(strict_types=1);

require_once __DIR__ . '/../assistant/config.php';
require_once __DIR__ . '/../assistant/PublicInventory.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
if (!assistantIsLocalRequest()) {
    http_response_code(404);
    exit;
}

try {
    $isCover = array_key_exists('cover', $_GET);
    $rawId = $isCover ? $_GET['cover'] : ($_GET['image'] ?? null);
    $id = is_string($rawId)
        ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
        : false;
    if ($id === false || count($_GET) !== 1 || !assistantConfig()['enabled']) {
        http_response_code(404);
        exit;
    }
    $key = (new PublicInventory(assistantPdo(), 1))->imageKey($isCover, $id);
    if ($key !== null) {
        $backend = realpath(dirname(__DIR__));
        $expected = $backend . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, substr($key, 8));
        $file = realpath($expected);
        if ($file !== false && $file === $expected && is_file($file)) {
            $type = @(new finfo(FILEINFO_MIME_TYPE))->file($file);
            if (in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                header('Content-Type: ' . $type);
                @readfile($file);
                exit;
            }
        }
    }
    http_response_code(404);
} catch (Throwable $error) {
    error_log('Assistant media request failed (' . get_class($error) . ')');
    http_response_code(503);
}
