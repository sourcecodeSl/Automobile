<?php
// Global CORS headers
header("Access-Control-Allow-Origin: http://automobile.sourcecode.lk");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

$configPath = __DIR__ . '/../../.local-dev/db-password.txt';
if (getenv('AUTOMOBILE_LOCAL_API') !== '1' || !is_readable($configPath)) {
    http_response_code(503);
    echo json_encode(["error" => "Local database configuration is required"]);
    exit;
}

$pass = trim(file_get_contents($configPath));
if (!preg_match('/^[a-f0-9]{48}$/D', $pass)) {
    http_response_code(503);
    echo json_encode(["error" => "Local database configuration is invalid"]);
    exit;
}
$user = 'automobile_local';
$dsn = 'mysql:host=127.0.0.1;port=33317;dbname=automobile_local;charset=utf8mb4';
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode(["error" => "Local database connection failed"]);
    exit();
}

// Global utility helper functions
function getJsonInput() {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

function sendJson($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

function sendError($message, $statusCode = 400) {
    sendJson(["error" => $message], $statusCode);
}
