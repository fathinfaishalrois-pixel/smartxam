<?php

declare(strict_types=1);

$host = getenv('DB_HOST') ?: '';
$port = getenv('DB_PORT') ?: '5432';
$database = getenv('DB_DATABASE') ?: 'postgres';
$username = getenv('DB_USERNAME') ?: 'postgres';
$password = getenv('DB_PASSWORD') ?: '';
$sslmode = getenv('DB_SSLMODE') ?: 'require';

if ($host === '' || $password === '') {
    fwrite(STDERR, "Database connection variables are incomplete.\\n");
    exit(1);
}

$dsn = sprintf(
    'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
    $host,
    $port,
    $database,
    $sslmode
);

$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 10,
]);

// Serialize migrations when Vercel starts multiple container instances together.
$pdo->query('SELECT pg_advisory_lock(42117, 121)');

$status = 0;

try {
    passthru(PHP_BINARY . ' artisan migrate --force', $status);
} finally {
    $pdo->query('SELECT pg_advisory_unlock(42117, 121)');
}

exit($status);
