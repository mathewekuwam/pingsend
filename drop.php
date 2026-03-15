<?php
$host = '127.0.0.1';
$user = 'root';
$pass = '';
$pdo = new PDO("mysql:host=$host", $user, $pass);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("DROP DATABASE IF EXISTS pingsend");
echo "Dropped DB\n";
?>
