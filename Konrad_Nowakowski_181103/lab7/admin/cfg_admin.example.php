<?php
declare(strict_types=1);

$adminLogin = 'admin';
$adminPasswordHash = 'UZUPELNIJ_SKROT_HASLA_Z_PASSWORD_HASH';

$dbAdminHost = 'localhost';
$dbAdminPort = 3306;
$dbAdminName = 'moja_strona';
$dbAdminUser = 'cms_admin';
$dbAdminPass = 'UZUPELNIJ_HASLO_BAZY_ADMINA';

$dsnAdmin = "mysql:host={$dbAdminHost};port={$dbAdminPort};dbname={$dbAdminName};charset=utf8mb4";

$optionsAdmin = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdoAdmin = new PDO($dsnAdmin,$dbAdminUser, $dbAdminPass,$optionsAdmin);