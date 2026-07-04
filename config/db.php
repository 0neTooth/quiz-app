<?php
date_default_timezone_set('Europe/Moscow');
$host = 'localhost';
$dbname = 'dbquiz';
$username = 'root';
$password = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("SET time_zone = '+03:00'");

} catch (PDOException $e) {
    exit('Ошибка подключения к базе данных: ' . $e->getMessage());
}