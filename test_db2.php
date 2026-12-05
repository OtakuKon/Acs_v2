<?php
$pdo = new PDO("mysql:host=localhost;dbname=acs_erp;charset=utf8mb4", "root", "");
$result = $pdo->query("SELECT * FROM accounting_settings");
print_r($result->fetchAll());
?>