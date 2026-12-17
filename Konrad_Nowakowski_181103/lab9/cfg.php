<?php
declare(strict_types=1);

$dbHost = '127.0.0.1';
$dbPort = 3306;
$dbName = 'moja_strona';
$dbUser = 'root';
$dbPass = '123123';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdo = new PDO($dsn,$dbUser, $dbPass,$options);