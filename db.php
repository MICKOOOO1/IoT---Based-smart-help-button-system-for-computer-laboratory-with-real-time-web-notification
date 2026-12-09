<?php
declare(strict_types=1);

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('TIMBAL_DB_HOST') ?: '127.0.0.1';
    $name = getenv('TIMBAL_DB_NAME') ?: 'timbal_helpdesk';
    $user = getenv('TIMBAL_DB_USER') ?: 'root';
    $password = getenv('TIMBAL_DB_PASS');
    $password = $password === false ? '' : $password;

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('TIMBAL_DB_NAME must contain only letters, numbers, and underscores.');
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $host, $name);
    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}
