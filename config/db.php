<?php
$host = getenv('DB_HOST') ?: 'host';
$db   = getenv('DB_NAME') ?: 'db';
$user = getenv('DB_USER') ?: 'user';
$pass = getenv('DB_PASS') ?: 'pass';

// тип бази даних (за замовчуванням mysql для Docker-контейнера)
$db_type = getenv('DB_TYPE') ?: 'mysql'; 

if ($db_type === 'pgsql') {
    //рядок для Postgres
    $dsn = "pgsql:host=$host;port=5432;dbname=$db;sslmode=require";
} else {
    // Стандарт для Docker-контейнера з MySQL
    $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Помилка підключення до бази даних: " . $e->getMessage());
}
?>
