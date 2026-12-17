<?php
declare(strict_types=1);

$dbAuthHost = 'localhost';
$dbAuthPort = 3306;
$dbAuthName = 'moja_strona';
$dbAuthUser = 'cms_auth';
$dbAuthPass = 'UZUPELNIJ_HASLO_BAZY_AUTH';

$dsnAuth = "mysql:host={$dbAuthHost};port={$dbAuthPort};dbname={$dbAuthName};charset=utf8mb4";

$optionsAuth = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdoAuth = new PDO($dsnAuth,$dbAuthUser, $dbAuthPass,$optionsAuth);