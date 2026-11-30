<?php
declare(strict_types=1);

function day9FixturePdo(): PDO
{
    $database = getenv('AUTOMOBILE_TEST_DB');
    $password = getenv('AUTOMOBILE_TEST_PASSWORD');
    if (!is_string($database) || !preg_match('/^automobile_ai_test_([a-f0-9]{12})$/D', $database, $account)
        || !is_string($password) || !preg_match('/^[a-f0-9]{48}$/D', $password)) {
        throw new RuntimeException('Use the isolated synthetic MySQL harness.');
    }
    return new PDO("mysql:host=127.0.0.1;port=33317;dbname=$database;charset=utf8mb4", 'ai_test_' . $account[1], $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
